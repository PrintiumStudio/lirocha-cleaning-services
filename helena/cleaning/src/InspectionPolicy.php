<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class InspectionPolicy{
 public const CRITERIA=['surface'=>20,'floor'=>20,'detail'=>15,'organization'=>15,'scope'=>10,'safety'=>20];
 public static function assess(array $items):array{
  $items=SC::ordered($items,array_keys(self::CRITERIA));$weight=0;$pass=0;$all=true;$safe=true;
  foreach(self::CRITERIA as $k=>$w){$x=SC::one($items[$k],['pass','fail','na']);if($x==='na'&&in_array($k,['scope','safety'],true))throw new Denied('inspection_mandatory');if($x!=='na')$weight+=$w;if($x==='pass')$pass+=$w;if($x==='fail')$all=false;if($k==='safety'&&$x!=='pass')$safe=false;}
  return ['score_bps'=>intdiv($pass*10000+intdiv($weight,2),$weight),'status'=>!$safe?'blocked':($all?'fixture_pass':'correction_required'),'safety_passed'=>$safe,'synthetic'=>true,'action_authorized'=>false];
 }
}
