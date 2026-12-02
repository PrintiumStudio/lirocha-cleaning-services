<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class PlatformFault extends \RuntimeException{function __construct(public readonly int $status){parent::__construct('Platform request rejected');}}
final class PlatformPolicy{
 static function object(string $raw):array{$v=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!$v instanceof \stdClass)throw new InvalidArgumentException();return (array)$v;}
 static function exact(array $a,array $keys):void{if(array_diff(array_keys($a),$keys)||array_diff($keys,array_keys($a)))throw new InvalidArgumentException();}
 static function uuid(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v))throw new InvalidArgumentException();return $v;}
 static function newUuid():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
 static function number(mixed $v,int $min=1,int $max=9007199254740991):int{if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;}
 static function choice(mixed $v,array $choices):string{if(!is_string($v)||!in_array($v,$choices,true))throw new InvalidArgumentException();return $v;}
 static function text(mixed $v,int $min,int $max):string{if(!is_string($v)||strlen($v)<$min||strlen($v)>$max||trim($v)!==$v||!preg_match('/^[A-Za-z0-9 .,&!()_-]*$/D',$v))throw new InvalidArgumentException();return $v;}
 static function slug(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-z][a-z0-9-]{2,39}$/D',$v))throw new InvalidArgumentException();return $v;}
 static function time(mixed $v):string{if(!is_string($v)||!preg_match('/^20[2-9][0-9]-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D',$v)||strtotime($v)===false||gmdate('Y-m-d\TH:i:s\Z',strtotime($v))!==$v)throw new InvalidArgumentException();return $v;}
 static function bool(mixed $v):bool{if(!is_bool($v))throw new InvalidArgumentException();return $v;}
 static function token(string $s,string $prefix=''):string{if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$s,$m))throw new PlatformFault(401);return hash('sha256',$prefix.$m[1]);}
 static function hash(mixed $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
 static function modules(mixed $v):array{if(!is_array($v)||!array_is_list($v)||!$v||count($v)>18)throw new InvalidArgumentException();foreach($v as $m)self::choice($m,PlatformRegistry::MODULES);if(count(array_unique($v))!==count($v)||array_diff(PlatformRegistry::BASE,$v)||array_diff($v,PlatformRegistry::effective($v)))throw new InvalidArgumentException();sort($v);return $v;}
 static function color(mixed $v):string{if(!is_string($v)||!preg_match('/^#[a-fA-F0-9]{6}$/D',$v))throw new InvalidArgumentException();$rgb=array_map(fn($x)=>hexdec($x)/255,str_split(substr($v,1),2));$f=fn($x)=>$x<=0.04045?$x/12.92:(($x+0.055)/1.055)**2.4;$l=0.2126*$f($rgb[0])+0.7152*$f($rgb[1])+0.0722*$f($rgb[2]);if(1.05/($l+0.05)<4.5)throw new InvalidArgumentException();return strtolower($v);}
 static function context(array $v):array{$active=($v['state']??null)==='active'&&($v['segment']??null)==='cleaning'&&($v['provision_state']??null)==='ready'&&($v['license_state']??null)==='active'&&strtotime((string)$v['starts_at'])<=time()&&strtotime((string)$v['ends_at'])>time();$v['active']=$active;$v['effective_modules']=$active?PlatformRegistry::effective($v['licensed_modules']??[],$v['disabled_modules']??[]):[];return $v;}
 static function confirmed(array $a):void{if(($a['confirmed']??null)!==true)throw new InvalidArgumentException();self::uuid($a['request_key']??null);}
}
