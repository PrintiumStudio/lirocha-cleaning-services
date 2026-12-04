<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
final class ProductivityEngine{
 public static function estimate(int $area,int $rate,int $workers,int $extra):array{
  SC::n($area,1,100000);SC::n($rate,1,10000);SC::n($workers,1,20);SC::n($extra,1,1440);
  $person=intdiv(60*$area+$rate-1,$rate);$wall=intdiv($person+$workers-1,$workers)+$extra;
  return ['area_sqft'=>$area,'rate_sqft_per_person_hour'=>$rate,'workers'=>$workers,'person_minutes'=>$person,'additional_wall_minutes'=>$extra,'estimated_wall_minutes'=>$wall,'synthetic'=>true,'is_standard'=>false,'assignment_authorized'=>false];
 }
}
