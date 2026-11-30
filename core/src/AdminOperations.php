<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use DateTimeImmutable;
use DateTimeZone;
final class AdminConflict extends RuntimeException {}
final class AdminMissing extends RuntimeException {}
final class AdminOperations {
 private const SERVICE=['residential'=>'Residential Cleaning','deep'=>'Deep Cleaning','move'=>'Move In / Move Out','commercial'=>'Commercial Cleaning'];
 private const READ=['clients'=>'id,name,email,phone,created_at,updated_at','estimates'=>'id,lead_id,client_id,pricing_version_id,city,service,frequency,total_cents,labor_minutes,status,created_at,updated_at','jobs'=>'id,estimate_id,client_id,status,created_at,updated_at','schedules'=>'id,job_id,starts_at,ends_at,timezone','audit'=>'id,actor_id,action,entity_type,entity_id,outcome,created_at'];
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $params=[]):\PDOStatement{
  $q=$this->p->prepare($sql);
  foreach(array_values($params) as $i=>$v)$q->bindValue($i+1,$v,$v===null?PDO::PARAM_NULL:(is_bool($v)?PDO::PARAM_BOOL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)));
  $q->execute();return $q;
 }
 private function row(string $sql,array $p):array{$row=$this->q($sql,$p)->fetch();if(!$row)throw new AdminMissing();return $row;}
 private static function obj(string $raw,array $required,array $optional=[]):array{
  $v=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($v))throw new InvalidArgumentException();
  $v=(array)$v;if(array_diff($required,array_keys($v))||array_diff(array_keys($v),array_merge($required,$optional)))throw new InvalidArgumentException();return $v;
 }
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>999999999999999999)throw new InvalidArgumentException();return $v;}
 private static function page(array $q):array{
  if(array_diff(array_keys($q),['limit','offset']))throw new InvalidArgumentException();
  $l=$q['limit']??'25';$o=$q['offset']??'0';
  if(!is_string($l)||!is_string($o)||!preg_match('/^[1-9][0-9]?$/D',$l)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$o)||(int)$l>50)throw new InvalidArgumentException();return [(int)$l,(int)$o];
 }
 private function audit(array $actor,string $action,string $entity,int $id):void{$this->auth->audit((int)$actor['id'],$action,$entity,$id,'success');}
 private static function transition(array $a,string $current,array $map):string{
  if(!is_string($a['expected_status'])||!is_string($a['status']))throw new InvalidArgumentException();
  if($a['expected_status']!==$current||!in_array($a['status'],$map[$current]??[],true))throw new AdminConflict();return $a['status'];
 }
 private function counts(string $table):array{
  $out=[];foreach($this->q('SELECT status,count(*) AS n FROM core.'.$table.' GROUP BY status')->fetchAll() as $r)$out[$r['status']]=(int)$r['n'];return $out;
 }
 private function overview():array{
  return ['leads'=>$this->counts('leads'),'clients'=>(int)$this->q('SELECT count(*) FROM core.clients')->fetchColumn(),'estimates'=>$this->counts('estimates'),'jobs'=>$this->counts('jobs'),'upcoming'=>(int)$this->q("SELECT count(*) FROM core.schedules s JOIN core.jobs j ON j.id=s.job_id WHERE j.status='scheduled' AND s.starts_at>=now()")->fetchColumn()];
 }
 private function lead(int $id):array{return $this->row('SELECT id,client_id,status,name,email,phone,city,service FROM core.leads WHERE id=? FOR UPDATE',[$id]);}
 private function estimate(int $id):array{return $this->row('SELECT '.self::READ['estimates'].' FROM core.estimates WHERE id=? FOR UPDATE',[$id]);}
 private function job(int $id):array{return $this->row('SELECT '.self::READ['jobs'].' FROM core.jobs WHERE id=? FOR UPDATE',[$id]);}
 private function leadChange(int $id,array $a,array $actor,bool $convert):array{
  return Database::transaction($this->p,function()use($id,$a,$actor,$convert){
   $l=$this->lead($id);
   if($convert){
    if(!is_string($a['expected_status']))throw new InvalidArgumentException();
    if($a['expected_status']!=='contacted'||$l['status']!=='contacted'||$l['client_id']!==null)throw new AdminConflict();
    $cid=(int)$this->q('INSERT INTO core.clients(name,email,phone) VALUES (?,?,?) RETURNING id',[$l['name'],Auth::email($l['email']),$l['phone']])->fetchColumn();
    $this->q("UPDATE core.leads SET status='converted',client_id=?,updated_at=now() WHERE id=?",[$cid,$id]);
    $this->audit($actor,'convert','lead',$id);$this->audit($actor,'create','client',$cid);
    return [201,['id'=>$id,'client_id'=>$cid,'status'=>'converted']];
   }
   $s=self::transition($a,$l['status'],['new'=>['contacted','closed'],'contacted'=>['closed']]);
   $this->q('UPDATE core.leads SET status=?,updated_at=now() WHERE id=?',[$s,$id]);$this->audit($actor,'transition','lead',$id);return [200,['id'=>$id,'status'=>$s]];
  });
 }
 private function saveEstimate(array $a,array $actor):array{
  $lid=self::id($a['lead_id']);unset($a['lead_id']);
  if(!is_array($a['rooms'])||count($a['rooms'])<1)throw new InvalidArgumentException();
  $r=Estimate::calculate($a);
  // Every canonical room base is integer; size percentage times heavy
  // percentage times service percentage is divisible by 100 for v1.
  // Thus labor minutes have at most four decimal places. Guard future config.
  $minutes=number_format($r['laborMin'],4,'.','');
  if(abs((float)$minutes-$r['laborMin'])>0.000000001)throw new AdminConflict();
  $raw=file_get_contents(__DIR__.'/../estimator-config.json');if($raw===false)throw new RuntimeException();
  return Database::transaction($this->p,function()use($a,$actor,$lid,$r,$minutes,$raw){
   $l=$this->lead($lid);
   if($l['status']==='closed'||$l['city']!==$a['city']||$l['service']!==(self::SERVICE[$a['service']]??null))throw new AdminConflict();
   $price=$this->q("SELECT id FROM core.pricing_versions WHERE version=? AND status='published' AND checksum=? AND config_json=CAST(? AS jsonb)",[$a['version'],hash('sha256',$raw),$raw])->fetchColumn();
   if($price===false)throw new AdminConflict();
   $id=(int)$this->q('INSERT INTO core.estimates(lead_id,client_id,pricing_version_id,city,service,frequency,total_cents,labor_minutes) VALUES (?,?,?,?,?,?,?,?) RETURNING id',[$lid,$l['client_id'],$price,$a['city'],$a['service'],$a['frequency'],$r['price']*100,$minutes])->fetchColumn();
   foreach($a['rooms'] as $room)$this->q('INSERT INTO core.estimate_rooms(estimate_id,room_type,size,heavy,quantity,position) VALUES (?,?,?,?,1,?)',[$id,$room->type,$room->size,$room->heavy,$room->position]);
   $this->audit($actor,'create','estimate',$id);return [201,['id'=>$id,'status'=>'draft','total_cents'=>$r['price']*100,'time'=>$r['time']]];
  });
 }
 private function estimateChange(int $id,array $a,array $actor):array{
  return Database::transaction($this->p,function()use($id,$a,$actor){
   $e=$this->estimate($id);$s=self::transition($a,$e['status'],['draft'=>['requested','expired'],'requested'=>['accepted','declined','expired']]);
   $this->q('UPDATE core.estimates SET status=?,updated_at=now() WHERE id=?',[$s,$id]);$this->audit($actor,'transition','estimate',$id);return [200,['id'=>$id,'status'=>$s]];
  });
 }
 private function createJob(array $a,array $actor):array{
  $eid=self::id($a['estimate_id']);
  return Database::transaction($this->p,function()use($eid,$actor){
   $e=$this->estimate($eid);if($e['status']!=='accepted'||$e['lead_id']===null)throw new AdminConflict();
   $l=$this->lead((int)$e['lead_id']);
   if($l['status']!=='converted'||$l['client_id']===null||($e['client_id']!==null&&(int)$e['client_id']!==(int)$l['client_id']))throw new AdminConflict();
   if($this->q('SELECT id FROM core.jobs WHERE estimate_id=?',[$eid])->fetchColumn()!==false)throw new AdminConflict();
   if($e['client_id']===null)$this->q('UPDATE core.estimates SET client_id=?,updated_at=now() WHERE id=?',[$l['client_id'],$eid]);
   $id=(int)$this->q('INSERT INTO core.jobs(estimate_id,client_id) VALUES (?,?) RETURNING id',[$eid,$l['client_id']])->fetchColumn();
   $this->audit($actor,'create','job',$id);return [201,['id'=>$id,'status'=>'pending']];
  });
 }
 private static function date(mixed $s):DateTimeImmutable{
  if(!is_string($s)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D',$s))throw new InvalidArgumentException();
  $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$s);
  if(!$d||$d->format('Y-m-d\TH:i:sP')!==$s||$d->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d\TH:i:sP')!==$s)throw new InvalidArgumentException();return $d;
 }
 private function schedule(int $id,array $a,array $actor):array{
  if($a['timezone']!=='America/New_York'||!is_string($a['expected_status']))throw new InvalidArgumentException();
  $start=self::date($a['starts_at']);$end=self::date($a['ends_at']);if($end<=$start)throw new InvalidArgumentException();
  return Database::transaction($this->p,function()use($id,$a,$actor,$start,$end){
   $this->q('SELECT pg_advisory_xact_lock(881208)');
   $j=$this->job($id);if($j['status']!==$a['expected_status']||!in_array($j['status'],['pending','scheduled'],true))throw new AdminConflict();
   if($this->q("SELECT s.id FROM core.schedules s JOIN core.jobs j ON j.id=s.job_id WHERE s.job_id<>? AND j.status<>'cancelled' AND s.starts_at<CAST(? AS timestamptz) AND s.ends_at>CAST(? AS timestamptz) LIMIT 1",[$id,$end->format(DATE_ATOM),$start->format(DATE_ATOM)])->fetchColumn()!==false)throw new AdminConflict();
   $sid=$this->q('INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,?,?,?) ON CONFLICT (job_id) DO UPDATE SET starts_at=EXCLUDED.starts_at,ends_at=EXCLUDED.ends_at,timezone=EXCLUDED.timezone RETURNING id',[$id,$start->format(DATE_ATOM),$end->format(DATE_ATOM),$a['timezone']])->fetchColumn();
   $this->q("UPDATE core.jobs SET status='scheduled',updated_at=now() WHERE id=?",[$id]);$this->audit($actor,'schedule','job',$id);return [200,['id'=>$id,'schedule_id'=>(int)$sid,'status'=>'scheduled']];
  });
 }
 private function jobChange(int $id,array $a,array $actor):array{
  return Database::transaction($this->p,function()use($id,$a,$actor){
   $this->q('SELECT pg_advisory_xact_lock(881208)');$j=$this->job($id);
   $s=self::transition($a,$j['status'],['pending'=>['cancelled'],'scheduled'=>['active','cancelled'],'active'=>['completed','cancelled']]);
   $this->q('UPDATE core.jobs SET status=?,updated_at=now() WHERE id=?',[$s,$id]);$this->audit($actor,'transition','job',$id);return [200,['id'=>$id,'status'=>$s]];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $contentType,string $raw):array{
  try{
   $action=null;$entity=null;$id=null;
   if(preg_match('~^/v1/admin/(overview|clients|estimates|jobs|schedules|audit)$~D',$path,$m)){$entity=$m[1];$allowed=in_array($entity,['estimates','jobs'],true)?['GET','POST']:['GET'];}
   elseif(preg_match('~^/v1/admin/(clients|estimates|jobs)/([1-9][0-9]{0,17})$~D',$path,$m)){$entity=$m[1];$id=(int)$m[2];$allowed=['GET'];}
   elseif(preg_match('~^/v1/admin/(leads|estimates|jobs)/([1-9][0-9]{0,17})/(transition|convert|schedule)$~D',$path,$m)){
    [$all,$entity,$sid,$action]=$m;$id=(int)$sid;
    if(($action==='convert'&&$entity!=='leads')||($action==='schedule'&&$entity!=='jobs'))return [404,['error'=>'Not found']];$allowed=['POST'];
   }else return [404,['error'=>'Not found']];
   if(!in_array($method,$allowed,true))return [405,['error'=>'Method not allowed']];
   if($method==='POST'&&strtolower(trim(explode(';',$contentType)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','request',null,'denied');return [401,['error'=>'Authentication required']];}
   if(!in_array($actor['role'],['owner','staff','viewer'],true)||($method==='POST'&&$actor['role']==='viewer')||($entity==='audit'&&$actor['role']!=='owner')){
    $this->auth->audit((int)$actor['id'],'authorize','request',null,'denied');return [403,['error'=>'Forbidden']];
   }
   if($method==='GET'){
    if($entity==='overview'){if($query)throw new InvalidArgumentException();return [200,$this->overview()];}
    $table=$entity==='audit'?'audit_events':$entity;$cols=self::READ[$entity];
    if($id!==null){
     if($query)throw new InvalidArgumentException();$r=$this->row('SELECT '.$cols.' FROM core.'.$table.' WHERE id=?',[$id]);
     if($entity==='estimates')$r['rooms']=$this->q('SELECT room_type,size,heavy,quantity,position FROM core.estimate_rooms WHERE estimate_id=? ORDER BY position',[$id])->fetchAll();
     if($entity==='jobs')$r['schedule']=$this->q('SELECT '.self::READ['schedules'].' FROM core.schedules WHERE job_id=?',[$id])->fetch()?:null;
     return [200,$r];
    }
    [$limit,$offset]=self::page($query);return [200,['items'=>$this->q('SELECT '.$cols.' FROM core.'.$table.' ORDER BY id LIMIT ? OFFSET ?',[$limit,$offset])->fetchAll()]];
   }
   if($query)throw new InvalidArgumentException();
   if($entity==='estimates'&&$id===null)return $this->saveEstimate(self::obj($raw,['lead_id','rooms','service','frequency','city','version'],['estimated_price']),$actor);
   if($entity==='jobs'&&$id===null)return $this->createJob(self::obj($raw,['estimate_id']),$actor);
   if($action==='convert')return $this->leadChange($id,self::obj($raw,['expected_status']),$actor,true);
   if($action==='schedule')return $this->schedule($id,self::obj($raw,['expected_status','starts_at','ends_at','timezone']),$actor);
   $a=self::obj($raw,['expected_status','status']);
   return match($entity){'leads'=>$this->leadChange($id,$a,$actor,false),'estimates'=>$this->estimateChange($id,$a,$actor),'jobs'=>$this->jobChange($id,$a,$actor),default=>[404,['error'=>'Not found']]};
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request']];}
  catch(AdminMissing){return [404,['error'=>'Not found']];}
  catch(AdminConflict){return [409,['error'=>'State or pricing conflict']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(\Throwable){return [500,['error'=>'Internal error']];}
 }
}
