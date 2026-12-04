<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/CapacityPolicy.php';
use LiRocha\Core\BookingPlanner;
use Synmeron\Helena\Denied;
final class RecurrencePolicy{
 public static function day(mixed $v):string{try{return BookingPlanner::day($v)->format('Y-m-d');}catch(\Throwable){throw new Denied('booking_date');}}
 public static function spec(array $v):array{$v=BK::exact($v,['date','minute','count']);self::day($v['date']);BK::n($v['minute'],0,1439);BK::n($v['count'],1,12);return $v;}
 public static function dates(array $spec,string $frequency,string $now):array{
  $v=self::spec($spec);$n=new \DateTimeImmutable(BK::instant($now));$local=$n->setTimezone(new \DateTimeZone(BookingPlanner::ZONE));$day=$local->format('Y-m-d');
  try{$d=BookingPlanner::dates($v['date'],$frequency,$v['count']);$max=$local->modify('+30 days')->format('Y-m-d');$last=BookingPlanner::day($d[0])->modify('+12 months')->format('Y-m-d');
   if($d[0]<$day||$d[0]>$max||end($d)>$last)throw new Denied('booking_date');
   foreach($d as $date)if(BookingPlanner::local($date,$v['minute'])->getTimestamp()<=$n->getTimestamp())throw new Denied('booking_date');return $d;
  }catch(\Throwable){throw new Denied('booking_date');}
 }
}
