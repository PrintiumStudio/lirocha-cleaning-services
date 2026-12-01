<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
require_once __DIR__.'/RoutePlanner.php';
require_once __DIR__.'/RoadRouting.php';

final class AdminLogistics {
 public function __construct(private PDO $p){}
 private function context(int $jobId,DateTimeImmutable $first,int $length):?array{
  $q=$this->p->prepare("SELECT j.id AS job_id,e.city,e.frequency,e.total_cents,e.labor_minutes,a.team_id FROM core.jobs j JOIN core.estimates e ON e.id=j.estimate_id LEFT JOIN core.job_assignments a ON a.job_id=j.id WHERE j.id=? AND j.status='pending' AND e.status='accepted' AND NOT EXISTS(SELECT 1 FROM core.schedules s WHERE s.job_id=j.id)");
  $q->execute([$jobId]);$c=$q->fetch();if(!$c)return null;
  $duration=(int)ceil((float)$c['labor_minutes']);if($duration<1||$duration>720)throw new InvalidArgumentException('Duration exceeds single-crew day');
  $candidate=['job_id'=>(int)$c['job_id'],'city'=>$c['city'],'frequency'=>$c['frequency'],'duration_minutes'=>$duration,'price_cents'=>(int)$c['total_cents'],'team_id'=>$c['team_id']===null?null:(int)$c['team_id']];
  $last=$first->modify('+'.$length.' days');
  $q=$this->p->prepare("SELECT s.job_id,s.starts_at,s.ends_at,e.city,e.frequency,a.team_id FROM core.schedules s JOIN core.jobs j ON j.id=s.job_id JOIN core.estimates e ON e.id=j.estimate_id LEFT JOIN core.job_assignments a ON a.job_id=j.id WHERE j.status<>'cancelled' AND s.starts_at<CAST(? AS timestamptz) AND s.ends_at>CAST(? AS timestamptz) ORDER BY s.starts_at,s.job_id LIMIT 41");
  $q->execute([$last->format(DATE_ATOM),$first->format(DATE_ATOM)]);$rows=$q->fetchAll();if(count($rows)>40)throw new InvalidArgumentException('Too many visits; shorten date range');
  $days=[];$zone=new DateTimeZone(RoutePlanner::ZONE);
  for($i=0;$i<$length;$i++){
   $day=$first->modify('+'.$i.' days');$next=$day->modify('+1 day');$visits=[];$blocked=false;
   foreach($rows as $r){
    $a=(new DateTimeImmutable($r['starts_at']))->setTimezone($zone);$b=(new DateTimeImmutable($r['ends_at']))->setTimezone($zone);
    if($a>=$next||$b<=$day)continue;
    // Wall-clock scheduling on DST transition days and sub-minute or
    // cross-midnight appointments is intentionally deferred to manual review.
    if($next->getTimestamp()-$day->getTimestamp()!==86400||$a<$day||$b>=$next||$a->format('s.u')!=='00.000000'||$b->format('s.u')!=='00.000000'){$blocked=true;continue;}
    $visits[]=['job_id'=>(int)$r['job_id'],'city'=>$r['city'],'frequency'=>$r['frequency'],'team_id'=>$r['team_id']===null?null:(int)$r['team_id'],'start'=>(int)$a->format('G')*60+(int)$a->format('i'),'end'=>(int)$b->format('G')*60+(int)$b->format('i')];
   }
   if($next->getTimestamp()-$day->getTimestamp()!==86400)$blocked=true;
   $days[]=['date'=>$day->format('Y-m-d'),'visits'=>$visits,'blocked'=>$blocked];
  }
  $required=RoutePlanner::required($days,$jobId);if(count($required)>180)throw new InvalidArgumentException('Too many legs');
  return ['candidate'=>$candidate,'days'=>$days,'required_legs'=>$required,'timezone'=>RoutePlanner::ZONE,'schedule_policy'=>'single_crew','travel_source'=>'manual_unverified','hq'=>'20 Country Club Dr, Manchester, NH 03102, USA'];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $contentType,string $raw):array{
  if(!in_array($path,['/v1/admin/logistics/context','/v1/admin/logistics/recommend'],true))return [404,['error'=>'Not found']];
  if($method!=='POST')return [405,['error'=>'Method not allowed']];
  if($query)return [400,['error'=>'Invalid query']];
  if(strtolower(trim(explode(';',$contentType,2)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  $actor=(new Auth($this->p))->actor($authorization);if(!$actor)return [401,['error'=>'Authentication required']];
  if(!in_array($actor['role'],['owner','staff'],true))return [403,['error'=>'Forbidden']];
  $a=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($a)||array_is_list($a))throw new InvalidArgumentException('Invalid object');
  $recommend=$path==='/v1/admin/logistics/recommend';
  RoutePlanner::exact($a,$recommend?['job_id','start_date','days','context_revision','planning']:['job_id','start_date','days']);
  $id=RoutePlanner::id($a['job_id']);$first=RoutePlanner::day($a['start_date']);$length=RoutePlanner::integer($a['days'],1,7);
  // Read-only repeatable snapshot; no state, schedule, assignment or pricing mutation.
  return Database::transaction($this->p,function()use($id,$first,$length,$recommend,$a){
   $this->p->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
   $context=$this->context($id,$first,$length);if($context===null)return [409,['error'=>'Pending job unavailable']];
   $policy=(new ServiceAreas($this->p))->policy($context['candidate']['team_id']);
   if($policy!==null){$context['coverage_policy']=$policy;$context['hq']='Configured company base (operator supplied)';}
   if(RoadRouting::enabled()&&$policy!==null)$context['road_routing_available']=true;
   $revision=hash('sha256',json_encode($context,JSON_THROW_ON_ERROR));
   if(!$recommend)return [200,$context+['context_revision'=>$revision]];
   if(!is_string($a['context_revision'])||!hash_equals($revision,$a['context_revision']))return [409,['error'=>'Schedule changed; refresh context']];
   if(!is_array($a['planning']))throw new InvalidArgumentException('Invalid planning');
   $plan=$a['planning'];
   $road=array_key_exists('road_points',$plan);
   if($road){
    if(!RoadRouting::enabled())return [503,['error'=>'Local routing unavailable']];
    if($policy===null)return [409,['error'=>'Configure company base first']];
    if(!is_array($plan['road_points'])||array_key_exists('legs',$plan))throw new InvalidArgumentException('Use one travel source');
    if(!in_array($plan['state']??null,['NH','MA'],true))throw new InvalidArgumentException('Outside routing region');
    if(array_key_exists('destination_lat',$plan)||array_key_exists('destination_lon',$plan))throw new InvalidArgumentException('Use candidate point only');
    $points=$plan['road_points'];unset($plan['road_points']);
    $candidate=null;
    foreach($points as $point)if(is_array($point)&&($point['job_id']??null)===$id)$candidate=$point;
    if($candidate===null)throw new InvalidArgumentException('Missing candidate point');
    $dest=RoadRouting::point(['lat'=>$candidate['lat']??null,'lon'=>$candidate['lon']??null]);
    $plan['destination_lat']=$dest['lat'];$plan['destination_lon']=$dest['lon'];
    try{$plan['legs']=RoadRouting::matrix($context['required_legs'],$points,['lat'=>$policy['base_lat'],'lon'=>$policy['base_lon']]);}
    catch(\RuntimeException){return [503,['error'=>'Local road route unavailable; verify points or choose manual review']];}
   }
   if($policy!==null&&isset($plan['locality_key'])){
    $key=$plan['locality_key'];if(!is_string($key)||strlen($key)>80)throw new InvalidArgumentException();
    $q=$this->p->prepare('SELECT state FROM core.us_localities WHERE key=?');$q->execute([$key]);
    if($q->fetchColumn()!==($plan['state']??null))throw new InvalidArgumentException();
   }
   $result=RoutePlanner::recommend($context,$plan);
   if($road){$result['mode']='local_osrm_estimate';$result['travel_source']='OpenStreetMap / OSRM car profile';$result['traffic_live']=false;$result['booking_authorized']=false;$result['legs']=$plan['legs'];}
   return [200,$result+['context_revision'=>$revision,'timezone'=>RoutePlanner::ZONE]];
  });
 }
}
