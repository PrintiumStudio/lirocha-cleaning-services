<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class RC{
 public const POLICY=['schema'=>1,'mode'=>'fixture_only','active_jobs'=>20,'ttl_seconds'=>300,'artifacts_per_job'=>3,'bytes_per_artifact'=>65536,'excerpts'=>8,'excerpt_bytes'=>1600,'max_age_days'=>30];
 public const TEMPLATES=['manual','safety'];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('research_invalid');return $v;}
 public static function text(mixed $v,int $max):string{
  if(!is_string($v)||strlen($v)>$max||!preg_match('//u',$v)||trim($v)===''||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new Denied('research_invalid');
  return $v;
 }
 public static function locale(mixed $v):string{if(!in_array($v,['en-US','pt-BR','es-US'],true))throw new Denied('research_invalid');return $v;}
 public static function date(mixed $v):string{
  if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$v))throw new Denied('research_invalid');
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$v,new \DateTimeZone('UTC'));
  if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$v)throw new Denied('research_invalid');return $v;
 }
 public static function request(string $raw):array{
  if(strlen($raw)>1024)throw new Denied('research_invalid');
  try{$q=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('research_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('research_invalid');
  Contract::exact($q,['id','template','locale','assist']);
  self::id($q['id']);self::locale($q['locale']);if(!in_array($q['template'],self::TEMPLATES,true)||!is_bool($q['assist']))throw new Denied('research_invalid');return $q;
 }
 public static function actor(PDO $db,Actor $a,bool $active=true):void{
  if($a->role!=='owner')throw new Denied('research_forbidden');
  $s=$db->query('SELECT tenant_id,enabled,kill_switch FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');
 }
 public static function policy(string $path=__DIR__.'/../config/policy.json'):void{
  $s=file_get_contents($path,false,null,0,4097);
  if($s===false||strlen($s)>4096)throw new Denied('research_policy');
  try{$p=json_decode($s,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('research_policy');}
  if($p!==self::POLICY)throw new Denied('research_policy');
 }
 public static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
}
