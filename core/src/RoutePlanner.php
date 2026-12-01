<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
use DateTimeImmutable;
use DateTimeZone;

final class RoutePlanner {
 public const ZONE='America/New_York';
 public const HQ='HQ';
 public static function exact(array $a,array $keys):void{
  $actual=array_keys($a);sort($actual);sort($keys);
  if($actual!==$keys)throw new InvalidArgumentException('Unexpected fields');
 }
 public static function integer(mixed $v,int $min,int $max):int{
  if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException('Invalid number');return $v;
 }
 // Round up to avoid understating travel for coverage and schedule gates.
 public static function roadUnits(mixed $seconds,mixed $meters):array{
  foreach([$seconds,$meters] as $v)if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0)throw new \RuntimeException('Invalid road metric');
  if($seconds>21600||$meters>482803.2)throw new \RuntimeException('Route exceeds planning limits');
  return ['minutes'=>(int)ceil($seconds/60),'tenths_mile'=>(int)ceil($meters/160.9344)];
 }
 public static function day(mixed $v):DateTimeImmutable{
  if(!is_string($v)||!preg_match('/^20[2-9][0-9]-[0-9]{2}-[0-9]{2}$/D',$v))throw new InvalidArgumentException('Invalid date');
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone(self::ZONE));
  if(!$d||$d->format('Y-m-d')!==$v)throw new InvalidArgumentException('Invalid date');return $d;
 }
 public static function id(mixed $v):int{return self::integer($v,1,9007199254740991);}
 public static function node(mixed $v):string{
  if($v===self::HQ)return self::HQ;
  return (string)self::id($v);
 }
 public static function required(array $days,int $candidate):array{
  $edges=[];
  $add=function(string $a,string $b)use(&$edges){if($a!==$b)$edges[$a.'>'.$b]=['from'=>$a==='HQ'?$a:(int)$a,'to'=>$b==='HQ'?$b:(int)$b];};
  $c=(string)$candidate;$add('HQ',$c);$add($c,'HQ');
  foreach($days as $day){
   $nodes=array_merge(['HQ'],array_map(fn($j)=>(string)$j['job_id'],$day['visits']),['HQ']);
   for($i=0;$i<count($nodes)-1;$i++){
    $add($nodes[$i],$nodes[$i+1]);$add($nodes[$i],$c);$add($c,$nodes[$i+1]);
   }
  }
  ksort($edges,SORT_STRING);return array_values($edges);
 }
 private static function overlaps(int $a,int $b,int $c,int $d):bool{return $a<$d&&$b>$c;}
 // A leg needs a contiguous travel+buffer slot, outside lunch.
 private static function fits(int $from,int $until,int $duration,int $lunchStart,int $lunchEnd):bool{
  if($until<$from)return false;
  if($duration===0)return true;
  return max(0,min($until,$lunchStart)-$from,$until-max($from,$lunchEnd))>=$duration;
 }
 private static function route(array $visits,array $matrix,int $start,int $end,int $ls,int $le,int $buffer):?array{
  $last='HQ';$at=$start;$travel=0;$miles=0;
  foreach(array_merge($visits,[['job_id'=>'HQ','start'=>$end,'end'=>$end]]) as $v){
   $id=(string)$v['job_id'];
   if($v['start']<$at||$v['end']<$v['start']||$v['end']>$end)return null;
   if($id!=='HQ'&&self::overlaps($v['start'],$v['end'],$ls,$le))return null;
   if($last!==$id){
    $leg=$matrix[$last.'>'.$id]??null;if($leg===null)return null;
    if(!self::fits($at,$v['start'],$leg['minutes']+$buffer,$ls,$le))return null;
    $travel+=$leg['minutes'];$miles+=$leg['tenths_mile'];
   }
   $last=$id;$at=$v['end'];
  }
  return ['travel_minutes'=>$travel,'tenths_mile'=>$miles];
 }
 public static function recommend(array $context,array $input):array{
  $policy=$context['coverage_policy']??null;
  $extra=[];$allowed=['state','work_start','work_end','lunch_start','lunch_end','buffer_minutes','cost_cents_per_mile','legs'];
  if($policy!==null){foreach(['locality_key','destination_lat','destination_lon'] as $k){if(array_key_exists($k,$input)){$extra[$k]=$input[$k];$allowed[]=$k;}}}
  self::exact($input,$allowed);
  $state=$input['state'];if(!is_string($state)||!preg_match('/^[A-Z]{2}$/D',$state)||($policy===null&&!in_array($state,['NH','MA'],true)))throw new InvalidArgumentException('State outside scope');
  $start=self::integer($input['work_start'],0,1439);$end=self::integer($input['work_end'],1,1440);
  $ls=self::integer($input['lunch_start'],0,1439);$le=self::integer($input['lunch_end'],1,1440);
  if(!($start<$ls&&$ls<$le&&$le<$end)||$end-$start>720)throw new InvalidArgumentException('Invalid work window');
  $buffer=self::integer($input['buffer_minutes'],0,60);$cost=self::integer($input['cost_cents_per_mile'],0,1000);
  $c=$context['candidate']['job_id'];$duration=$context['candidate']['duration_minutes'];
  $required=self::required($context['days'],$c);$allowed=[];
  foreach($required as $leg)$allowed[(string)$leg['from'].'>'.(string)$leg['to']]=true;
  if(!is_array($input['legs'])||!array_is_list($input['legs'])||count($input['legs'])>180)throw new InvalidArgumentException('Invalid matrix');
  $matrix=[];
  foreach($input['legs'] as $leg){
   if(!is_array($leg))throw new InvalidArgumentException('Invalid leg');self::exact($leg,['from','to','minutes','tenths_mile']);
   $key=self::node($leg['from']).'>'.self::node($leg['to']);
   if(!isset($allowed[$key])||isset($matrix[$key]))throw new InvalidArgumentException('Unknown or duplicate leg');
   $matrix[$key]=['minutes'=>self::integer($leg['minutes'],0,360),'tenths_mile'=>self::integer($leg['tenths_mile'],0,3000)];
  }
  $out=['mode'=>'manual_travel_inputs','state_declared'=>$state,'service_area'=>'unverified','recommendations'=>[],'excluded_days'=>[],'schedule_modified'=>false];
  $outbound=$matrix['HQ>'.$c]??null;$inbound=$matrix[$c.'>HQ']??null;
  if(!$outbound||!$inbound){$out['service_area']='missing_hq_travel';return $out;}
  if($policy!==null){
   $lat=$extra['destination_lat']??null;$lon=$extra['destination_lon']??null;$air=null;$key=$extra['locality_key']??null;
   if(($lat===null)!==($lon===null)||($key!==null&&!is_string($key)))throw new InvalidArgumentException('Invalid coverage evidence');
   if($lat!==null){if((!is_int($lat)&&!is_float($lat))||(!is_int($lon)&&!is_float($lon))||!is_finite((float)$lat)||!is_finite((float)$lon)||abs($lat)>90||abs($lon)>180)throw new InvalidArgumentException('Invalid coordinates');$air=LiveTracking::meters($policy['base_lat'],$policy['base_lon'],(float)$lat,(float)$lon)/1609.344;}
   $decision=ServiceAreas::assess($policy,$state,$key,$air,$outbound['tenths_mile']/10,$inbound['tenths_mile']/10,$outbound['minutes'],$inbound['minutes']);
   $out['service_area']=$decision;if($decision!=='within_supplied_inputs_only')return $out;
  }elseif($outbound['minutes']>60||$inbound['minutes']>60){$out['service_area']='manual_review_over_60_minutes';return $out;}
  if($policy===null)$out['service_area']='within_60_minutes_on_supplied_inputs';
  $options=[];
  foreach($context['days'] as $day){
   $date=$day['date'];$visits=$day['visits'];
   if($day['blocked']){$out['excluded_days'][]=['date'=>$date,'reason'=>'cross_day_or_invalid_existing_schedule'];continue;}
   $baseline=self::route($visits,$matrix,$start,$end,$ls,$le,$buffer);
   if($baseline===null){$out['excluded_days'][]=['date'=>$date,'reason'=>'missing_travel_or_existing_route_infeasible'];continue;}
   $best=null;
   // Preserve fixed appointments; choose the earliest feasible insertion in each gap.
   for($i=0;$i<=count($visits);$i++){
    $lo=$i===0?$start:$visits[$i-1]['end'];
    $hi=$i===count($visits)?$end:$visits[$i]['start'];
    for($t=$lo;$t+$duration<=$hi;$t++){
     if(self::overlaps($t,$t+$duration,$ls,$le))continue;
     $candidate=['job_id'=>$c,'start'=>$t,'end'=>$t+$duration];
     $route=$visits;array_splice($route,$i,0,[$candidate]);
     $total=self::route($route,$matrix,$start,$end,$ls,$le,$buffer);
     if($total===null)continue;
     $delta=$total['travel_minutes']-$baseline['travel_minutes'];$distance=$total['tenths_mile']-$baseline['tenths_mile'];
     $o=['date'=>$date,'start_minute'=>$t,'end_minute'=>$t+$duration,'job_order'=>array_column($route,'job_id'),'travel_minutes'=>$total['travel_minutes'],'extra_travel_minutes'=>$delta,'extra_tenths_mile'=>$distance,'extra_drive_cost_cents'=>(int)round($distance*$cost/10),'candidate_price_cents'=>$context['candidate']['price_cents'],'existing_visits'=>count($visits)];
     if($best===null||self::rank($o,$best)<0)$best=$o;
     break;
    }
   }
   if($best===null)$out['excluded_days'][]=['date'=>$date,'reason'=>'no_feasible_gap_or_missing_leg'];else $options[]=$best;
  }
  usort($options,[self::class,'rank']);$out['recommendations']=array_slice($options,0,3);return $out;
 }
 private static function rank(array $a,array $b):int{
  return [$a['extra_travel_minutes'],$a['extra_tenths_mile'],-$a['existing_visits'],$a['date'],$a['start_minute']]<=>[$b['extra_travel_minutes'],$b['extra_tenths_mile'],-$b['existing_visits'],$b['date'],$b['start_minute']];
 }
}
