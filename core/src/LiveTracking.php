<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/SmartETA.php';
final class LiveTracking {
 public function __construct(private PDO $p){}
 private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($args);return $q;}
 private static function exact(array $a,array $keys):void{$k=array_keys($a);sort($k);sort($keys);if($k!==$keys)throw new InvalidArgumentException();}
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>9007199254740991)throw new InvalidArgumentException();return $v;}
 private static function num(mixed $v,float $min,float $max):float{if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<$min||$v>$max)throw new InvalidArgumentException();return (float)$v;}
 public static function meters(float $a,float $b,float $c,float $d):float{$x=sin(deg2rad($c-$a)/2)**2+cos(deg2rad($a))*cos(deg2rad($c))*sin(deg2rad($d-$b)/2)**2;return 12742000*asin(sqrt(max(0,min(1,$x))));}
 private function clear(int $id,string $status):void{$this->q("UPDATE core.tracking_sessions SET status=?,lat=NULL,lon=NULL,accuracy=NULL,fix_at=NULL,updated_at=now() WHERE job_id=?",[$status,$id]);}
 private function view(array $r,bool $includeEta=false):array{
  $position=null;$distance=null;
  if($r['status']==='en_route'&&$r['fix_at']!==null&&strtotime($r['fix_at'])>=time()-60){
   $position=['lat'=>(float)$r['lat'],'lon'=>(float)$r['lon'],'accuracy_m'=>(float)$r['accuracy'],'observed_at'=>$r['fix_at']];
   $distance=(int)round(self::meters((float)$r['lat'],(float)$r['lon'],(float)$r['dest_lat'],(float)$r['dest_lon']));
  }
  $eta=$includeEta&&$position!==null?SmartETA::estimate($r):SmartETA::unavailable();
  // Recheck freshness after the bounded local engine call while holding the existing authorization lock.
  if($position!==null&&(strtotime($r['fix_at'])<time()-60||strtotime($r['ends_at'])<=time())){$position=null;$distance=null;$eta=SmartETA::unavailable();}
  return ['job_id'=>(int)$r['job_id'],'status'=>$r['status'],'position'=>$position,'straight_line_m'=>$distance,'approaching'=>$distance!==null&&$distance<=500,'updated_at'=>$r['updated_at']]+$eta;
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $contentType,string $raw):array{
  $action=substr($path,strlen('/v1/tracking/'));
  if(!in_array($action,['issue','owner','revoke','customer','cleaner'],true))return [404,['error'=>'Not found']];
  if($method!=='POST')return [405,['error'=>'Method not allowed']];
  if($query||strtolower(trim(explode(';',$contentType,2)[0]))!=='application/json')return [400,['error'=>'Invalid request']];
  $o=json_decode($raw,false,8,JSON_THROW_ON_ERROR);if(!is_object($o))throw new InvalidArgumentException();$a=(array)$o;
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return [401,['error'=>'Authentication required']];
  $owner=in_array($action,['issue','owner','revoke'],true);$actor=null;
  if($owner){$actor=(new Auth($this->p))->actor($authorization);if(!$actor)return [401,['error'=>'Authentication required']];if($actor['role']!=='owner')return [403,['error'=>'Forbidden']];}
  $hash=hash('sha256',$m[1]);
  return Database::transaction($this->p,function()use($action,$a,$owner,$actor,$hash){
   if($action==='issue'){
    self::exact($a,['job_id','dest_lat','dest_lon']);$id=self::id($a['job_id']);$lat=self::num($a['dest_lat'],-90,90);$lon=self::num($a['dest_lon'],-180,180);
    $s=$this->q("SELECT s.starts_at,s.ends_at,a.team_id FROM core.schedules s JOIN core.jobs j ON j.id=s.job_id JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id WHERE j.id=? AND j.status='scheduled' AND t.active AND s.ends_at>now() AND s.starts_at<now()+interval '7 days' AND s.ends_at-s.starts_at<=interval '12 hours' FOR UPDATE OF j,s,a",[$id])->fetch();
    if(!$s)return [409,['error'=>'Eligible assigned schedule required']];
    $cleaner=bin2hex(random_bytes(32));$customer=bin2hex(random_bytes(32));
    $this->q('INSERT INTO core.tracking_sessions(job_id,owner_id,team_id,starts_at,ends_at,cleaner_hash,customer_hash,dest_lat,dest_lon) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$actor['id'],$s['team_id'],$s['starts_at'],$s['ends_at'],hash('sha256',$cleaner),hash('sha256',$customer),$lat,$lon]);
    return [201,['job_id'=>$id,'cleaner_token'=>$cleaner,'customer_token'=>$customer]];
   }
   if($owner){self::exact($a,['job_id']);$r=$this->q('SELECT * FROM core.tracking_sessions WHERE job_id=? AND owner_id=? FOR UPDATE',[self::id($a['job_id']),$actor['id']])->fetch();}
   else{$col=$action==='cleaner'?'cleaner_hash':'customer_hash';$r=$this->q("SELECT * FROM core.tracking_sessions WHERE $col=? FOR UPDATE",[$hash])->fetch();}
   if(!$r)return [404,['error'=>'Not found']];$id=(int)$r['job_id'];
   if($action==='revoke'){$this->clear($id,'stopped');return [200,['status'=>'stopped']];}
   $valid=$this->q("SELECT 1 FROM core.jobs j JOIN core.schedules s ON s.job_id=j.id JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id WHERE j.id=? AND j.status IN ('scheduled','active') AND a.team_id=? AND t.active AND s.starts_at=CAST(? AS timestamptz) AND s.ends_at=CAST(? AS timestamptz) AND s.ends_at>=now() FOR SHARE OF j,s,a,t",[$id,$r['team_id'],$r['starts_at'],$r['ends_at']])->fetchColumn();
   if(!$valid||$r['status']==='stopped'){if($r['status']!=='stopped')$this->clear($id,'stopped');return [410,['error'=>'Tracking ended']];}
   if($action==='customer'){self::exact($a,[]);return [200,$this->view($r,true)];}
   if($action==='owner')return [200,$this->view($r,true)];
   $event=$a['event']??null;
   if($event==='stop'){self::exact($a,['event']);$this->clear($id,'stopped');return [200,['status'=>'stopped']];}
   if(strtotime($r['starts_at'])-3600>time())return [409,['error'=>'Outside authorized window']];
   if($event==='start'){self::exact($a,['event','consent']);if($a['consent']!==true||!in_array($r['status'],['scheduled','en_route'],true))return [409,['error'=>'Explicit consent and scheduled status required']];$this->clear($id,'en_route');}
   elseif(in_array($event,['position','arrive'],true)){
    self::exact($a,['event','lat','lon','accuracy_m','observed_at']);if($r['status']!=='en_route')return [409,['error'=>'Not sharing']];
    $lat=self::num($a['lat'],-90,90);$lon=self::num($a['lon'],-180,180);$acc=self::num($a['accuracy_m'],0,100);$ts=self::id($a['observed_at']);
    if($ts<time()-60||$ts>time()+5||($r['fix_at']!==null&&($ts<strtotime($r['fix_at'])||($ts===strtotime($r['fix_at'])&&($event!=='arrive'||$lat!==(float)$r['lat']||$lon!==(float)$r['lon']||$acc!==(float)$r['accuracy'])))))return [409,['error'=>'Stale position']];
    if($event==='arrive'){if(self::meters($lat,$lon,(float)$r['dest_lat'],(float)$r['dest_lon'])+$acc>200)return [409,['error'=>'Arrival not confirmed by proximity']];$this->clear($id,'arrived');}
    else $this->q('UPDATE core.tracking_sessions SET lat=?,lon=?,accuracy=?,fix_at=to_timestamp(?),updated_at=now() WHERE job_id=?',[$lat,$lon,$acc,$ts,$id]);
   }elseif($event==='begin'||$event==='complete'){
    self::exact($a,['event']);if($r['status']!==($event==='begin'?'arrived':'in_progress'))return [409,['error'=>'Invalid transition']];$this->clear($id,$event==='begin'?'in_progress':'completed');
   }else throw new InvalidArgumentException();
   return [200,$this->view($this->q('SELECT * FROM core.tracking_sessions WHERE job_id=?',[$id])->fetch())];
  });
 }
}
