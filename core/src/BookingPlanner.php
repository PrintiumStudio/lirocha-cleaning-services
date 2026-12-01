<?php
declare(strict_types=1);
namespace LiRocha\Core;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
final class BookingPlanner {
 public const ZONE='America/New_York';
 public static function capacity(mixed $v):array{
  $a=ProfitIntelligence::object($v,['crew','weekdays','work_start','work_end','break_start','break_end','buffer_minutes']);
  $out=['crew'=>ProfitIntelligence::integer($a['crew'],1,12),'buffer_minutes'=>ProfitIntelligence::integer($a['buffer_minutes'],0,60)];
  if(!is_array($a['weekdays'])||!array_is_list($a['weekdays'])||!$a['weekdays']||count($a['weekdays'])>7)throw new InvalidArgumentException();
  $days=[];foreach($a['weekdays'] as $d){$d=ProfitIntelligence::integer($d,1,7);if(in_array($d,$days,true))throw new InvalidArgumentException();$days[]=$d;}sort($days);$out['weekdays']=$days;
  foreach(['work_start','work_end','break_start','break_end'] as $k)$out[$k]=ProfitIntelligence::integer($a[$k],0,1439);
  if(!($out['work_start']<$out['break_start']&&$out['break_start']<$out['break_end']&&$out['break_end']<$out['work_end']))throw new InvalidArgumentException();
  return $out;
 }
 public static function day(mixed $v):DateTimeImmutable{
  if(!is_string($v)||!preg_match('/^(20[2-9][0-9])-[0-9]{2}-[0-9]{2}$/D',$v))throw new InvalidArgumentException();
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$v)throw new InvalidArgumentException();return $d;
 }
 // Resolve a local minute to exactly one instant. Reject DST gaps and folds, never normalize silently.
 public static function local(string $date,int $minute):DateTimeImmutable{
  if($minute<0||$minute>1439)throw new InvalidArgumentException();
  $wall=self::day($date)->getTimestamp()+$minute*60;$zone=new DateTimeZone(self::ZONE);$offsets=[];
  foreach($zone->getTransitions($wall-172800,$wall+172800) as $t)$offsets[$t['offset']]=true;
  $matches=[];$label=$date.' '.sprintf('%02d:%02d',intdiv($minute,60),$minute%60);
  foreach(array_keys($offsets) as $o){$d=(new DateTimeImmutable('@'.($wall-$o)))->setTimezone($zone);if($d->format('Y-m-d H:i')===$label)$matches[]=$d;}
  if(count($matches)!==1)throw new InvalidArgumentException('Ambiguous or nonexistent local time');
  return $matches[0];
 }
 public static function dates(string $start,string $freq,int $count):array{
  $first=self::day($start);ProfitIntelligence::choice($freq,ProfitIntelligence::FREQUENCIES);ProfitIntelligence::integer($count,1,12);
  if($freq==='onetime'&&$count!==1)throw new InvalidArgumentException();
  $out=[];for($i=0;$i<$count;$i++){
   if($freq==='monthly'){$month=$first->modify('first day of this month')->modify('+'.$i.' months');$d=$month->setDate((int)$month->format('Y'),(int)$month->format('m'),min((int)$first->format('d'),(int)$month->format('t')));}
   else $d=$first->modify('+'.($i*($freq==='biweekly'?14:7)).' days');
   $out[]=$d->format('Y-m-d');
  }return $out;
 }
 public static function slots(array $dates,int $minute,int $duration,array $capacity,array $route):?array{
  $slots=[];$zone=new DateTimeZone(self::ZONE);
  foreach($dates as $i=>$day){
   if(!in_array((int)self::day($day)->format('N'),$capacity['weekdays'],true))return null;
   $start=self::local($day,$minute);$end=$start->getTimestamp()+$duration*60;
   $from=$start->getTimestamp()-($route['out_minutes']+$capacity['buffer_minutes'])*60;
   $until=$end+($route['in_minutes']+$capacity['buffer_minutes'])*60;
   $ws=self::local($day,$capacity['work_start'])->getTimestamp();$we=self::local($day,$capacity['work_end'])->getTimestamp();
   $bs=self::local($day,$capacity['break_start'])->getTimestamp();$be=self::local($day,$capacity['break_end'])->getTimestamp();
   if($from<$ws||$until>$we||($from<$be&&$until>$bs))return null;
   $fmt=fn(int $t)=>(new DateTimeImmutable('@'.$t))->setTimezone($zone)->format(DATE_ATOM);
   $slots[]=['ordinal'=>$i+1,'date'=>$day,'starts_at'=>$start->format(DATE_ATOM),'ends_at'=>$fmt($end),'occupied_from'=>$fmt($from),'occupied_until'=>$fmt($until)];
  }return $slots;
 }
 public static function route(mixed $v,array $policy):array{
  if(!is_object($v))throw new InvalidArgumentException();$a=(array)$v;$mode=$a['mode']??null;
  if($mode==='manual'){
   ProfitIntelligence::exact($a,['mode','out_minutes','in_minutes','out_tenths','in_tenths','destination_lat','destination_lon']);
   $point=RoadRouting::point(['lat'=>$a['destination_lat'],'lon'=>$a['destination_lon']]);
   $r=['source'=>'operator_supplied_unverified','out_minutes'=>ProfitIntelligence::integer($a['out_minutes'],0,360),'in_minutes'=>ProfitIntelligence::integer($a['in_minutes'],0,360),'out_tenths'=>ProfitIntelligence::integer($a['out_tenths'],0,3000),'in_tenths'=>ProfitIntelligence::integer($a['in_tenths'],0,3000)];
  }elseif($mode==='road'){
   ProfitIntelligence::exact($a,['mode','destination_lat','destination_lon']);$point=RoadRouting::point(['lat'=>$a['destination_lat'],'lon'=>$a['destination_lon']]);
   $legs=RoadRouting::matrix([['from'=>'HQ','to'=>1],['from'=>1,'to'=>'HQ']],[['job_id'=>1]+$point],['lat'=>$policy['base_lat'],'lon'=>$policy['base_lon']]);
   $r=['source'=>'local_osrm_estimate','out_minutes'=>$legs[0]['minutes'],'in_minutes'=>$legs[1]['minutes'],'out_tenths'=>$legs[0]['tenths_mile'],'in_tenths'=>$legs[1]['tenths_mile']];
  }else throw new InvalidArgumentException();
  $r['air_miles']=LiveTracking::meters($policy['base_lat'],$policy['base_lon'],$point['lat'],$point['lon'])/1609.344;
  return $r+['traffic_live'=>false,'verified'=>false,'booking_authorized'=>false];
 }
}
