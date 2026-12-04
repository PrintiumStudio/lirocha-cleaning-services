<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once '/app/src/ServiceAreas.php';
use LiRocha\Core\ServiceAreas;
use Synmeron\Helena\Denied;
final class CoverageBridge{
 public static function policy(array $v):array{
  $v=BK::exact($v,['mode','max_tenths_mile','max_minutes','included','excluded']);BK::one($v['mode'],['air','road']);BK::n($v['max_tenths_mile'],1,3000);BK::n($v['max_minutes'],1,60);
  foreach(['included','excluded'] as $k){$v[$k]=BK::list($v[$k],0,8);foreach($v[$k] as $city)BK::one($city,BK::CITIES);if(count(array_unique($v[$k]))!==count($v[$k]))throw new Denied('booking_coverage');sort($v[$k]);}
  if(array_intersect($v['included'],$v['excluded']))throw new Denied('booking_coverage');return $v;
 }
 public static function assess(array $p,string $city,array $route):string{
  $p=self::policy($p);BK::one($city,BK::CITIES);
  return ServiceAreas::assess(['states'=>['NH'],'included'=>$p['included'],'excluded'=>$p['excluded'],'mode'=>$p['mode'],'max_miles'=>$p['max_tenths_mile']/10,'max_minutes'=>$p['max_minutes']],'NH',$city,$route['air_tenths']===null?null:$route['air_tenths']/10,$route['out_tenths']/10,$route['in_tenths']/10,$route['out_minutes'],$route['in_minutes']);
 }
 public static function both(array $company,array $team,string $city,array $route):void{
  foreach([$company,$team] as $p)if(self::assess($p,$city,$route)!=='within_supplied_inputs_only')throw new Denied('booking_coverage');
 }
}
