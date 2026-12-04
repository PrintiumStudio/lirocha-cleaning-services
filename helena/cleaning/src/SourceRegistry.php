<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class SourceRegistry{
 public static function load():array{
  $s=file_get_contents(__DIR__.'/../config/sources.json',false,null,0,16385);
  if($s===false||strlen($s)>16384)throw new Denied('cleaning_source');
  $v=json_decode($s,true,8,JSON_THROW_ON_ERROR);
  if(($v['schema']??null)!==1||($v['mode']??null)!=='fixture_only'||!is_array($v['references']??null))throw new Denied('cleaning_source');
  foreach($v['references'] as $r)if(!is_array($r)||array_keys($r)!==['institution','url','enabled']||$r['enabled']!==false||!is_string($r['institution'])||!is_string($r['url'])||!str_starts_with($r['url'],'https://'))throw new Denied('cleaning_source');
  $names=array_column($v['references'],'institution');foreach(['MIT','Harvard','Yale','ISSA','IICRC S100','IICRC S300','IICRC S400','IICRC S410','OSHA','CDC'] as $n)if(!in_array($n,$names,true))throw new Denied('cleaning_source');
  return $v['references'];
 }
}
