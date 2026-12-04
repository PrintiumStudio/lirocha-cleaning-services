<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/FinancePolicy.php';
require_once __DIR__.'/RecurrencePolicy.php';
use LiRocha\Core\BookingPlanner;
use Synmeron\Helena\Denied;
final class BookingPlannerBridge{
 public static function slots(array $spec,array $proof,array $cap,array $route,string $now):array{
  $dates=RecurrencePolicy::dates($spec,$proof['frequency'],$now);$f=FinancePolicy::check($proof,$cap,$route);
  if(($proof['window']==='morning'&&$spec['minute']>=720)||($proof['window']==='afternoon'&&$spec['minute']<720))throw new Denied('booking_window');
  try{$slots=BookingPlanner::slots($dates,$spec['minute'],$f['onsite_minutes'],$cap,$route);}catch(\Throwable){throw new Denied('booking_date');}
  if($slots===null||count($slots)!==count($dates))throw new Denied('booking_capacity');
  foreach($slots as $s)if(strtotime($s['occupied_from'])<=strtotime($now))throw new Denied('booking_date');
  return ['slots'=>$slots,'finance'=>$f];
 }
}
