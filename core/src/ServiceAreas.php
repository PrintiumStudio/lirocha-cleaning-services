<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class ServiceAreas {
 public function __construct(private PDO $p){}
 private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($args);return $q;}
 private static function obj(string $raw):array{$v=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($v))throw new InvalidArgumentException();return (array)$v;}
 private static function state(mixed $v):string{if(!is_string($v)||!preg_match('/^[A-Z]{2}$/D',$v))throw new InvalidArgumentException();return $v;}
 private static function number(mixed $v,float $min,float $max):float{if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<$min||$v>$max)throw new InvalidArgumentException();return (float)$v;}
 private static function str(mixed $v,int $max):string{if(!is_string($v)||strlen($v)>$max||trim($v)===''||preg_match('/[\x00-\x1f\x7f]/',$v))throw new InvalidArgumentException();return trim($v);}
 private function states(mixed $v):array{if(!is_array($v)||!array_is_list($v)||!$v||count($v)>51)throw new InvalidArgumentException();$r=[];foreach($v as $s){$s=self::state($s);if(isset($r[$s])||!$this->q('SELECT 1 FROM core.us_states WHERE code=?',[$s])->fetchColumn())throw new InvalidArgumentException();$r[$s]=true;}return array_keys($r);}
 private function keys(mixed $v,array $states):array{if(!is_array($v)||!array_is_list($v)||count($v)>100)throw new InvalidArgumentException();$r=[];foreach($v as $k){$k=self::str($k,80);$s=$this->q('SELECT state FROM core.us_localities WHERE key=?',[$k])->fetchColumn();if(!$s||!in_array($s,$states,true)||isset($r[$k]))throw new InvalidArgumentException();$r[$k]=true;}return array_keys($r);}
 public function policy(?int $team=null):?array{
  $r=$this->q('SELECT * FROM core.service_area WHERE singleton')->fetch();if(!$r)return null;
  foreach(['states','included','excluded'] as $k)$r[$k]=json_decode($r[$k],true,16,JSON_THROW_ON_ERROR);
  foreach(['max_miles','max_minutes','revision','owner_id'] as $k)$r[$k]=(int)$r[$k];
  foreach(['base_lat','base_lon'] as $k)$r[$k]=(float)$r[$k];
  if($team!==null){$t=$this->q('SELECT * FROM core.service_area_team WHERE team_id=? AND owner_id=?',[$team,$r['owner_id']])->fetch();if($t){$r['states']=array_values(array_intersect($r['states'],json_decode($t['states'],true,16,JSON_THROW_ON_ERROR)));$r['max_miles']=min($r['max_miles'],(int)$t['max_miles']);$r['max_minutes']=min($r['max_minutes'],(int)$t['max_minutes']);}}
  return $r;
 }
 public static function assess(array $p,string $state,?string $key,?float $air,?float $roadOut,?float $roadIn,?int $outMin,?int $inMin):string{
  if(!in_array($state,$p['states'],true))return 'outside_state';
  if($key!==null&&in_array($key,$p['excluded'],true))return 'excluded_locality';
  if(($p['included']||$p['excluded'])&&$key===null)return 'manual_review_locality';
  if($p['included']&&!in_array($key,$p['included'],true))return 'outside_locality';
  if($p['mode']==='air'){if($air===null)return 'manual_review_coordinates';if($air>$p['max_miles'])return 'outside_miles';}
  else{if($roadOut===null||$roadIn===null)return 'manual_review_road_distance';if(max($roadOut,$roadIn)>$p['max_miles'])return 'outside_miles';}
  if($outMin===null||$inMin===null)return 'manual_review_travel_time';
  if(max($outMin,$inMin)>$p['max_minutes'])return 'outside_time';
  return 'within_supplied_inputs_only';
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  $action=substr($path,strlen('/v1/admin/service-areas/'));
  if(!in_array($action,['states','search','manual','get','save','team','evaluate'],true))return [404,['error'=>'Not found']];
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query||strtolower(trim(explode(';',$type,2)[0]))!=='application/json')return [400,['error'=>'Invalid request']];
  $actor=(new Auth($this->p))->actor($authorization);if(!$actor)return [401,['error'=>'Authentication required']];
  if(!in_array($actor['role'],['owner','staff'],true))return [403,['error'=>'Forbidden']];
  if(in_array($action,['save','manual','team'],true)&&$actor['role']!=='owner')return [403,['error'=>'Forbidden']];
  $a=self::obj($raw);$owner=(int)$actor['id'];
  if($action==='states'){RoutePlanner::exact($a,[]);return [200,['items'=>$this->q('SELECT code,name FROM core.us_states ORDER BY name')->fetchAll(),'imports'=>$this->q('SELECT vintage,row_count,imported_at FROM core.us_catalog_imports ORDER BY vintage DESC')->fetchAll()]];}
  if($action==='search'){RoutePlanner::exact($a,['state','prefix']);$state=self::state($a['state']);$prefix=self::str($a['prefix'],80);return [200,['items'=>$this->q("SELECT key,state,name,kind,geoid,vintage FROM core.us_localities WHERE state=? AND left(lower(name),char_length(CAST(? AS text)))=lower(?) ORDER BY name,key LIMIT 50",[$state,$prefix,$prefix])->fetchAll()]];}
  if($action==='get'){RoutePlanner::exact($a,[]);$p=$this->policy();if($p&&$actor['role']==='owner'&&$p['owner_id']!==$owner)return [403,['error'=>'Forbidden']];return [200,['policy'=>$p]];}
  return Database::transaction($this->p,function()use($action,$a,$actor,$owner){
   $this->q('SELECT pg_advisory_xact_lock(881209)');$p=$this->policy();
   if($p&&$actor['role']==='owner'&&$p['owner_id']!==$owner)return [403,['error'=>'Forbidden']];
   if($action==='manual'){RoutePlanner::exact($a,['state','name']);$s=self::state($a['state']);$n=self::str($a['name'],120);if(!$this->q('SELECT 1 FROM core.us_states WHERE code=?',[$s])->fetchColumn())throw new InvalidArgumentException();$k='manual:'.hash('sha256',$s.':'.strtolower($n));$this->q("INSERT INTO core.us_localities(key,state,name,kind,vintage) VALUES (?,?,?,'manual','operator') ON CONFLICT DO NOTHING",[$k,$s,$n]);return [201,['key'=>$k,'state'=>$s,'name'=>$n,'verified'=>false]];}
   if($action==='save'){
    RoutePlanner::exact($a,['base_state','base_key','base_lat','base_lon','states','included','excluded','mode','max_miles','max_minutes','expected_revision']);
    $s=self::state($a['base_state']);$k=self::str($a['base_key'],80);$states=$this->states($a['states']);if(!in_array($s,$states,true)||$this->q('SELECT state FROM core.us_localities WHERE key=?',[$k])->fetchColumn()!==$s)throw new InvalidArgumentException();
    $inc=$this->keys($a['included'],$states);$exc=$this->keys($a['excluded'],$states);if(array_intersect($inc,$exc)||!in_array($a['mode'],['air','road'],true))throw new InvalidArgumentException();
    $rev=RoutePlanner::integer($a['expected_revision'],0,2147483646);if($rev!==($p['revision']??0))return [409,['error'=>'Policy changed; reload']];
    $args=[$owner,$s,$k,self::number($a['base_lat'],-90,90),self::number($a['base_lon'],-180,180),json_encode($states),json_encode($inc),json_encode($exc),$a['mode'],RoutePlanner::integer($a['max_miles'],1,500),RoutePlanner::integer($a['max_minutes'],1,240)];
    $this->q("INSERT INTO core.service_area(owner_id,base_state,base_key,base_lat,base_lon,states,included,excluded,mode,max_miles,max_minutes) VALUES (?,?,?,?,?,CAST(? AS jsonb),CAST(? AS jsonb),CAST(? AS jsonb),?,?,?) ON CONFLICT(singleton) DO UPDATE SET base_state=EXCLUDED.base_state,base_key=EXCLUDED.base_key,base_lat=EXCLUDED.base_lat,base_lon=EXCLUDED.base_lon,states=EXCLUDED.states,included=EXCLUDED.included,excluded=EXCLUDED.excluded,mode=EXCLUDED.mode,max_miles=EXCLUDED.max_miles,max_minutes=EXCLUDED.max_minutes,revision=core.service_area.revision+1,updated_at=now()",$args);
    (new Auth($this->p))->audit($owner,'service_area_save','service_area',null,'success');return [200,['policy'=>$this->policy()]];
   }
   if(!$p)return [409,['error'=>'Company policy required']];
   if($action==='team'){
    RoutePlanner::exact($a,['team_id','states','max_miles','max_minutes']);$id=RoutePlanner::id($a['team_id']);$states=$this->states($a['states']);$mi=RoutePlanner::integer($a['max_miles'],1,$p['max_miles']);$min=RoutePlanner::integer($a['max_minutes'],1,$p['max_minutes']);
    if(array_diff($states,$p['states'])||!$this->q('SELECT 1 FROM core.team_members WHERE id=? AND active',[$id])->fetchColumn())throw new InvalidArgumentException();
    $this->q("INSERT INTO core.service_area_team(team_id,owner_id,states,max_miles,max_minutes) VALUES (?,?,CAST(? AS jsonb),?,?) ON CONFLICT(team_id) DO UPDATE SET states=EXCLUDED.states,max_miles=EXCLUDED.max_miles,max_minutes=EXCLUDED.max_minutes,updated_at=now()",[$id,$owner,json_encode($states),$mi,$min]);(new Auth($this->p))->audit($owner,'service_area_team','team',$id,'success');return [200,['policy'=>$this->policy($id)]];
   }
   RoutePlanner::exact($a,['state','locality_key','team_id','destination_lat','destination_lon','road_out_miles','road_in_miles','out_minutes','in_minutes']);$s=self::state($a['state']);$key=$a['locality_key']===null?null:self::str($a['locality_key'],80);if($key!==null&&$this->q('SELECT state FROM core.us_localities WHERE key=?',[$key])->fetchColumn()!==$s)throw new InvalidArgumentException();
   $team=$a['team_id']===null?null:RoutePlanner::id($a['team_id']);if($team!==null&&!$this->q('SELECT 1 FROM core.team_members WHERE id=? AND active',[$team])->fetchColumn())throw new InvalidArgumentException();$p=$this->policy($team);
   $lat=$a['destination_lat'];$lon=$a['destination_lon'];if(($lat===null)!==($lon===null))throw new InvalidArgumentException();
   $air=$lat===null?null:LiveTracking::meters($p['base_lat'],$p['base_lon'],self::number($lat,-90,90),self::number($lon,-180,180))/1609.344;
   $m=fn($v)=>$v===null?null:self::number($v,0,10000);$t=fn($v)=>$v===null?null:RoutePlanner::integer($v,0,1440);
   return [200,['decision'=>self::assess($p,$s,$key,$air,$m($a['road_out_miles']),$m($a['road_in_miles']),$t($a['out_minutes']),$t($a['in_minutes'])),'air_miles'=>$air,'verified'=>false,'booking_authorized'=>false]];
  });
 }
}
