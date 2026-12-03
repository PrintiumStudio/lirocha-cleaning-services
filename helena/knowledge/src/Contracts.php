<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class KnowledgeContract {
 public const LANG=['en-US'=>'pg_catalog.english','pt-BR'=>'pg_catalog.portuguese','es-US'=>'pg_catalog.spanish'];
 public const CATEGORIES=['residential','commercial','products','surfaces','equipment','safety'];
 public static function text(mixed $v,int $max):string{
  if(!is_string($v)||strlen($v)>$max||!preg_match('//u',$v)||trim($v)===''||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new Denied('knowledge_invalid');
  return trim($v);
 }
 public static function id(mixed $id):string{if(!Contract::uuid($id))throw new Denied('knowledge_invalid');return $id;}
 public static function lang(mixed $v):string{if(!is_string($v)||!isset(self::LANG[$v]))throw new Denied('knowledge_invalid');return $v;}
 public static function version(mixed $v):int{if(!is_int($v)||$v<1||$v>10000)throw new Denied('knowledge_invalid');return $v;}
 public static function expiry(mixed $v):string{
  if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$v))throw new Denied('knowledge_invalid');
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$v,new \DateTimeZone('UTC'));
  if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$v||$d->getTimestamp()>time()+366*86400)throw new Denied('knowledge_invalid');
  return $v;
 }
 public static function actor(PDO $db,Actor $a,bool $write=false):void{
  if(!in_array($a->role,$write?['owner']:['owner','staff'],true))throw new Denied('knowledge_forbidden');
  $row=$db->query('SELECT tenant_id,enabled,kill_switch FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$row||$row['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if(!$write&&($row['enabled']!==true||$row['kill_switch']!==false))throw new Denied('paused');
 }
 public static function search(string $raw):array{
  if(strlen($raw)>1024)throw new Denied('knowledge_invalid');
  try{$q=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('knowledge_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('knowledge_invalid');
  try{Contract::exact($q,['query','locale','limit']);}catch(Denied){throw new Denied('knowledge_invalid');}
  $q['query']=self::text($q['query'],256);$q['locale']=self::lang($q['locale']);
  if(!is_int($q['limit'])||$q['limit']<1||$q['limit']>5)throw new Denied('knowledge_invalid');
  return $q;
 }
 public static function chunks(array $a):array{
  if(!array_is_list($a)||count($a)<1||count($a)>8)throw new Denied('knowledge_invalid');
  return array_map(fn($s)=>self::text($s,1600),$a);
 }
 public static function digest(string $title,string $locale,string $expiry,array $chunks):string{
  return hash('sha256',json_encode([$title,$locale,$expiry,$chunks],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
 }
}
