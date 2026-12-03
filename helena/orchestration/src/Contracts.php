<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class OC {
 public const PROVIDERS=['fixture-a','fixture-b','fixture-local'];
 public const PURPOSES=['cleaning.help','cleaning.safety','skill.preview'];
 public static function id(mixed $x):string{if(!Contract::uuid($x))throw new Denied('orchestration_invalid');return $x;}
 public static function integer(mixed $x,int $min,int $max):int{if(!is_int($x)||$x<$min||$x>$max)throw new Denied('orchestration_invalid');return $x;}
 public static function actor(PDO $db,Actor $a,bool $owner=false,bool $active=true):void{
  if(!in_array($a->role,$owner?['owner']:['owner','staff'],true))throw new Denied('orchestration_forbidden');
  $s=$db->query('SELECT tenant_id,enabled,kill_switch,revision FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');
  if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');
 }
 public static function request(string $raw):array{
  if(strlen($raw)>1024)throw new Denied('orchestration_invalid');
  try{$q=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('orchestration_invalid');}
  if(!is_array($q)||array_is_list($q))throw new Denied('orchestration_invalid');
  Contract::exact($q,['id','purpose','locale','input_tokens','max_output_tokens','retain_summary']);
  self::id($q['id']);self::integer($q['input_tokens'],1,100);self::integer($q['max_output_tokens'],1,100);
  if(!in_array($q['purpose'],self::PURPOSES,true)||!in_array($q['locale'],['en-US','pt-BR','es-US'],true)||!is_bool($q['retain_summary']))throw new Denied('orchestration_invalid');
  return $q;
 }
 public static function json(array $a):string{return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
 public static function call(PDO $db,string $op,array $args):array{
  if(!in_array($op,['enqueue','reserve','finish','status','reconcile'],true))throw new Denied('orchestration_invalid');
  try{$q=$db->prepare('SELECT orchestration.dispatch(?,CAST(? AS jsonb))');$q->execute([$op,self::json($args)]);$r=json_decode($q->fetchColumn(),true,16,JSON_THROW_ON_ERROR);if(!is_array($r))throw new \RuntimeException();return $r;}
  catch(\Throwable){throw new Denied('orchestration_unavailable');}
 }
}
