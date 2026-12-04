<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once '/app/src/HomeDNA.php';
use LiRocha\Core\HomeDNA;
use Synmeron\Helena\Denied;
final class HomeDnaBridge{
 public static function profile(array $v):array{
  // No caller-provided nickname, address or access details, even in a laboratory.
  $v=SL::exact($v,['sqft','rooms','pets','restrictions','preferences']);
  if(!is_array($v['rooms'])||!array_is_list($v['rooms'])||count($v['rooms'])>12)throw new Denied('sales_invalid');
  try{
   $h=HomeDNA::profile(json_decode(SL::json(['label'=>'Synthetic property']+$v),false,16,JSON_THROW_ON_ERROR));
   unset($h['label']);if(strlen(SL::json($h))>4096)throw new Denied('sales_invalid');return $h;
  }catch(\Throwable){throw new Denied('sales_invalid');}
 }
}
