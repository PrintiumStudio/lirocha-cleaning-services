<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
use RuntimeException;
final class Estimate {
 private static function config():array{
  $raw=file_get_contents(__DIR__.'/../estimator-config.json');
  if($raw===false)throw new RuntimeException('Missing canonical config');
  return json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 }
 private static function percent(float|int $n):int{return (int)round($n*100);}
 private static function rounded(int $n,int $d):int{return intdiv($n+intdiv($d,2),$d);}
 public static function calculate(array $input):array{
  $c=self::config();$allowed=['rooms','service','frequency','city','version','estimated_price'];
  if(array_diff(array_keys($input),$allowed)||($input['version']??null)!==$c['version']||!is_string($input['service']??null)||!array_key_exists($input['service'],$c['SERVICE_MULT'])||!is_string($input['frequency']??null)||!array_key_exists($input['frequency'],$c['FREQ_MULT'])||!is_string($input['city']??null)||!in_array($input['city'],$c['CITIES'],true)||!is_array($input['rooms']??null)||!array_is_list($input['rooms'])||count($input['rooms'])>$c['MAX_ROOMS'])throw new InvalidArgumentException('Invalid estimate');
  $defs=array_column($c['ROOMS'],null,'type');$groups=[];$ids=[];$base=0;
  foreach($input['rooms'] as $i=>$r){
   if(!is_object($r))throw new InvalidArgumentException('Invalid room');
   $r=(array)$r;$keys=array_keys($r);sort($keys);
   if($keys!==['heavy','id','position','size','type']||!is_int($r['id'])||$r['id']<1||$r['id']>2147483647||isset($ids[$r['id']])||!is_string($r['type'])||!isset($defs[$r['type']])||!is_string($r['size'])||!isset($c['SIZE_MULT'][$r['size']])||!is_bool($r['heavy'])||$r['position']!==$i)throw new InvalidArgumentException('Invalid room');
   $ids[$r['id']]=true;
   $units=$defs[$r['type']]['minM']*self::percent($c['SIZE_MULT'][$r['size']])*($r['heavy']?self::percent($c['HEAVY_MULT']):100);
   $base+=$units;$key=$r['type'].'|'.$r['size'].'|'.($r['heavy']?'true':'false');
   if(!isset($groups[$key]))$groups[$key]=['room'=>$r,'count'=>0,'units'=>0];
   $groups[$key]['count']++;$groups[$key]['units']+=$units;
  }
  $rate=self::percent($c['RATE_PER_MIN']);$labor=$base*self::percent($c['SERVICE_MULT'][$input['service']]);$beforeDiscount=$labor*$rate;$frequency=self::percent($c['FREQ_MULT'][$input['frequency']]);
  $price=max($c['MIN_PRICE'],self::rounded($beforeDiscount*$frequency,10000000000));
  if(array_key_exists('estimated_price',$input)&&(!is_int($input['estimated_price'])||$input['estimated_price']!==$price))throw new InvalidArgumentException('Price mismatch');
  $roundedMinutes=self::rounded($labor,1000000);
  return ['baseMin'=>$base/10000,'laborMin'=>$labor/1000000,'price'=>$price,'roundedMinutes'=>$roundedMinutes,
   'time'=>intdiv($roundedMinutes,60).'h '.($roundedMinutes%60).'m',
   'groups'=>array_values(array_map(fn($g)=>$g+['subtotal'=>self::rounded($g['units']*$rate,1000000)],$groups)),
   'adjustment'=>self::rounded(($labor-$base*100)*$rate,100000000),
   'discount'=>self::rounded($beforeDiscount*(100-$frequency),10000000000)];
 }
}
