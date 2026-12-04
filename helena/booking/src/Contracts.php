<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/../../sales/src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use Synmeron\Helena\Sales\SL;
use PDO;
final class BK{
 public const INTENTS=['booking.request','booking.coverage','booking.availability','booking.preview','booking.review','booking.reschedule','booking.cancel','booking.recurring','booking.dispatch','booking.turnover','booking.status','booking.handoff'];
 public const LOCALES=['en-US','pt-BR','es-US'];
 public const CITIES=['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem'];
 public const POLICY=['schema'=>1,'mode'=>'fixture_only','max_resources'=>20,'max_active_owner'=>20,'max_active_tenant'=>100,'max_versions'=>5,'max_visits'=>12,'max_candidates'=>8,'max_edges'=>180,'max_calendar_days'=>31,'max_events'=>20,'max_request_bytes'=>8192,'max_response_bytes'=>8192,'calendar_seconds'=>900,'evidence_seconds'=>86400,'first_visit_days'=>30,'max_series_months'=>12,'zone'=>'America/New_York','booking_authorized'=>false];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('booking_invalid');return $v;}
 public static function n(mixed $v,int $a,int $b):int{if(!is_int($v)||$v<$a||$v>$b)throw new Denied('booking_invalid');return $v;}
 public static function one(mixed $v,array $a):string{if(!is_string($v)||!in_array($v,$a,true))throw new Denied('booking_invalid');return $v;}
 public static function exact(array $v,array $keys):array{Contract::exact($v,$keys);$r=[];foreach($keys as $k)$r[$k]=$v[$k];return $r;}
 public static function obj(mixed $v):array{if(!is_array($v)||($v!==[]&&array_is_list($v)))throw new Denied('booking_invalid');return $v;}
 public static function list(mixed $v,int $min,int $max):array{if(!is_array($v)||!array_is_list($v)||count($v)<$min||count($v)>$max)throw new Denied('booking_invalid');return $v;}
 public static function bool(mixed $v):bool{if(!is_bool($v))throw new Denied('booking_invalid');return $v;}
 public static function json(array $v):string{return SL::json($v);}
 public static function digest(array $v):string{return SL::digest($v);}
 public static function decode(string $v):array{$a=json_decode($v,true,24,JSON_THROW_ON_ERROR);return self::obj($a);}
 public static function stamp(string $v):string{return gmdate('Y-m-d\TH:i:s\Z',strtotime($v));}
 public static function instant(mixed $v):string{try{return SL::date($v);}catch(\Throwable){throw new Denied('booking_invalid');}}
 public static function child(string $id,string $domain):string{
  self::id($id);self::one($domain,['foundation','conversation','chemical','cleaning']);$h=hash('sha256','HAI08:'.$domain.':'.$id);return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
 }
 public static function config(string $n):array{
  self::one($n,['intents','messages','policy','sources']);$s=file_get_contents(__DIR__.'/../config/'.$n.'.json',false,null,0,32769);
  if($s===false||strlen($s)>32768)throw new Denied('booking_config');$a=self::decode($s);if(($a['schema']??null)!==1)throw new Denied('booking_config');return $a;
 }
 public static function policy():void{
  if(self::config('policy')!==self::POLICY)throw new Denied('booking_config');$s=self::config('sources');if($s['mode']!=='reference_only')throw new Denied('booking_config');
  foreach($s['references'] as $r)if(array_keys($r)!==['institution','url','purpose','enabled']||$r['enabled']!==false||!str_starts_with($r['url'],'https://'))throw new Denied('booking_config');
 }
 public static function actor(PDO $db,Actor $a,bool $active=true):int{
  if(!in_array($a->role,['owner','staff'],true))throw new Denied('booking_forbidden');
  $s=$db->query('SELECT tenant_id,enabled,kill_switch,revision FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');return (int)$s['revision'];
 }
 public static function owner(Actor $a):void{if($a->role!=='owner')throw new Denied('booking_forbidden');}
 public static function request(string $raw):array{
  if(strlen($raw)>8192||!preg_match('//u',$raw))throw new Denied('booking_invalid');
  try{$q=self::decode($raw);}catch(\Throwable){throw new Denied('booking_invalid');}
  $q=self::exact($q,['id','request','locale','text','slots']);self::id($q['id']);if($q['request']!==null)self::id($q['request']);if($q['locale']!==null)self::one($q['locale'],self::LOCALES);
  if(!is_string($q['text'])||strlen($q['text'])>512||trim($q['text'])===''||preg_match('/[\x00-\x1f\x7f]/',$q['text']))throw new Denied('booking_invalid');self::obj($q['slots']);return $q;
 }
}
