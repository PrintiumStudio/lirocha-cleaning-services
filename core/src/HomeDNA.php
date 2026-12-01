<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
final class HomeDNA {
 private Auth $auth;
 private const TYPES=['bedroom','bath','kitchen','living','dining','office','laundry','hall'];
 private const FLOORS=['hardwood','tile','carpet','laminate','vinyl','stone','other'];
 private const SURFACES=['wood','glass','steel','stone','laminate','ceramic','fabric','other'];
 private const PETS=['dog','cat','bird','other'];
 private const RESTRICTIONS=['no_bleach','no_ammonia','no_fragrance','no_abrasives','no_acidic_cleaners'];
 private const PREFS=['shoes_off','quiet_cleaning','eco_products','avoid_moving_furniture','close_doors','prioritize_kitchen','prioritize_bathrooms'];
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($args);return $q;}
 private static function exact(array $a,array $keys):void{
  $actual=array_keys($a);sort($actual);sort($keys);if($actual!==$keys)throw new InvalidArgumentException();
 }
 private static function object(mixed $v,array $keys):array{
  if(!is_object($v))throw new InvalidArgumentException();$a=(array)$v;self::exact($a,$keys);return $a;
 }
 private static function integer(mixed $v,int $min,int $max):int{
  if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;
 }
 private static function id(mixed $v):int{return self::integer($v,1,9007199254740991);}
 private static function choice(mixed $v,array $options):string{
  if(!is_string($v)||!in_array($v,$options,true))throw new InvalidArgumentException();return $v;
 }
 private static function choices(mixed $v,array $options):array{
  if(!is_array($v)||!array_is_list($v)||count($v)>count($options))throw new InvalidArgumentException();
  $out=[];foreach($v as $s){$s=self::choice($s,$options);if(in_array($s,$out,true))throw new InvalidArgumentException();$out[]=$s;}
  sort($out);return $out;
 }
 private static function label(mixed $v):string{
  // Nickname only, never an address or access instruction.
  if(!is_string($v)||strlen($v)>60||!preg_match('/^[A-Za-z][A-Za-z0-9 -]{0,59}$/D',$v)||trim($v)!==$v||preg_match('/[0-9]{3}/D',$v))throw new InvalidArgumentException();
  return $v;
 }
 public static function profile(mixed $v):array{
  $a=self::object($v,['label','sqft','rooms','pets','restrictions','preferences']);
  $area=self::integer($a['sqft'],100,100000);
  if(!is_array($a['rooms'])||!array_is_list($a['rooms'])||count($a['rooms'])<1||count($a['rooms'])>40)throw new InvalidArgumentException();
  $rooms=[];$keys=[];$sum=0;
  foreach($a['rooms'] as $v){
   $r=self::object($v,['key','type','size','sqft','floor','surfaces','delicate','heavy']);
   $key=self::integer($r['key'],1,2147483647);if(isset($keys[$key]))throw new InvalidArgumentException();$keys[$key]=true;
   $sqft=self::integer($r['sqft'],1,100000);$sum+=$sqft;
   if(!is_bool($r['delicate'])||!is_bool($r['heavy']))throw new InvalidArgumentException();
   $rooms[]=['key'=>$key,'type'=>self::choice($r['type'],self::TYPES),'size'=>self::choice($r['size'],['S','M','L']),
    'sqft'=>$sqft,'floor'=>self::choice($r['floor'],self::FLOORS),'surfaces'=>self::choices($r['surfaces'],self::SURFACES),'delicate'=>$r['delicate'],'heavy'=>$r['heavy']];
  }
  if($sum>$area)throw new InvalidArgumentException();
  return ['label'=>self::label($a['label']),'sqft'=>$area,'rooms'=>$rooms,'pets'=>self::choices($a['pets'],self::PETS),
   'restrictions'=>self::choices($a['restrictions'],self::RESTRICTIONS),'preferences'=>self::choices($a['preferences'],self::PREFS)];
 }
 private function audit(array $a,string $action,?int $id,string $outcome='success'):void{$this->auth->audit((int)$a['id'],$action,'home_dna',$id,$outcome);}
 private function lock(int $id):void{$this->q("SELECT pg_advisory_xact_lock(hashtextextended(?,0))",['home-dna:'.$id]);}
 private function access(int $id,int $staff):array{
  $r=$this->q('SELECT revision,allowed FROM core.home_access_events WHERE property_id=? AND staff_id=? ORDER BY revision DESC LIMIT 1',[$id,$staff])->fetch();
  return $r?['revision'=>(int)$r['revision'],'allowed'=>$r['allowed']===true]:['revision'=>0,'allowed'=>false];
 }
 private function property(int $id,array $actor):?array{
  $r=$this->q('SELECT id,client_id,owner_id FROM core.home_properties WHERE id=?',[$id])->fetch();
  if(!$r)return null;
  if($actor['role']==='owner'&&(int)$r['owner_id']===(int)$actor['id'])return $r;
  if($actor['role']==='staff'&&$this->access($id,(int)$actor['id'])['allowed'])return $r;
  return null;
 }
 private function latest(int $id):array{
  $r=$this->q('SELECT revision,profile,created_at FROM core.home_revisions WHERE property_id=? ORDER BY revision DESC LIMIT 1',[$id])->fetch();
  if(!$r)throw new \RuntimeException('Missing revision');
  return ['revision'=>(int)$r['revision'],'profile'=>json_decode($r['profile'],true,16,JSON_THROW_ON_ERROR),'created_at'=>$r['created_at']];
 }
 private function append(int $id,int $rev,array $profile,array $actor):void{
  $this->q('INSERT INTO core.home_revisions(property_id,revision,author_id,profile) VALUES (?,?,?,CAST(? AS jsonb))',[$id,$rev,(int)$actor['id'],json_encode($profile,JSON_THROW_ON_ERROR)]);
 }
 private function listing(array $a,array $actor):array{
  self::exact($a,['client_id','after_id','limit']);
  $cid=self::id($a['client_id']);$after=self::integer($a['after_id'],0,9007199254740991);$limit=self::integer($a['limit'],1,25);
  $sql="SELECT p.id,p.client_id,r.revision,r.profile->>'label' AS label,r.created_at FROM core.home_properties p CROSS JOIN LATERAL
   (SELECT revision,profile,created_at FROM core.home_revisions WHERE property_id=p.id ORDER BY revision DESC LIMIT 1) r
   WHERE p.client_id=? AND p.id>? AND ";
  if($actor['role']==='owner')$sql.='p.owner_id=?';
  else $sql.="COALESCE((SELECT allowed FROM core.home_access_events WHERE property_id=p.id AND staff_id=? ORDER BY revision DESC LIMIT 1),false)";
  $rows=$this->q($sql.' ORDER BY p.id LIMIT '.($limit+1),[$cid,$after,(int)$actor['id']])->fetchAll();
  $more=count($rows)>$limit;if($more)array_pop($rows);
  foreach($rows as &$row){foreach(['id','client_id','revision'] as $k)$row[$k]=(int)$row[$k];}unset($row);
  return [200,['items'=>$rows,'next_after_id'=>$more?$rows[count($rows)-1]['id']:null]];
 }
 private function create(array $a,array $actor):array{
  self::exact($a,['client_id','request_key','profile']);$cid=self::id($a['client_id']);$key=$a['request_key'];
  if(!is_string($key)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$key))throw new InvalidArgumentException();
  $profile=self::profile($a['profile']);
  return Database::transaction($this->p,function()use($cid,$key,$profile,$actor){
   if(!$this->q('SELECT id FROM core.clients WHERE id=?',[$cid])->fetchColumn())return [404,['error'=>'Not found']];
   $id=(int)$this->q('INSERT INTO core.home_properties(client_id,owner_id,request_key) VALUES (?,?,CAST(? AS uuid)) RETURNING id',[$cid,(int)$actor['id'],$key])->fetchColumn();
   $this->append($id,1,$profile,$actor);$this->audit($actor,'home_create',$id);
   return [201,['id'=>$id,'client_id'=>$cid,'revision'=>1,'profile'=>$profile]];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  try{
   if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
   if(!preg_match('~^/v1/admin/home-dna/(list|create|get|revise|history|access|access-state)$~D',$path,$m))return [404,['error'=>'Not found']];
   if($method!=='POST')return [405,['error'=>'Method not allowed']];
   if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   if($query)throw new InvalidArgumentException();
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','home_dna',null,'denied');return [401,['error'=>'Authentication required']];}
   $action=$m[1];
   if(!in_array($actor['role'],['owner','staff'],true)||(in_array($action,['create','access','access-state'],true)&&$actor['role']!=='owner')){
    $this->audit($actor,'home_authorize',null,'denied');return [403,['error'=>'Forbidden']];
   }
   $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
   if($action==='list')return $this->listing($a,$actor);
   if($action==='create')return $this->create($a,$actor);
   $keys=match($action){'get'=>['id'],'revise'=>['id','expected_revision','profile'],'history'=>['id','before_revision','limit'],'access'=>['id','staff_id','expected_revision','allowed'],'access-state'=>['id','staff_id']};
   self::exact($a,$keys);$id=self::id($a['id']);
   return Database::transaction($this->p,function()use($a,$id,$actor,$action){
    $this->lock($id);$p=$this->property($id,$actor);
    if(!$p){$this->audit($actor,'home_authorize',null,'denied');return [404,['error'=>'Not found']];}
    if($action==='get')return [200,['id'=>$id,'client_id'=>(int)$p['client_id']]+$this->latest($id)];
    if($action==='history'){
     $before=self::integer($a['before_revision'],1,1000001);$limit=self::integer($a['limit'],1,10);
     $rows=$this->q('SELECT revision,profile,created_at FROM core.home_revisions WHERE property_id=? AND revision<? ORDER BY revision DESC LIMIT '.($limit+1),[$id,$before])->fetchAll();
     $more=count($rows)>$limit;if($more)array_pop($rows);
     foreach($rows as &$r){$r['revision']=(int)$r['revision'];$r['profile']=json_decode($r['profile'],true,16,JSON_THROW_ON_ERROR);}unset($r);
     return [200,['items'=>$rows,'next_before_revision'=>$more?$rows[count($rows)-1]['revision']:null]];
    }
    if($action==='access'||$action==='access-state'){
     $staff=self::id($a['staff_id']);
     $u=$this->q("SELECT u.id,u.active FROM core.users u JOIN core.roles r ON r.id=u.role_id WHERE u.id=? AND r.name='staff'",[$staff])->fetch();
     if(!$u)return [404,['error'=>'Not found']];
     $old=$this->access($id,$staff);
     if($action==='access-state')return [200,['id'=>$id,'staff_id'=>$staff]+$old];
     $expected=self::integer($a['expected_revision'],0,1000000);
     if(!is_bool($a['allowed']))throw new InvalidArgumentException();
     if($a['allowed']&&$u['active']!==true)return [404,['error'=>'Not found']];
     if($old['revision']!==$expected||$old['allowed']===$a['allowed']||$expected===1000000)return [409,['error'=>'Revision or state conflict']];
     $rev=$expected+1;
     $this->q('INSERT INTO core.home_access_events(property_id,staff_id,revision,allowed,author_id) VALUES (?,?,?,CAST(? AS boolean),?)',[$id,$staff,$rev,$a['allowed']?'true':'false',(int)$actor['id']]);
     $this->audit($actor,$a['allowed']?'home_grant':'home_revoke',$id);
     return [200,['id'=>$id,'staff_id'=>$staff,'revision'=>$rev,'allowed'=>$a['allowed']]];
    }
    $expected=self::integer($a['expected_revision'],1,1000000);$profile=self::profile($a['profile']);$current=$this->latest($id);
    if($expected!==$current['revision']||$expected===1000000)return [409,['error'=>'Revision conflict; reload']];
    $rev=$expected+1;$this->append($id,$rev,$profile,$actor);$this->audit($actor,'home_revise',$id);
    return [200,['id'=>$id,'client_id'=>(int)$p['client_id'],'revision'=>$rev,'profile'=>$profile]];
   });
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(\Throwable){return [500,['error'=>'Internal error']];}
 }
}
