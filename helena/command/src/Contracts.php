<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/../../src/Contracts.php';
use Synmeron\Helena\{Actor,Contract,Denied};
use PDO;
final class CM{
 const DOMAINS=['sales','booking','finance','quality','inventory','academy','enterprise'], LOCALES=['en-US','pt-BR','es-US'], INTENTS=['command.overview','command.sales','command.operations','command.finance','command.quality','command.inventory','command.academy','command.enterprise','command.alerts','command.scenario','command.review','command.handoff'];
 static function exact(array $v,array $keys):array{Contract::exact($v,$keys);$r=[];foreach($keys as $k)$r[$k]=$v[$k];return $r;}
 static function id(mixed $v):string{if(!Contract::uuid($v))throw new Denied('command_invalid');return $v;}
 static function one(mixed $v,array $a):string{if(!is_string($v)||!in_array($v,$a,true))throw new Denied('command_invalid');return $v;}
 static function n(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new Denied('command_invalid');return $v;}
 static function sha(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v))throw new Denied('command_invalid');return $v;}
 static function date(mixed $v):string{if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$v))throw new Denied('command_invalid');$d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$v,new \DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$v)throw new Denied('command_invalid');return $v;}
 static function json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 static function canonical(array $v):array{if(!array_is_list($v))ksort($v);foreach($v as &$x)if(is_array($x))$x=self::canonical($x);return $v;}
 static function hash(array $v):string{return hash('sha256',self::json(self::canonical($v)));}
 static function child(string $id,string $d):string{self::id($id);self::one($d,['foundation','conversation','safety']);$h=hash('sha256','HAI09:'.$d.':'.$id);return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
 static function config(string $n):array{self::one($n,['intents','messages','policy','sources']);$s=file_get_contents(__DIR__.'/../config/'.$n.'.json',false,null,0,32769);if($s===false||strlen($s)>32768)throw new Denied('command_config');$v=json_decode($s,true,16,JSON_THROW_ON_ERROR);if(($v['schema']??null)!==1)throw new Denied('command_config');return $v;}
 static function policy():void{if(self::config('policy')!==['schema'=>1,'mode'=>'fixture_only','snapshot_owner_day'=>20,'snapshot_tenant_day'=>100,'versions'=>5,'metrics'=>64,'alerts'=>20,'recommendations'=>10,'scenarios'=>5,'events'=>20,'ttl'=>86400,'fresh'=>900])throw new Denied('command_config');foreach(self::config('sources')['references'] as $r)if($r['enabled']!==false)throw new Denied('command_config');}
 static function owner(Actor $a):void{if($a->role!=='owner')throw new Denied('command_forbidden');}
 static function actor(PDO $db,Actor $a,bool $active=true):int{if(!in_array($a->role,['owner','staff'],true))throw new Denied('command_forbidden');$s=$db->query('SELECT tenant_id,revision,enabled,kill_switch FROM helena.helena_settings WHERE singleton')->fetch(PDO::FETCH_ASSOC);if(!$s||$s['tenant_id']!==$a->tenant)throw new Denied('tenant_mismatch');if($active&&($s['enabled']!==true||$s['kill_switch']!==false))throw new Denied('paused');return (int)$s['revision'];}
 static function request(string $raw):array{if(strlen($raw)>8192||!preg_match('//u',$raw))throw new Denied('command_invalid');try{$q=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Denied('command_invalid');}if(!is_array($q)||array_is_list($q))throw new Denied('command_invalid');$q=self::exact($q,['id','locale','text','slots','snapshot']);self::id($q['id']);if($q['snapshot']!==null)self::id($q['snapshot']);if($q['locale']!==null)self::one($q['locale'],self::LOCALES);if(!is_string($q['text'])||trim($q['text'])===''||strlen($q['text'])>512||preg_match('/[\x00-\x1f\x7f]/',$q['text'])||!is_array($q['slots'])||($q['slots']!==[]&&array_is_list($q['slots'])))throw new Denied('command_invalid');return $q;}
}
