<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class VC{
 public const INTENTS=['greeting','help','knowledge.lookup','research.request','chemical.safety','cleaning.sop','cleaning.equipment','cleaning.productivity','academy.training','quality.inspect','conversation.clarify','handoff.request'];
 public const LOCALES=['en-US','pt-BR','es-US'];
 public const POLICY=['schema'=>1,'mode'=>'fixture_only','max_request_bytes'=>8192,'max_text_bytes'=>512,'idle_seconds'=>1800,'hard_seconds'=>86400,'max_turns'=>20,'max_actor_sessions'=>3,'max_tenant_sessions'=>100,'max_context_bytes'=>4096,'max_references'=>5,'max_response_bytes'=>8192,'max_purge_batch'=>50,'action_authorized'=>false];
 public static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('conversation_invalid');return $v;}
 public static function n(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new Denied('conversation_invalid');return $v;}
 public static function one(mixed $v,array $allowed):string{if(!is_string($v)||!in_array($v,$allowed,true))throw new Denied('conversation_invalid');return $v;}
 public static function ordered(array $a,array $keys):array{Contract::exact($a,$keys);$out=[];foreach($keys as $k)$out[$k]=$a[$k];return $out;}
 public static function json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 public static function digest(array $v):string{return hash('sha256',self::json($v));}
 public static function child(string $id,string $domain):string{
  self::id($id);self::one($domain,['foundation','assistance','research','chemical','cleaning']);
  $h=hash('sha256','HAI06:'.$domain.':'.$id);return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
 }
 public static function config(string $name,int $max=32768):array{
  self::one($name,['intents','messages','policy','sources']);$raw=file_get_contents(__DIR__.'/../config/'.$name.'.json',false,null,0,$max+1);
  if($raw===false||strlen($raw)>$max)throw new Denied('conversation_config');
  try{$v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Denied('conversation_config');}
  if(!is_array($v)||($v['schema']??null)!==1)throw new Denied('conversation_config');return $v;
 }
 public static function policy():void{
  if(self::config('policy')!==self::POLICY)throw new Denied('conversation_config');
  $s=self::config('sources');if(($s['mode']??null)!=='reference_only'||!is_array($s['references']??null))throw new Denied('conversation_config');
  foreach($s['references'] as $r)if(!is_array($r)||array_keys($r)!==['institution','url','purpose','enabled']||$r['enabled']!==false||!is_string($r['url'])||!str_starts_with($r['url'],'https://'))throw new Denied('conversation_config');
 }
 public static function actor(PDO $db,Actor $a,bool $active=true,bool $owner=false):int{
  if(!in_array($a->role,$owner?['owner']:['owner','staff'],true))throw new Denied('conversation_forbidden');
  $s=$db->query('SELECT tenant_id,enabled,kill_switch,revision FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');return (int)$s['revision'];
 }
 public static function request(string $raw):array{
  if(strlen($raw)>8192||!preg_match('//u',$raw))throw new Denied('conversation_invalid');
  try{$a=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Denied('conversation_invalid');}
  if(!is_array($a)||array_is_list($a))throw new Denied('conversation_invalid');
  $q=self::ordered($a,['session','id','seq','locale','text','slots','assist']);self::id($q['session']);self::id($q['id']);self::n($q['seq'],1,20);
  if($q['locale']!==null)self::one($q['locale'],self::LOCALES);
  if(!is_string($q['text'])||strlen($q['text'])>512||trim($q['text'])===''||!preg_match('//u',$q['text'])||preg_match('/[\x00-\x1f\x7f]/',$q['text'])||!is_array($q['slots'])||($q['slots']!==[]&&array_is_list($q['slots']))||!is_bool($q['assist']))throw new Denied('conversation_invalid');
  return $q;
 }
}
