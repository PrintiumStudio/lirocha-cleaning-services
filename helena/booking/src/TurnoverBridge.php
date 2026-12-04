<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/RecurrencePolicy.php';
require_once '/app/src/RentalPolicy.php';
require_once '/app/src/RentalPlanner.php';
require_once '/app/src/FinanceLedger.php';
require_once '/app/src/InventoryLedger.php';
require_once '/app/src/AutomationPolicy.php';
use LiRocha\Core\{RentalPlanner,RentalPolicy};
use Synmeron\Helena\Denied;
final class TurnoverBridge{
 public static function input(array $v):array{
  $v=BK::exact($v,['property','source_revision','checkout','next_arrival','buffer_minutes','cleaning_minutes','required','counts','facts']);BK::id($v['property']);BK::n($v['source_revision'],1,1000000);BK::instant($v['checkout']);if($v['next_arrival']!==null){BK::instant($v['next_arrival']);if($v['next_arrival']<=$v['checkout']||strtotime($v['next_arrival'])-strtotime($v['checkout'])>365*86400)throw new Denied('booking_invalid');}
  BK::n($v['buffer_minutes'],0,240);BK::n($v['cleaning_minutes'],15,720);$v['required']=BK::exact(BK::obj($v['required']),RentalPolicy::LINENS);foreach($v['required'] as $n)BK::n($n,0,999);
  if($v['counts']!==null){$v['counts']=BK::exact(BK::obj($v['counts']),RentalPolicy::LINENS);foreach($v['counts'] as $k=>$r){$v['counts'][$k]=BK::exact(BK::obj($r),['clean','dirty','damaged','missing']);foreach($v['counts'][$k] as $n)BK::n($n,0,999);}}
  $v['facts']=BK::exact(BK::obj($v['facts']),['current_plan','current_service','completed','inspection_finalized','inspection_passed']);foreach($v['facts'] as $b)BK::bool($b);return $v;
 }
 public static function assess(array $v):array{
  $v=self::input($v);$window=RentalPlanner::window(['buffer_minutes'=>$v['buffer_minutes']],['departure_at'=>$v['checkout']],$v['next_arrival']===null?null:['arrival_at'=>$v['next_arrival']],null,$v['cleaning_minutes']);
  $linen=RentalPolicy::linenResult($v['required'],$v['counts']);$facts=$v['facts']+['linen_complete'=>$linen['complete']];$facts['current_plan']=$facts['current_plan']&&$window['feasible'];
  return ['window'=>$window,'linen'=>$linen,'readiness'=>RentalPlanner::readiness($facts),'actual_completion_verified'=>false];
 }
}
