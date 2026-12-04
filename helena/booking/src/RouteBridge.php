<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/CapacityPolicy.php';
require_once __DIR__.'/RecurrencePolicy.php';
require_once '/app/src/RoutePlanner.php';
use LiRocha\Core\RoutePlanner;
use Synmeron\Helena\Denied;
final class RouteBridge{
 public static function input(array $v):array{
  $v=BK::exact($v,['out_seconds','in_seconds','out_meters','in_meters','air_tenths']);
  foreach(['out_seconds','in_seconds'] as $k)BK::n($v[$k],1,21600);foreach(['out_meters','in_meters'] as $k)BK::n($v[$k],1,482803);
  if($v['air_tenths']!==null)BK::n($v['air_tenths'],1,3000);return $v;
 }
 public static function units(array $v):array{
  $v=self::input($v);$o=RoutePlanner::roadUnits($v['out_seconds'],$v['out_meters']);$i=RoutePlanner::roadUnits($v['in_seconds'],$v['in_meters']);
  return ['out_minutes'=>$o['minutes'],'in_minutes'=>$i['minutes'],'out_tenths'=>$o['tenths_mile'],'in_tenths'=>$i['tenths_mile'],'air_tenths'=>$v['air_tenths'],'source'=>'operator_supplied_unverified','traffic_live'=>false];
 }
 public static function insertion(array $v):array{
  $v=self::insertionInput($v);
  $r=RoutePlanner::recommend($v['context'],$v['input']);return ['recommendations'=>$r['recommendations'],'excluded_days'=>$r['excluded_days'],'source'=>'operator_supplied_unverified','schedule_modified'=>false];
 }
 public static function insertionInput(array $v):array{
  $v=BK::exact($v,['context','input']);$c=BK::exact(BK::obj($v['context']),['candidate','days']);$cand=BK::exact(BK::obj($c['candidate']),['job_id','duration_minutes','price_cents']);
  BK::n($cand['job_id'],1,1000000);BK::n($cand['duration_minutes'],1,720);BK::n($cand['price_cents'],0,2000000000);
  $days=BK::list($c['days'],1,7);$seen=[];$total=0;
  foreach($days as $day){
   $day=BK::exact(BK::obj($day),['date','visits','blocked']);RecurrencePolicy::day($day['date']);BK::bool($day['blocked']);
   if(isset($seen[$day['date']]))throw new Denied('booking_invalid');$seen[$day['date']]=true;$last=0;$ids=[];
   foreach(BK::list($day['visits'],0,40) as $j){$j=BK::exact(BK::obj($j),['job_id','start','end']);BK::n($j['job_id'],1,1000000);BK::n($j['start'],0,1439);BK::n($j['end'],1,1439);if($j['job_id']===$cand['job_id']||isset($ids[$j['job_id']])||$j['start']<$last||$j['end']<=$j['start'])throw new Denied('booking_invalid');$ids[$j['job_id']]=true;$last=$j['end'];$total++;}
  }
  if($total>40)throw new Denied('booking_invalid');
  $i=BK::exact(BK::obj($v['input']),['state','work_start','work_end','lunch_start','lunch_end','buffer_minutes','cost_cents_per_mile','legs']);if($i['state']!=='NH')throw new Denied('booking_coverage');
  foreach(['work_start','work_end','lunch_start','lunch_end'] as $k)BK::n($i[$k],0,1439);
  if(!($i['work_start']<$i['lunch_start']&&$i['lunch_start']<$i['lunch_end']&&$i['lunch_end']<$i['work_end'])||$i['work_end']-$i['work_start']>720)throw new Denied('booking_invalid');
  BK::n($i['buffer_minutes'],0,60);BK::n($i['cost_cents_per_mile'],0,1000);
  $required=RoutePlanner::required($days,$cand['job_id']);$keys=[];foreach($required as $l)$keys[(string)$l['from'].'>'.(string)$l['to']]=true;
  foreach(BK::list($i['legs'],1,180) as $l){$l=BK::exact(BK::obj($l),['from','to','minutes','tenths_mile']);foreach(['from','to'] as $k)if($l[$k]!=='HQ')BK::n($l[$k],1,1000000);$k=(string)$l['from'].'>'.(string)$l['to'];if(!isset($keys[$k]))throw new Denied('booking_matrix');unset($keys[$k]);BK::n($l['minutes'],1,360);BK::n($l['tenths_mile'],1,3000);}
  if($keys)throw new Denied('booking_matrix');return $v;
 }
}
