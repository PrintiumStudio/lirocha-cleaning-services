<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class SourceRegistry{
 public static function references():array{
  $raw=file_get_contents(__DIR__.'/../config/sources.json',false,null,0,16385);
  if($raw===false||strlen($raw)>16384)throw new Denied('chemical_source');
  $r=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
  if(($r['schema']??null)!==1||($r['mode']??null)!=='fixture_only'||!is_array($r['references']??null))throw new Denied('chemical_source');
  foreach($r['references'] as $s)if(!is_array($s)||array_keys($s)!==['institution','url','enabled']||$s['enabled']!==false||!is_string($s['institution'])||!is_string($s['url'])||!str_starts_with($s['url'],'https://'))throw new Denied('chemical_source');
  $names=array_column($r['references'],'institution');foreach(['EPA','OSHA','CDC','MIT','Harvard','Yale'] as $n)if(!in_array($n,$names,true))throw new Denied('chemical_source');
  return $r['references'];
 }
}
