<?php
declare(strict_types=1);
namespace LiRocha\Core;
require_once __DIR__.'/RoadRouting.php';

final class SmartETA {
 public static function unavailable():array{
  return ['eta_minutes'=>null,'eta_arrival_at'=>null,'eta_road_miles'=>null,'eta_source'=>null,'eta_valid_for_seconds'=>0,'eta_traffic_live'=>false];
 }
 // Only an already authorized tracking snapshot may reach this method.
 // No location history, external API, cache, destination disclosure or guessed speed.
 public static function estimate(array $session):array{
  $empty=self::unavailable();$now=time();
  if(!RoadRouting::enabled()||($session['status']??null)!=='en_route')return $empty;
  $fix=strtotime((string)($session['fix_at']??''));
  $end=strtotime((string)($session['ends_at']??''));
  $accuracy=$session['accuracy']??null;
  if($fix===false||$end===false||$fix>$now+5||$fix<=$now-60||$end<=$now||!is_numeric($accuracy)||!is_finite((float)$accuracy)||(float)$accuracy<0||(float)$accuracy>100)return $empty;
  foreach(['lat','lon','dest_lat','dest_lon'] as $key)if(!isset($session[$key])||!is_numeric($session[$key])||!is_finite((float)$session[$key]))return $empty;
  try{
   $leg=RoadRouting::remaining(['lat'=>(float)$session['lat'],'lon'=>(float)$session['lon']],['lat'=>(float)$session['dest_lat'],'lon'=>(float)$session['dest_lon']]);
  }catch(\InvalidArgumentException|\RuntimeException){return $empty;}
  $now=time();$valid=min(10,$fix+60-$now,$end-$now);
  if($valid<=0)return $empty;
  // Even a zero-distance snapped route is not proof of arrival.
  $minutes=max(1,$leg['minutes']);
  return ['eta_minutes'=>$minutes,'eta_arrival_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+60*$minutes),'eta_road_miles'=>$leg['tenths_mile']/10,'eta_source'=>'local_osrm_car_profile','eta_valid_for_seconds'=>$valid,'eta_traffic_live'=>false];
 }
}
