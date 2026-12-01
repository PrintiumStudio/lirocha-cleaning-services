<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
use RuntimeException;
require_once __DIR__.'/RoutePlanner.php';

// Fixed internal host. No user-supplied URLs, fallback speed, storage or external API.
final class RoadRouting {
 public static function enabled():bool{return getenv('CORE_LAB')==='1'&&getenv('LR_ROAD_ROUTING')==='1';}
 public static function point(mixed $p):array{
  if(!is_array($p))throw new InvalidArgumentException();
  RoutePlanner::exact($p,['lat','lon']);
  $lat=$p['lat'];$lon=$p['lon'];
  if((!is_int($lat)&&!is_float($lat))||(!is_int($lon)&&!is_float($lon))||!is_finite((float)$lat)||!is_finite((float)$lon)||$lat<41.1||$lat>45.4||$lon< -73.6||$lon> -69.8)throw new InvalidArgumentException('Coordinates outside regional envelope');
  return ['lat'=>(float)$lat,'lon'=>(float)$lon];
 }
 public static function remaining(array $from,array $to):array{
  $to=self::point($to);
  $legs=self::matrix([['from'=>'HQ','to'=>1]],[['job_id'=>1]+$to],$from,2);
  return $legs[0];
 }
 public static function matrix(array $required,array $input,array $base,int $timeout=6):array{
  if($timeout<1||$timeout>6)throw new InvalidArgumentException();
  if(!self::enabled())throw new RuntimeException('Routing disabled');
  if(!array_is_list($input)||count($input)>41||count($required)>180)throw new InvalidArgumentException();
  $ids=['HQ'=>true];
  foreach($required as $edge){$ids[RoutePlanner::node($edge['from'])]=true;$ids[RoutePlanner::node($edge['to'])]=true;}
  $points=['HQ'=>self::point($base)];
  foreach($input as $p){
   if(!is_array($p))throw new InvalidArgumentException();
   RoutePlanner::exact($p,['job_id','lat','lon']);
   $id=(string)RoutePlanner::id($p['job_id']);
   if(!isset($ids[$id])||isset($points[$id]))throw new InvalidArgumentException('Unknown or duplicate job');
   $points[$id]=self::point(['lat'=>$p['lat'],'lon'=>$p['lon']]);
  }
  if(count($points)!==count($ids))throw new InvalidArgumentException('Every required job needs operator-confirmed coordinates');
  $index=[];$coords=[];foreach($points as $id=>$p){$index[$id]=count($coords);$coords[]=sprintf('%.6F,%.6F',$p['lon'],$p['lat']);}
  $n=count($coords);
  if($n<2||$n>42)throw new InvalidArgumentException();
  $url='http://routing:5000/table/v1/driving/'.implode(';',$coords).'?annotations=duration,distance&radiuses='.implode(';',array_fill(0,$n,'100')).'&generate_hints=false';
  $ctx=stream_context_create(['http'=>['method'=>'GET','timeout'=>$timeout,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0,'header'=>"Accept: application/json\r\nConnection: close"]]);
  $stream=@fopen($url,'rb',false,$ctx);
  if($stream===false)throw new RuntimeException('Routing unavailable');
  try{$meta=stream_get_meta_data($stream);$raw=stream_get_contents($stream,1048577);}finally{fclose($stream);}
  if(!is_string($raw)||strlen($raw)>1048576||!preg_match('~^HTTP/\S+ 200\b~',$meta['wrapper_data'][0]??''))throw new RuntimeException('Routing unavailable or no road match');
  try{$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new RuntimeException('Invalid routing response');}
  if(!is_array($data)||($data['code']??null)!=='Ok')throw new RuntimeException('Routing unavailable');
  foreach(['sources','destinations'] as $key){
   if(!is_array($data[$key]??null)||count($data[$key])!==$n)throw new RuntimeException('Invalid routing waypoints');
   foreach($data[$key] as $w){$d=$w['distance']??null;if((!is_int($d)&&!is_float($d))||!is_finite((float)$d)||$d<0||$d>100.01)throw new RuntimeException('Road snap beyond limit');}
  }
  foreach(['durations','distances'] as $key){
   if(!is_array($data[$key]??null)||count($data[$key])!==$n)throw new RuntimeException('Invalid routing matrix');
   foreach($data[$key] as $row)if(!is_array($row)||count($row)!==$n)throw new RuntimeException('Invalid routing matrix');
  }
  $legs=[];
  foreach($required as $edge){
   $i=$index[$edge['from']];$j=$index[$edge['to']];
   $seconds=$data['durations'][$i][$j]??null;$meters=$data['distances'][$i][$j]??null;
   if($seconds===null||$meters===null)throw new RuntimeException('No directed route');
   $legs[]=$edge+RoutePlanner::roadUnits($seconds,$meters);
  }
  return $legs;
 }
}
