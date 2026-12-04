<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class LabelRegistry{
 public static function fixture(string $formulation,string $kind):array{
  $rtu=$kind==='rtu';
  return ['formulation'=>$formulation,'source'=>'local_label_fixture','revision'=>1,'site'=>'residential','purpose'=>'cleaning','mode'=>$rtu?'rtu':'water_only','basis'=>$rtu?null:($kind==='final_volume'?'concentrate_to_final':'concentrate_to_water'),'numerator'=>$rtu?null:1,'denominator'=>$rtu?null:($kind==='final_volume'?10:9),'contact_time_seconds'=>null,'restriction'=>'fictional_non_operational'];
 }
 public static function check(array $l,string $formulation,string $kind):void{
  if($l!==self::fixture($formulation,$kind))throw new Denied('label_invalid');
 }
}
