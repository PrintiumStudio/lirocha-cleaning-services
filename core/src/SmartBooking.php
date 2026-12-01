<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
final class SmartBooking {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 private function audit(array $a,string $action,?int $id,string $outcome='success'):void{$this->auth->audit((int)$a['id'],$action,'smart_booking',$id,$outcome);}
 private function lockAll():void{$this->q('SELECT pg_advisory_xact_lock(881208)');$this->q('SELECT pg_advisory_xact_lock(881209)');}
 private function lock(string $k):void{$this->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[$k]);}
 private function capacity(int $owner,int $team):?array{
  $r=$this->q('SELECT revision,config FROM core.booking_capacity WHERE owner_id=? AND team_id=? ORDER BY revision DESC LIMIT 1',[$owner,$team])->fetch();
  return $r?['revision'=>(int)$r['revision'],'config'=>BookingPlanner::capacity(json_decode($r['config'],false,16,JSON_THROW_ON_ERROR))]:null;
 }
 private function scope(int $owner):bool{return (int)$this->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()===$owner;}
 private function team(int $id):bool{return $this->q('SELECT active FROM core.team_members WHERE id=?',[$id])->fetchColumn()===true;}
 private function series(int $owner,int $id):?array{
  $r=$this->q('SELECT s.*,c.reason AS cancellation_reason FROM core.booking_series s LEFT JOIN core.booking_cancellations c ON c.series_id=s.id WHERE s.owner_id=? AND s.id=?',[$owner,$id])->fetch();
  return $r?:null;
 }
 private function cancel(array $actor,int $id,string $reason):void{
  $this->q('INSERT INTO core.booking_cancellations(series_id,author_id,reason) VALUES (?,?,?)',[$id,(int)$actor['id'],$reason]);$this->audit($actor,'proposal_'.$reason,$id);
 }
 private function occupied(array $slot,int $team,int $property,int $replace):bool{
  $args=[$slot['occupied_until'],$slot['occupied_from']];
  if($this->q("SELECT s.id FROM core.schedules s JOIN core.jobs j ON j.id=s.job_id WHERE j.status<>'cancelled' AND s.starts_at<CAST(? AS timestamptz) AND s.ends_at>CAST(? AS timestamptz) LIMIT 1",$args)->fetchColumn()!==false)return true;
  return $this->q('SELECT b.series_id FROM core.booking_slots b JOIN core.booking_series s ON s.id=b.series_id LEFT JOIN core.booking_cancellations c ON c.series_id=s.id WHERE c.series_id IS NULL AND s.id<>? AND (s.team_id=? OR s.property_id=?) AND b.occupied_from<CAST(? AS timestamptz) AND b.occupied_until>CAST(? AS timestamptz) LIMIT 1',[$replace,$team,$property,...$args])->fetchColumn()!==false;
 }
 private function capacityAction(array $a,array $actor,bool $save):array{
  ProfitIntelligence::exact($a,$save?['team_id','expected_revision','config']:['team_id']);$team=ProfitIntelligence::id($a['team_id']);$owner=(int)$actor['id'];
  if(!$this->scope($owner)||!$this->team($team))return [404,['error'=>'Not found']];
  $old=$this->capacity($owner,$team);if(!$save)return [200,['capacity'=>$old]];
  $expected=ProfitIntelligence::integer($a['expected_revision'],0,1000000);$config=BookingPlanner::capacity($a['config']);
  if(($old['revision']??0)!==$expected||$expected===1000000)return [409,['error'=>'Capacity revision conflict']];
  $v=$expected+1;$this->q('INSERT INTO core.booking_capacity(owner_id,team_id,revision,config) VALUES (?,?,?,CAST(? AS jsonb))',[$owner,$team,$v,json_encode($config,JSON_THROW_ON_ERROR)]);
  $this->audit($actor,'capacity_version',$team);return [201,['revision'=>$v,'config'=>$config]];
 }
 private function plan(array $a,array $actor,bool $save):array{
  $keys=['quote_id','start_date','start_minute','count','team_ids','state','locality_key','area_revision','route','replace_id'];
  if($save)$keys=array_merge($keys,['request_key','capacity_revision']);
  ProfitIntelligence::exact($a,$keys);$owner=(int)$actor['id'];$quote=ProfitIntelligence::id($a['quote_id']);$replace=$a['replace_id']===null?0:ProfitIntelligence::id($a['replace_id']);
  $date=$a['start_date'];BookingPlanner::day($date);$minute=ProfitIntelligence::integer($a['start_minute'],0,1439);$count=ProfitIntelligence::integer($a['count'],1,12);
  $state=ProfitIntelligence::choice($a['state'],['NH','MA']);$key=$a['locality_key'];if(!is_string($key)||strlen($key)>80||strlen($key)<1)throw new InvalidArgumentException();
  $rev=ProfitIntelligence::integer($a['area_revision'],1,2147483647);$teams=$a['team_ids'];
  if(!is_array($teams)||!array_is_list($teams)||count($teams)<1||count($teams)>8||($save&&count($teams)!==1))throw new InvalidArgumentException();
  $unique=[];foreach($teams as $t){$t=ProfitIntelligence::id($t);if(isset($unique[$t]))throw new InvalidArgumentException();$unique[$t]=true;}
  $request=null;$caprev=null;if($save){$request=$a['request_key'];if(!is_string($request)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request))throw new InvalidArgumentException();$caprev=ProfitIntelligence::integer($a['capacity_revision'],1,1000000);}
  if(!$this->scope($owner))return [404,['error'=>'Not found']];
  $this->lock('profit-policy:'.$owner);
  $q=$this->q('SELECT * FROM core.smart_quotes WHERE owner_id=? AND id=?',[$owner,$quote])->fetch();if(!$q)return [404,['error'=>'Not found']];
  $pid=(int)$q['property_id'];$this->lock('home-dna:'.$pid);
  $home=$this->q('SELECT r.revision,r.profile FROM core.home_properties p CROSS JOIN LATERAL (SELECT revision,profile FROM core.home_revisions WHERE property_id=p.id ORDER BY revision DESC LIMIT 1) r WHERE p.id=? AND p.owner_id=?',[$pid,$owner])->fetch();
  $policy=$this->q('SELECT version,config FROM core.profit_policies WHERE owner_id=? ORDER BY version DESC LIMIT 1',[$owner])->fetch();
  if(!$home||!$policy||(int)$home['revision']!==(int)$q['property_revision']||(int)$policy['version']!==(int)$q['policy_version']||$q['decision']!=='eligible_for_review')return [409,['error'=>'Current eligible quote required']];
  $raw=file_get_contents(__DIR__.'/../estimator-config.json');if($raw===false)throw new \RuntimeException();
  if(!$this->q("SELECT id FROM core.pricing_versions WHERE id=? AND version=1 AND status='published' AND checksum=? AND config_json=CAST(? AS jsonb)",[(int)$q['base_pricing_id'],hash('sha256',$raw),$raw])->fetchColumn())return [409,['error'=>'Canonical pricing required']];
  $inputs=ProfitIntelligence::inputs((array)json_decode($q['inputs'],false,16,JSON_THROW_ON_ERROR));
  $saved=json_decode($q['result'],true,16,JSON_THROW_ON_ERROR);
  $cost=ProfitIntelligence::calculate(ProfitIntelligence::policy(json_decode($policy['config'],false,16,JSON_THROW_ON_ERROR)),$inputs,HomeDNA::profile(json_decode($home['profile'],false,16,JSON_THROW_ON_ERROR)));
  if($cost!=$saved||$cost['decision']!=='eligible_for_review'||$cost['booking_authorized']!==false)return [409,['error'=>'Financial review required']];
  $area=(new ServiceAreas($this->p))->policy();if(!$area||$area['owner_id']!==$owner||$area['revision']!==$rev)return [409,['error'=>'Reload coverage policy']];
  $locality=$this->q('SELECT name,state FROM core.us_localities WHERE key=?',[$key])->fetch();if(!$locality||$locality['state']!==$state||strcasecmp($locality['name'],$inputs['city'])!==0)return [409,['error'=>'Quote locality mismatch']];
  if($replace){$old=$this->series($owner,$replace);if(!$old)return [404,['error'=>'Not found']];if($old['cancellation_reason']!==null||(int)$old['property_id']!==$pid)return [409,['error'=>'Active proposal for same property required']];}
  if($this->q('SELECT s.id FROM core.booking_series s LEFT JOIN core.booking_cancellations c ON c.series_id=s.id WHERE s.quote_id=? AND s.id<>? AND c.series_id IS NULL LIMIT 1',[$quote,$replace])->fetchColumn()!==false)return [409,['error'=>'Quote already has active proposal']];
  $dates=BookingPlanner::dates($date,$inputs['frequency'],$count);
  foreach($dates as $d)if(BookingPlanner::local($d,$minute)->getTimestamp()<=time())return [409,['error'=>'Future proposals only']];
  $route=BookingPlanner::route($a['route'],$area);
  $options=[];$rejected=[];
  foreach($teams as $team){
   $cap=$this->capacity($owner,$team);
   if(!$cap||!$this->team($team)){$rejected[]=['team_id'=>$team,'reason'=>'capacity_unavailable'];continue;}
   if($save&&$cap['revision']!==$caprev)return [409,['error'=>'Capacity changed']];
   $c=$cap['config'];$effective=(new ServiceAreas($this->p))->policy($team);
   $coverage=ServiceAreas::assess($effective,$state,$key,$route['air_miles'],$route['out_tenths']/10,$route['in_tenths']/10,$route['out_minutes'],$route['in_minutes']);
   if($coverage!=='within_supplied_inputs_only'){$rejected[]=['team_id'=>$team,'reason'=>$coverage];continue;}
   if($c['crew']<$inputs['crew']){$rejected[]=['team_id'=>$team,'reason'=>'insufficient_crew'];continue;}
   if($inputs['travel_minutes']<$route['out_minutes']+$route['in_minutes']+2*$c['buffer_minutes']||$inputs['distance_hundredths']<10*($route['out_tenths']+$route['in_tenths'])){$rejected[]=['team_id'=>$team,'reason'=>'travel_exceeds_quote_budget'];continue;}
   $slots=BookingPlanner::slots($dates,$minute,$cost['onsite_minutes'],$c,$route);
   if(!$slots){$rejected[]=['team_id'=>$team,'reason'=>'outside_work_or_break'];continue;}
   $near=0;$blocked=false;
   foreach($slots as $slot){
    if($this->occupied($slot,$team,$pid,$replace)){$blocked=true;break;}
    // Geographic affinity only: same locality/date/team, not an invented optimal route.
    $near+=(int)$this->q("SELECT count(*) FROM core.booking_slots b JOIN core.booking_series s ON s.id=b.series_id LEFT JOIN core.booking_cancellations c ON c.series_id=s.id WHERE s.owner_id=? AND s.team_id=? AND s.id<>? AND c.series_id IS NULL AND s.snapshot->>'locality_key'=? AND (b.starts_at AT TIME ZONE 'America/New_York')::date=CAST(? AS date)",[$owner,$team,$replace,$key,$slot['date']])->fetchColumn();
   }
   if($blocked){$rejected[]=['team_id'=>$team,'reason'=>'schedule_conflict'];continue;}
   $options[]=['team_id'=>$team,'capacity_revision'=>$cap['revision'],'same_locality_visits'=>$near,'coverage'=>$coverage,'slots'=>$slots];
  }
  usort($options,fn($x,$y)=>($y['same_locality_visits']<=>$x['same_locality_visits'])?:($x['team_id']<=>$y['team_id']));
  $result=['quote_id'=>$quote,'property_id'=>$pid,'property_revision'=>(int)$q['property_revision'],'policy_version'=>(int)$q['policy_version'],'area_revision'=>$rev,'state'=>$state,'locality_key'=>$key,'frequency'=>$inputs['frequency'],'route'=>$route,'price_cents'=>$cost['proposed_price_cents'],'margin_bps'=>$cost['margin_bps'],'options'=>$options,'rejected'=>$rejected,'booking_authorized'=>false,'traffic_live'=>false];
  if(!$save)return [200,$result];
  if(count($options)!==1)return [409,['error'=>'No eligible proposal','rejected'=>$rejected]];
  $o=$options[0];$snap=$result;unset($snap['options'],$snap['rejected']);$snap['selected']=$o;
  $id=(int)$this->q('INSERT INTO core.booking_series(owner_id,quote_id,property_id,team_id,capacity_revision,request_key,supersedes,snapshot) VALUES (?,?,?,?,?,CAST(? AS uuid),?,CAST(? AS jsonb)) RETURNING id',[$owner,$quote,$pid,$o['team_id'],$o['capacity_revision'],$request,$replace?:null,json_encode($snap,JSON_THROW_ON_ERROR)])->fetchColumn();
  foreach($o['slots'] as $s)$this->q('INSERT INTO core.booking_slots(series_id,ordinal,starts_at,ends_at,occupied_from,occupied_until) VALUES (?,?,CAST(? AS timestamptz),CAST(? AS timestamptz),CAST(? AS timestamptz),CAST(? AS timestamptz))',[$id,$s['ordinal'],$s['starts_at'],$s['ends_at'],$s['occupied_from'],$s['occupied_until']]);
  if($replace)$this->cancel($actor,$replace,(int)$old['team_id']===$o['team_id']?'rescheduled':'substituted');
  $this->audit($actor,'proposal_create',$id);
  return [201,['id'=>$id,'status'=>'proposed','snapshot'=>$snap]];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  try{
   if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
   if(!preg_match('~^/v1/admin/smart-booking/(capacity|save-capacity|preview|save|get|list|cancel)$~D',$path,$m))return [404,['error'=>'Not found']];
   if($method!=='POST')return [405,['error'=>'Method not allowed']];
   if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   if($query)throw new InvalidArgumentException();
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','smart_booking',null,'denied');return [401,['error'=>'Authentication required']];}
   if($actor['role']!=='owner'){$this->audit($actor,'proposal_authorize',null,'denied');return [403,['error'=>'Forbidden']];}
   $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;$action=$m[1];$owner=(int)$actor['id'];
   return Database::transaction($this->p,function()use($a,$actor,$action,$owner){
    $this->lockAll();
    if($action==='capacity'||$action==='save-capacity')return $this->capacityAction($a,$actor,$action==='save-capacity');
    if($action==='preview'||$action==='save')return $this->plan($a,$actor,$action==='save');
    if($action==='get'||$action==='cancel'){
     ProfitIntelligence::exact($a,['id']);$id=ProfitIntelligence::id($a['id']);$s=$this->series($owner,$id);
     if(!$s)return [404,['error'=>'Not found']];
     if($action==='cancel'){if($s['cancellation_reason']!==null)return [409,['error'=>'Already cancelled']];$this->cancel($actor,$id,'cancelled');return [200,['id'=>$id,'status'=>'cancelled','booking_authorized'=>false]];}
     return [200,['id'=>$id,'status'=>$s['cancellation_reason']===null?'proposed':'cancelled','reason'=>$s['cancellation_reason'],'snapshot'=>json_decode($s['snapshot'],true,16,JSON_THROW_ON_ERROR),'supersedes'=>$s['supersedes']===null?null:(int)$s['supersedes']]];
    }
    ProfitIntelligence::exact($a,['after_id','limit']);$after=ProfitIntelligence::integer($a['after_id'],0,9007199254740991);$limit=ProfitIntelligence::integer($a['limit'],1,25);
    $rows=$this->q("SELECT s.id,s.quote_id,s.property_id,s.team_id,s.created_at,CASE WHEN c.series_id IS NULL THEN 'proposed' ELSE 'cancelled' END AS status FROM core.booking_series s LEFT JOIN core.booking_cancellations c ON c.series_id=s.id WHERE s.owner_id=? AND s.id>? ORDER BY s.id LIMIT ".($limit+1),[$owner,$after])->fetchAll();
    $more=count($rows)>$limit;if($more)array_pop($rows);foreach($rows as &$r)foreach(['id','quote_id','property_id','team_id'] as $k)$r[$k]=(int)$r[$k];unset($r);
    return [200,['items'=>$rows,'next_after_id'=>$more?$rows[count($rows)-1]['id']:null]];
   });
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request or local time']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(\RuntimeException){return [503,['error'=>'Planning unavailable; review inputs and routing']];}
  catch(\Throwable){return [500,['error'=>'Internal error']];}
 }
}
