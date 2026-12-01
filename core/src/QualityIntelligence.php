<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/QualityPolicy.php';
final class QualityIntelligence {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $args=[]):\PDOStatement{$s=$this->p->prepare($sql);$s->execute($args);return $s;}
 private static function exact(array $a,array $keys):void{if(array_diff(array_keys($a),$keys)||array_diff($keys,array_keys($a)))throw new InvalidArgumentException();}
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>9007199254740991)throw new InvalidArgumentException();return $v;}
 private static function key(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v))throw new InvalidArgumentException();return $v;}
 private static function fail(int $c):array{return [$c,['error'=>match($c){401=>'Authentication required',403=>'Forbidden',404=>'Not found',409=>'Conflict',410=>'Evidence unavailable',default=>'Invalid request'}]];}
 private function scope(int $owner):bool{$v=$this->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();return $v===false||(int)$v===$owner;}
 private function lock(string $name):void{$this->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[$name]);}
 private function identity(string $role,string $authorization):?array{
  if($role==='owner'){
   $a=$this->auth->actor($authorization);if(!$a)return null;
   return ['kind'=>$a['role']==='owner'?'owner':'denied','actor'=>(int)$a['id'],'owner'=>(int)$a['id']];
  }
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return null;
  if($role==='customer'){
   $r=$this->q("SELECT a.id,a.owner_id,a.client_id FROM core.portal_sessions s JOIN core.portal_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND NOT EXISTS(SELECT 1 FROM core.portal_revocations x WHERE x.account_id=a.id)",[hash('sha256','portal-session:'.$m[1])])->fetch();
   return $r?['kind'=>$role,'actor'=>(int)$r['id'],'owner'=>(int)$r['owner_id'],'client'=>(int)$r['client_id']]:null;
  }
  $r=$this->q("SELECT a.id,a.owner_id,a.team_id FROM core.professional_sessions s JOIN core.professional_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id JOIN core.team_members t ON t.id=a.team_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND t.active AND NOT EXISTS(SELECT 1 FROM core.professional_revocations x WHERE x.account_id=a.id)",[hash('sha256','professional-session:'.$m[1])])->fetch();
  return $r?['kind'=>$role,'actor'=>(int)$r['id'],'owner'=>(int)$r['owner_id'],'team'=>(int)$r['team_id']]:null;
 }
 private function assignment(int $job):?array{
  $r=$this->q("SELECT j.id AS job_id,j.client_id,j.status,a.id AS assignment_id,a.team_id,a.updated_at AS assignment_updated_at,s.id AS schedule_id,s.starts_at,s.ends_at FROM core.jobs j JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id JOIN core.schedules s ON s.job_id=j.id WHERE j.id=? AND j.status IN ('scheduled','active','completed') AND t.active",[$job])->fetch();return $r?:null;
 }
 private function current(array $i):?array{
  $r=$this->assignment((int)$i['job_id']);if(!$r)return null;
  foreach(['job_id','client_id','team_id','assignment_id','assignment_updated_at','schedule_id','starts_at','ends_at'] as $k)if((string)$r[$k]!== (string)$i[$k])return null;
  return $r;
 }
 private function visible(array $i,array $a):bool{
  if((int)$i['owner_id']!==$a['owner'])return false;
  if($a['kind']==='owner')return true;
  if($a['kind']==='customer')return (int)$i['client_id']===$a['client'];
  return (int)$i['team_id']===$a['team']&&$this->current($i)!==null&&strtotime($i['ends_at'])>=time()-86400&&strtotime($i['starts_at'])<=time()+14*86400;
 }
 private function inspection(int $id,array $a):?array{
  $i=$this->q('SELECT * FROM core.quality_inspections WHERE id=? AND owner_id=?',[$id,$a['owner']])->fetch();return $i&&$this->visible($i,$a)?$i:null;
 }
 private function create(array $a,array $actor):array{
  self::exact($a,['job_id','property_id','request_key']);$job=self::id($a['job_id']);$pid=self::id($a['property_id']);$key=self::key($a['request_key']);$owner=$actor['owner'];
  $r=$this->assignment($job);if(!$r)return self::fail(404);
  $this->lock('home-dna:'.$pid);
  $p=$this->q("SELECT p.client_id,r.revision,r.profile FROM core.home_properties p JOIN core.home_revisions r ON r.property_id=p.id WHERE p.id=? AND p.owner_id=? AND p.client_id=? ORDER BY r.revision DESC LIMIT 1",[$pid,$owner,$r['client_id']])->fetch();if(!$p)return self::fail(404);
  $old=$this->q('SELECT * FROM core.quality_inspections WHERE owner_id=? AND request_key=?',[$owner,$key])->fetch();
  if($old)return (int)$old['job_id']===$job&&(int)$old['property_id']===$pid&&$this->current($old)?[200,['id'=>(int)$old['id']]]:self::fail(409);
  if($this->q('SELECT 1 FROM core.quality_inspections WHERE owner_id=? AND job_id=?',[$owner,$job])->fetchColumn())return self::fail(409);
  $list=QualityPolicy::checklist(json_decode($p['profile'],true,32,JSON_THROW_ON_ERROR));
  $id=(int)$this->q('INSERT INTO core.quality_inspections(owner_id,job_id,client_id,team_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,property_id,property_revision,policy_version,checklist,request_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,CAST(? AS jsonb),?) RETURNING id',[$owner,$job,$r['client_id'],$r['team_id'],$r['assignment_id'],$r['assignment_updated_at'],$r['schedule_id'],$r['starts_at'],$r['ends_at'],$pid,$p['revision'],QualityPolicy::VERSION,json_encode($list,JSON_THROW_ON_ERROR),$key])->fetchColumn();
  $this->auth->audit($owner,'create','quality_inspection',$id,'success');return [201,['id'=>$id]];
 }
 private function state(array $i):array{
  $list=json_decode($i['checklist'],true,32,JSON_THROW_ON_ERROR);
  $s=['items'=>$list,'results'=>[],'self_checks'=>[],'corrections'=>[],'phase'=>'open','published'=>false,'consent_id'=>null,'feedback'=>null,'evidence'=>[],'ever_failed'=>[],'first_final'=>null,'last_final'=>null,'round'=>1,'event_count'=>0];
  $events=$this->q('SELECT id,kind,item_key,data,created_at FROM core.quality_events WHERE inspection_id=? ORDER BY id LIMIT 5001',[$i['id']])->fetchAll();
  if(count($events)>5000)throw new InvalidArgumentException();
  foreach($events as $e){$d=json_decode($e['data'],true,16,JSON_THROW_ON_ERROR);$k=$e['item_key'];$s['event_count']++;
   switch($e['kind']){
   case 'self_check':$s['self_checks'][$k]=$d['result'];break;
   case 'assess':
    $s['results'][$k]=$d['result'];
    if($d['result']==='fail'){$s['ever_failed'][$k]=true;$s['corrections'][$k]=['status'=>'open','reason'=>$d['reason'],'due_at'=>$d['due_at'],'verified_at'=>null];}break;
   case 'claim':$s['corrections'][$k]['status']='claimed';break;
   case 'verify':
    if($d['result']==='pass'){$s['results'][$k]='pass';$s['corrections'][$k]['status']='resolved';$s['corrections'][$k]['verified_at']=$e['created_at'];}
    else{$s['corrections'][$k]['status']='open';$s['corrections'][$k]['reason']=$d['reason'];}break;
   case 'finalize':$s['phase']='finalized';$s['last_final']=$d;$s['first_final']??=$d;break;
   case 'reopen':$s['phase']='open';$s['published']=false;$s['round']++;break;
   case 'publish':$s['published']=true;break;
   case 'consent':$s['consent_id']=(int)$e['id'];break;
   case 'withdraw':$s['consent_id']=null;break;
   case 'feedback':$s['feedback']=$d['stars'];break;
   case 'evidence':$s['evidence'][]=['id'=>(int)$e['id'],'item_key'=>$k,'consent_id'=>$d['consent_id'],'expires_at'=>$d['expires_at'],'sha256'=>$d['sha256']];break;
   }
  }
  $s['summary']=QualityPolicy::score($list,$s['results']);return $s;
 }
 private function evidenceActive(array $e,array $s):bool{return $s['consent_id']!==null&&$e['consent_id']===$s['consent_id']&&$e['expires_at']>time();}
 private function project(array $i,array $a,array $s,bool $detail):array{
  $v=['id'=>(int)$i['id'],'job_id'=>(int)$i['job_id'],'phase'=>$s['phase'],'published'=>$s['published'],'photo_consent'=>$s['consent_id']!==null,'feedback'=>$s['feedback']];
  if($a['kind']==='customer'){
   $v['phase']=$s['published']?'published':'pending';
   if($s['published'])$v['score']=$s['last_final']['score'];
   return $v;
  }
  $v+=['property_revision'=>(int)$i['property_revision'],'policy_version'=>(int)$i['policy_version'],'round'=>$s['round'],'summary'=>$s['summary'],'current_assignment'=>$this->current($i)!==null];
  if($a['kind']==='owner')$v+=['property_id'=>(int)$i['property_id'],'team_id'=>(int)$i['team_id'],'evidence'=>array_values(array_filter($s['evidence'],fn($e)=>$this->evidenceActive($e,$s)))];
  if($detail){
   $v['items']=array_map(function($item)use($s){$k=$item['key'];return $item+['result'=>$s['results'][$k]??null,'self_check'=>$s['self_checks'][$k]??null,'correction'=>$s['corrections'][$k]??null];},$s['items']);
   if($a['kind']==='owner'){$v['first_final']=$s['first_final'];$v['last_final']=$s['last_final'];}
  }
  return $v;
 }
 private function listing(array $a,array $actor):array{
  self::exact($a,['after_id','limit']);if(!is_int($a['after_id'])||$a['after_id']<0||$a['after_id']>9007199254740991||!is_int($a['limit'])||$a['limit']<1||$a['limit']>25)throw new InvalidArgumentException();
  $params=[$actor['owner'],$a['after_id']];$where='owner_id=? AND id>?';
  if($actor['kind']==='customer'){$where.=' AND client_id=?';$params[]=$actor['client'];}
  if($actor['kind']==='professional'){$where.=' AND team_id=? AND ends_at>=now()-interval \'24 hours\' AND starts_at<=now()+interval \'14 days\'';$params[]=$actor['team'];}
  $rows=$this->q("SELECT * FROM core.quality_inspections WHERE $where ORDER BY id LIMIT ".$a['limit'],$params)->fetchAll();$out=[];$cursor=$a['after_id'];
  foreach($rows as $i){$cursor=(int)$i['id'];if($this->visible($i,$actor))$out[]=$this->project($i,$actor,$this->state($i),false);}
  return [200,['items'=>$out,'next_after_id'=>$cursor,'has_more'=>count($rows)===$a['limit']]];
 }
 private function metrics(array $a,array $actor):array{
  self::exact($a,['days']);if(!in_array($a['days'],[30,90],true))throw new InvalidArgumentException();
  $rows=$this->q("SELECT * FROM core.quality_inspections WHERE owner_id=? AND created_at>=now()-make_interval(days=>CAST(? AS integer)) ORDER BY id LIMIT 201",[$actor['owner'],$a['days']])->fetchAll();
  $partial=count($rows)>200;$rows=array_slice($rows,0,200);
  $final=0;$sum=0;$allItems=0;$answered=0;$rework=0;$stars=0;$ratings=0;$open=0;$overdue=0;$categories=[];
  foreach($rows as $i){$s=$this->state($i);$allItems+=$s['summary']['total'];$answered+=$s['summary']['answered'];
   if($s['last_final']!==null){$final++;$sum+=$s['last_final']['score'];if($s['ever_failed'])$rework++;}
   if($s['feedback']!==null){$stars+=$s['feedback'];$ratings++;}
   foreach($s['items'] as $item){$k=$item['key'];if(isset($s['ever_failed'][$k]))$categories[$i['property_id'].':'.$item['category']][(int)$i['id']]=true;}
   foreach($s['corrections'] as $c)if($c['status']!=='resolved'){$open++;if($c['due_at']<time())$overdue++;}
  }
  $repeat=0;foreach($categories as $set)if(count($set)>1)$repeat++;
  return [200,['days'=>$a['days'],'inspections'=>count($rows),'finalized'=>$final,'average_score'=>$final?round($sum/$final,2):null,'completion_percent'=>$allItems?round(100*$answered/$allItems,2):null,'rework_count'=>$rework,'rework_percent'=>$final?round(100*$rework/$final,2):null,'rating_count'=>$ratings,'average_rating'=>$ratings?round($stars/$ratings,2):null,'open_corrections'=>$open,'overdue_corrections'=>$overdue,'recurring_property_categories'=>$repeat,'partial'=>$partial,'targets'=>QualityPolicy::TARGETS,'disciplinary_authorized'=>false]];
 }
 private function mutate(array $a,array $actor):array{
  self::exact($a,['inspection_id','request_key','kind','item_key','result','reason','stars']);$id=self::id($a['inspection_id']);$key=self::key($a['request_key']);$kind=$a['kind'];$item=$a['item_key'];$result=$a['result'];$reason=$a['reason'];$stars=$a['stars'];$role=$actor['kind'];
  $allowed=['owner'=>['assess','verify','finalize','reopen','publish','evidence'],'professional'=>['self_check','claim','evidence'],'customer'=>['consent','withdraw','feedback']];
  if(!is_string($kind)||!in_array($kind,$allowed[$role],true))return self::fail(403);
  $i=$this->inspection($id,$actor);if(!$i)return self::fail(404);
  $current=$this->current($i);
  if($role!=='customer'&&(!$current||($role==='professional'&&(time()<strtotime($i['starts_at'])-3600||time()>strtotime($i['ends_at'])+86400))))return self::fail(409);
  if(in_array($kind,['self_check','assess','claim','verify','evidence'],true)){if(!is_string($item)||!preg_match('/^[a-z0-9-]{1,80}$/D',$item))throw new InvalidArgumentException();}
  elseif($item!==null)throw new InvalidArgumentException();
  if(!in_array($kind,['self_check','assess','verify'],true)&&$result!==null)throw new InvalidArgumentException();
  if(!in_array($kind,['assess','verify','reopen'],true)&&$reason!==null)throw new InvalidArgumentException();
  if($kind!=='feedback'&&$stars!==null)throw new InvalidArgumentException();
  $hash=hash('sha256',json_encode([$kind,$item,$result,$reason,$stars],JSON_THROW_ON_ERROR));
  $old=$this->q('SELECT id,payload_hash FROM core.quality_events WHERE inspection_id=? AND actor_kind=? AND actor_id=? AND request_key=?',[$id,$role,$actor['actor'],$key])->fetch();
  if($old)return hash_equals(trim($old['payload_hash']),$hash)?[200,['event_id'=>(int)$old['id']]]:self::fail(409);
  $s=$this->state($i);if($s['event_count']>=5000)return self::fail(409);
  $task=null;foreach($s['items'] as $t)if($t['key']===$item)$task=$t;
  if($item!==null&&!$task)return self::fail(404);
  $d=[];$c=$item===null?null:($s['corrections'][$item]??null);
  switch($kind){
  case 'self_check':
   if(!in_array($result,['done','issue'],true))throw new InvalidArgumentException();
   if($s['phase']!=='open'||isset($s['self_checks'][$item]))return self::fail(409);$d=['result'=>$result];break;
  case 'assess':
   if(!in_array($result,['pass','fail','na'],true))throw new InvalidArgumentException();
   if($result==='na'&&(!in_array($reason,QualityPolicy::REASONS,true)||$task['mandatory']))throw new InvalidArgumentException();
   if($result==='fail'&&!in_array($reason,QualityPolicy::FAILURES,true))throw new InvalidArgumentException();
   if($result==='pass'&&$reason!==null)throw new InvalidArgumentException();
   if($s['phase']!=='open'||isset($s['results'][$item]))return self::fail(409);
   $d=['result'=>$result,'reason'=>$reason];if($result==='fail')$d['due_at']=time()+($task['mandatory']||$reason==='safety'?86400:172800);break;
  case 'claim':
   if(!$c||$c['status']!=='open')return self::fail(409);break;
  case 'verify':
   if(!in_array($result,['pass','fail'],true)||($result==='pass'&&$reason!==null)||($result==='fail'&&!in_array($reason,QualityPolicy::FAILURES,true)))throw new InvalidArgumentException();
   if($s['phase']!=='open'||!$c||$c['status']!=='claimed')return self::fail(409);$d=['result'=>$result,'reason'=>$reason];break;
  case 'finalize':
   if($s['phase']!=='open'||$s['summary']['score']===null)return self::fail(409);$d=$s['summary']+['round'=>$s['round']];break;
  case 'reopen':
   if(!in_array($reason,['correction_review','quality_review'],true))throw new InvalidArgumentException();
   if($s['phase']!=='finalized')return self::fail(409);$d=['reason'=>$reason];break;
  case 'publish':
   if($s['phase']!=='finalized'||$s['published']||$current['status']!=='completed')return self::fail(409);break;
  case 'consent':
   if($s['consent_id']!==null)return self::fail(409);break;
  case 'withdraw':
   if($s['consent_id']===null)return self::fail(409);break;
  case 'feedback':
   if(!is_int($stars)||$stars<1||$stars>5)throw new InvalidArgumentException();
   $status=$this->q('SELECT status FROM core.jobs WHERE id=? AND client_id=?',[$i['job_id'],$actor['client']])->fetchColumn();
   if(!$s['published']||$status!=='completed'||$s['feedback']!==null)return self::fail(409);$d=['stars'=>$stars];break;
  case 'evidence':
   if($s['consent_id']===null||$s['phase']!=='open')return self::fail(409);
   foreach($s['evidence'] as $e)if($e['item_key']===$item&&$this->evidenceActive($e,$s))return self::fail(409);
   $d=['consent_id'=>$s['consent_id'],'expires_at'=>time()+7*86400,'sha256'=>hash('sha256',QualityPolicy::fixture()),'fixture'=>'synthetic-tile-v1'];break;
  }
  $eid=(int)$this->q('INSERT INTO core.quality_events(inspection_id,actor_kind,actor_id,request_key,kind,item_key,data,payload_hash) VALUES (?,?,?,?,?,?,CAST(? AS jsonb),?) RETURNING id',[$id,$role,$actor['actor'],$key,$kind,$item,json_encode((object)$d,JSON_THROW_ON_ERROR),$hash])->fetchColumn();
  $this->auth->audit($role==='owner'?$actor['actor']:null,'record','quality_event',$eid,'success');return [201,['event_id'=>$eid]];
 }
 private function evidence(array $a,array $actor):array{
  self::exact($a,['inspection_id','evidence_id']);$i=$this->inspection(self::id($a['inspection_id']),$actor);$eid=self::id($a['evidence_id']);if(!$i)return self::fail(404);
  $s=$this->state($i);foreach($s['evidence'] as $e)if($e['id']===$eid){
   if(!$this->evidenceActive($e,$s)||!$this->current($i))return self::fail(410);
   $png=QualityPolicy::fixture();if(!hash_equals($e['sha256'],hash('sha256',$png)))return self::fail(409);
   $this->auth->audit($actor['actor'],'view','quality_evidence',$eid,'success');
   return [200,['mime'=>'image/png','base64'=>base64_encode($png),'sha256'=>$e['sha256'],'expires_at'=>$e['expires_at'],'synthetic'=>true]];
  }return self::fail(404);
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin|customer-portal|professional-portal)/quality/([a-z]+)$~D',$path,$m))return self::fail(404);
  $role=match($m[1]){'admin'=>'owner','customer-portal'=>'customer','professional-portal'=>'professional'};$action=$m[2];
  if(!in_array($action,$role==='owner'?['create','list','get','event','metrics','evidence']:['list','get','event'],true))return self::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return self::fail(400);
  if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
  if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
  return Database::transaction($this->p,function()use($role,$action,$a,$authorization){
   $this->lock('quality-intelligence:v1');$this->lock('customer-portal:v1');$this->lock('professional-portal:v1');
   $this->q('SELECT pg_advisory_xact_lock(881208)');$this->q('SELECT pg_advisory_xact_lock(881209)');
   $actor=$this->identity($role,$authorization);if(!$actor)return self::fail(401);if($actor['kind']!==$role||!$this->scope($actor['owner']))return self::fail(403);
   if($action==='create')return $this->create($a,$actor);
   if($action==='list')return $this->listing($a,$actor);
   if($action==='metrics')return $this->metrics($a,$actor);
   if($action==='event')return $this->mutate($a,$actor);
   if($action==='evidence')return $this->evidence($a,$actor);
   self::exact($a,['inspection_id']);$i=$this->inspection(self::id($a['inspection_id']),$actor);if(!$i)return self::fail(404);return [200,$this->project($i,$actor,$this->state($i),true)];
  });
 }
}
