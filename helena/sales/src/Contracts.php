<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class SL{
 public const INTENTS=['sales.intake','sales.qualify','sales.scope','sales.estimate','sales.proposal','sales.review','sales.followup','sales.optout','sales.status','sales.conversion','sales.metrics','sales.handoff'];
 public const LOCALES=['en-US','pt-BR','es-US'];
 public const STATES=['draft','qualified','estimate_ready','proposal_review','reviewed','simulated_won','simulated_lost'];
 public const TERMINAL=['simulated_won','simulated_lost'];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('sales_invalid');return $v;}
 public static function n(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new Denied('sales_invalid');return $v;}
 public static function one(mixed $v,array $a):string{if(!is_string($v)||!in_array($v,$a,true))throw new Denied('sales_invalid');return $v;}
 public static function exact(array $a,array $keys):array{Contract::exact($a,$keys);$r=[];foreach($keys as $k)$r[$k]=$a[$k];return $r;}
 public static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 public static function canonical(array $a):array{
  if(!array_is_list($a))ksort($a,SORT_STRING);foreach($a as $k=>$v)if(is_array($v))$a[$k]=self::canonical($v);return $a;
 }
 public static function digest(array $a):string{return hash('sha256',self::json(self::canonical($a)));}
 public static function child(string $id,string $module):string{
  self::id($id);self::one($module,['foundation','conversation_session','conversation_turn','chemical','cleaning']);
  $h=hash('sha256','HAI07:'.$module.':'.$id);return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
 }
 public static function config(string $name):array{
  self::one($name,['intents','messages','policy','sources']);
  $raw=file_get_contents(__DIR__.'/../config/'.$name.'.json',false,null,0,32769);
  if($raw===false||strlen($raw)>32768)throw new Denied('sales_config');
  try{$v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Denied('sales_config');}
  if(!is_array($v)||($v['schema']??null)!==1)throw new Denied('sales_config');return $v;
 }
 public static function policy():array{
  $v=self::config('policy');$expected=['schema'=>1,'mode'=>'fixture_only','pricing_version'=>1,'canonical_estimator_blob_sha1'=>'b408029cef23f2d184e5f415c972a46083e34829','max_actor_active'=>20,'max_tenant_active'=>100,'opportunity_ttl_days'=>30,'quote_ttl_hours'=>24,'max_versions'=>5,'max_followups'=>3,'followup_spacing_hours'=>72,'followup_timezone'=>'America/New_York','max_request_bytes'=>8192,'max_response_bytes'=>8192];
  $x=$v;unset($x['synthetic_price_policy']);if($x!==$expected||!is_array($v['synthetic_price_policy']??null))throw new Denied('sales_config');
  // Fixture economics pinned to the existing published laboratory vector, not production rates.
  if(self::digest($v['synthetic_price_policy'])!==self::digest(['hourly_cents'=>2200,'burden_bps'=>2000,'materials_cents'=>1500,'mile_cents'=>100,'overhead_cents'=>2000,'contingency_bps'=>0,'fee_bps'=>0,'fee_fixed_cents'=>0,'margin_bps'=>3000,'minimum_cents'=>12000,'discount_bps'=>['onetime'=>0,'monthly'=>500,'biweekly'=>1000,'weekly'=>1500],'extras'=>array_fill_keys(['oven','refrigerator','interior_windows','inside_cabinets','bed_linen','baseboards'],['price_cents'=>3500,'person_minutes'=>30,'materials_cents'=>100])]))throw new Denied('sales_config');
  $s=self::config('sources');if(($s['mode']??null)!=='reference_only'||!is_array($s['references']??null))throw new Denied('sales_config');
  foreach($s['references'] as $r)if(array_keys($r)!==['institution','url','purpose','enabled']||$r['enabled']!==false||!str_starts_with($r['url'],'https://'))throw new Denied('sales_config');
  return $v;
 }
 public static function actor(PDO $db,Actor $a,bool $active=true):int{
  if(!in_array($a->role,['owner','staff'],true))throw new Denied('sales_forbidden');
  $s=$db->query('SELECT tenant_id,enabled,kill_switch,revision FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');return (int)$s['revision'];
 }
 public static function date(mixed $v):string{
  if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$v))throw new Denied('sales_invalid');
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$v,new \DateTimeZone('UTC'));
  if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$v)throw new Denied('sales_invalid');return $v;
 }
 public static function request(string $raw):array{
  if(strlen($raw)>8192||!preg_match('//u',$raw))throw new Denied('sales_invalid');
  try{$q=json_decode($raw,true,18,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Denied('sales_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('sales_invalid');
  $q=self::exact($q,['id','opportunity','locale','text','slots']);self::id($q['id']);
  if($q['opportunity']!==null)self::id($q['opportunity']);
  if($q['locale']!==null)self::one($q['locale'],self::LOCALES);
  if(!is_string($q['text'])||strlen($q['text'])>512||trim($q['text'])===''||preg_match('/[\x00-\x1f\x7f]/',$q['text'])||!is_array($q['slots'])||($q['slots']!==[]&&array_is_list($q['slots'])))throw new Denied('sales_invalid');
  return $q;
 }
}
