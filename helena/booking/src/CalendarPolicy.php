<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/RecurrencePolicy.php';
require_once __DIR__.'/ConflictPolicy.php';
use LiRocha\Core\BookingPlanner;
use Synmeron\Helena\Denied;
final class CalendarPolicy{
 public static function validate(array $v):array{
  $v=BK::exact($v,['date','complete','as_of','intervals']);self::day($v['date']);BK::bool($v['complete']);BK::instant($v['as_of']);$out=[];
  foreach(BK::list($v['intervals'],0,24) as $row){
   $row=BK::exact(BK::obj($row),['start','end','kind']);BK::n($row['start'],0,1439);BK::n($row['end'],1,1439);BK::one($row['kind'],['busy','shared','absence','holiday']);
   try{$s=BookingPlanner::local($v['date'],$row['start'])->getTimestamp();$e=BookingPlanner::local($v['date'],$row['end'])->getTimestamp();}catch(\Throwable){throw new Denied('booking_calendar');}
   if($e<=$s)throw new Denied('booking_calendar');$out[]=$row;
  }
  usort($out,fn($a,$b)=>[$a['start'],$a['end'],$a['kind']]<=>[$b['start'],$b['end'],$b['kind']]);$v['intervals']=$out;return $v;
 }
 private static function day(mixed $v):void{RecurrencePolicy::day($v);}
 public static function evidenceTime(array $v,string $now):int{
  $v=self::validate($v);$a=strtotime($v['as_of']);$n=strtotime(BK::instant($now));if($a>$n||$a+900<=$n)throw new Denied('booking_calendar');return $a+900;
 }
 public static function fresh(array $v,string $now):int{
  $until=self::evidenceTime($v,$now);if(!$v['complete'])throw new Denied('booking_calendar');return $until;
 }
 public static function blocked(array $cal,array $slot,bool $sharedOnly=false):bool{
  foreach($cal['intervals'] as $i){if($sharedOnly&&$i['kind']!=='shared')continue;$s=BookingPlanner::local($cal['date'],$i['start'])->getTimestamp();$e=BookingPlanner::local($cal['date'],$i['end'])->getTimestamp();
   if(ConflictPolicy::overlap($s,$e,strtotime($slot['occupied_from']),strtotime($slot['occupied_until'])))return true;
  }return false;
 }
}
