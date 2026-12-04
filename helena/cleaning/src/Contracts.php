<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/../../chemical/src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use Synmeron\Helena\Chemical\CC;
use PDO;
final class SC{
 public const SKILLS=['standard_house','deep_cleaning','move_in_out','kitchen','bathroom','bedroom_living','office','commercial_restrooms','common_areas','healthcare_environment','airbnb_turnover','post_construction','glass_mirrors','stainless_steel','hardwood_laminate','tile_grout','natural_stone','carpet_upholstery','floor_equipment','equipment_safety','cross_contamination','quality_inspection','productivity_planning','professional_training'];
 public const EQUIPMENT=['microfiber','mop','vacuum','extractor','scrubber','buffer','hepa_vacuum','cart','ppe'];
 public const HAZARDS=['none','unknown','electrical','height','silica','asbestos','lead','sharps','blood','mold','isolation','powered_machinery'];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('cleaning_invalid');return $v;}
 public static function n(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new Denied('cleaning_invalid');return $v;}
 public static function one(mixed $v,array $values):string{if(!is_string($v)||!in_array($v,$values,true))throw new Denied('cleaning_invalid');return $v;}
 public static function json(array $a):string{return CC::json($a);}
 public static function digest(array $a):string{return CC::digest($a);}
 public static function ordered(array $a,array $keys):array{Contract::exact($a,$keys);$r=[];foreach($keys as $k)$r[$k]=$a[$k];return $r;}
 public static function actor(PDO $db,Actor $a,bool $owner=false,bool $active=true):void{
  if(!in_array($a->role,$owner?['owner']:['owner','staff'],true))throw new Denied('cleaning_forbidden');
  $r=$db->query('SELECT tenant_id,enabled,kill_switch FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$r||$r['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($r['enabled']!==true||$r['kill_switch']!==false))throw new Denied('paused');
 }
 public static function request(string $raw):array{
  if(strlen($raw)>4096)throw new Denied('cleaning_invalid');
  try{$q=json_decode($raw,true,12,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('cleaning_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('cleaning_invalid');
  $q=self::ordered($q,['id','skill','version','locale','site','surface','finish','purpose','hazard','exposure','mix','residue','equipment','training','product','product_version','dilution','area_sqft','workers','rate_sqft_per_hour','extra_minutes']);
  self::id($q['id']);self::one($q['skill'],self::SKILLS);self::n($q['version'],1,10000);self::one($q['locale'],CC::LOCALES);
  self::one($q['site'],CC::SITES);self::one($q['surface'],CC::SURFACES);self::one($q['finish'],CC::FINISHES);self::one($q['purpose'],CC::PURPOSES);
  self::one($q['hazard'],self::HAZARDS);self::one($q['exposure'],['none','exposed','severe','spill','symptoms']);self::one($q['mix'],['none','water','product','unknown']);self::one($q['residue'],['none','other_product','unknown']);
  if(!is_array($q['equipment'])||!is_array($q['training']))throw new Denied('cleaning_invalid');
  $q['equipment']=self::ordered($q['equipment'],['category','available','condition','manual_reviewed','training_reviewed']);
  self::one($q['equipment']['category'],self::EQUIPMENT);self::one($q['equipment']['condition'],['sound','damaged','unknown','unguarded']);
  foreach(['available','manual_reviewed','training_reviewed'] as $k)if(!is_bool($q['equipment'][$k]))throw new Denied('cleaning_invalid');
  $q['training']=self::ordered($q['training'],['course_reviewed','practical_reviewed']);foreach($q['training'] as $v)if(!is_bool($v))throw new Denied('cleaning_invalid');
  if($q['product']!==null)self::id($q['product']);self::n($q['product_version'],1,10000);
  if($q['dilution']!==null){
   if(!is_array($q['dilution']))throw new Denied('cleaning_invalid');
   $q['dilution']=self::ordered($q['dilution'],['basis','concentrate','concentrate_unit','other','other_unit']);
   self::one($q['dilution']['basis'],['concentrate_to_water','concentrate_to_final']);
   foreach(['concentrate','other'] as $k)self::n($q['dilution'][$k],1,10000);
   foreach(['concentrate_unit','other_unit'] as $k)self::one($q['dilution'][$k],CC::UNITS);
  }
  self::n($q['area_sqft'],1,100000);self::n($q['workers'],1,20);self::n($q['rate_sqft_per_hour'],1,10000);self::n($q['extra_minutes'],1,1440);
  return $q;
 }
 public static function result(string $status,string $reason):array{return ['status'=>$status,'reason'=>$reason,'synthetic'=>true,'action_authorized'=>false];}
}
