<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/MethodCatalog.php';
use Synmeron\Helena\Denied;
final class SopPolicy{
 public static function validate(array $steps):void{
  if(!array_is_list($steps)||count($steps)<3||count($steps)>12)throw new Denied('sop_invalid');
  $seen=[];
  foreach($steps as $s){
   if(!is_array($s)||array_keys($s)!==['code','stage','zone','requires','mandatory','stop_on_issue']||!is_string($s['code'])||!preg_match('/^[a-z_]{1,40}$/D',$s['code'])||isset($seen[$s['code']])||!is_array($s['requires'])||!array_is_list($s['requires'])||!is_bool($s['mandatory'])||!is_bool($s['stop_on_issue']))throw new Denied('sop_invalid');
   SC::one($s['stage'],['prepare','safety','method_review','inspect','handoff']);SC::one($s['zone'],['scope','tools','segregation','assigned']);
   foreach($s['requires'] as $d)if(!is_string($d)||!isset($seen[$d]))throw new Denied('sop_dependency');
   $seen[$s['code']]=$s;
  }
  foreach(['scope_check','safety_check','equipment_check','chemical_gate','quality_check','supervisor_review'] as $k)if(!isset($seen[$k])||!$seen[$k]['mandatory']||!$seen[$k]['stop_on_issue'])throw new Denied('sop_safety');
 }
}
