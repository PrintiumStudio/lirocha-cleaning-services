<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class CC{
 public const POLICY=['schema'=>1,'mode'=>'fixture_only','max_request_bytes'=>2048,'max_sds_sections'=>16,'max_section_bytes'=>1600,'max_quantity'=>10000,'action_authorized'=>false];
 public const LOCALES=['en-US','pt-BR','es-US'];
 public const SURFACES=['glass','ceramic','porcelain','steel','marble','granite','quartz','wood','laminate','vinyl','carpet','upholstery','concrete','epoxy'];
 public const FINISHES=['sealed','unsealed','polished','unknown'];
 public const SITES=['residential','commercial','hospital','airbnb','post_construction'];
 public const PURPOSES=['cleaning','disinfection','sanitization'];
 public const UNITS=['ml','l','fl_oz_us','quart_us','gallon_us'];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('chemical_invalid');return $v;}
 public static function int(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new Denied('chemical_invalid');return $v;}
 public static function one(mixed $v,array $allowed):string{if(!is_string($v)||!in_array($v,$allowed,true))throw new Denied('chemical_invalid');return $v;}
 public static function hash(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v))throw new Denied('chemical_invalid');return $v;}
 public static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 public static function digest(array $a):string{return hash('sha256',self::json($a));}
 public static function actor(PDO $db,Actor $a,bool $owner=false,bool $active=true):void{
  if(!in_array($a->role,$owner?['owner']:['owner','staff'],true))throw new Denied('chemical_forbidden');
  $r=$db->query('SELECT tenant_id,enabled,kill_switch FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$r||$r['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($r['enabled']!==true||$r['kill_switch']!==false))throw new Denied('paused');
 }
 public static function policy():void{
  $r=file_get_contents(__DIR__.'/../config/policy.json',false,null,0,4097);
  if($r===false||strlen($r)>4096||json_decode($r,true,8,JSON_THROW_ON_ERROR)!==self::POLICY)throw new Denied('chemical_policy');
 }
 public static function request(string $raw):array{
  if(strlen($raw)>2048)throw new Denied('chemical_invalid');
  try{$q=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('chemical_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('chemical_invalid');
  Contract::exact($q,['id','product','version','locale','surface','finish','site','purpose','exposure','mix','residue','dilution','assist']);
  self::id($q['id']);if($q['product']!==null)self::id($q['product']);self::int($q['version'],1,10000);
  self::one($q['locale'],self::LOCALES);self::one($q['surface'],self::SURFACES);self::one($q['finish'],self::FINISHES);self::one($q['site'],self::SITES);self::one($q['purpose'],self::PURPOSES);
  self::one($q['exposure'],['none','exposed','severe','spill','symptoms']);self::one($q['mix'],['none','water','product','unknown']);self::one($q['residue'],['none','other_product','unknown']);
  if(!is_bool($q['assist']))throw new Denied('chemical_invalid');
  if($q['dilution']!==null){
   if(!is_array($q['dilution']))throw new Denied('chemical_invalid');
   $d=$q['dilution'];Contract::exact($d,['basis','concentrate','concentrate_unit','other','other_unit']);
   self::one($d['basis'],['concentrate_to_water','concentrate_to_final']);self::int($d['concentrate'],1,10000);self::int($d['other'],1,10000);
   self::one($d['concentrate_unit'],self::UNITS);self::one($d['other_unit'],self::UNITS);
   $q['dilution']=['basis'=>$d['basis'],'concentrate'=>$d['concentrate'],'concentrate_unit'=>$d['concentrate_unit'],'other'=>$d['other'],'other_unit'=>$d['other_unit']];
  }
  $keys=['id','product','version','locale','surface','finish','site','purpose','exposure','mix','residue','dilution','assist'];
  return array_replace(array_fill_keys($keys,null),$q);
 }
 public static function result(string $status,string $reason):array{return ['status'=>$status,'reason'=>$reason,'synthetic'=>true,'action_authorized'=>false];}
}
