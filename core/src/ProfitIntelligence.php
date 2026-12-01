<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class ProfitIntelligence {
 public const EXTRAS=['oven','refrigerator','interior_windows','inside_cabinets','bed_linen','baseboards'];
 public const FREQUENCIES=['onetime','monthly','biweekly','weekly'];
 public static function exact(array $a,array $keys):void{$k=array_keys($a);sort($k);sort($keys);if($k!==$keys)throw new InvalidArgumentException();}
 public static function object(mixed $v,array $keys):array{if(!is_object($v))throw new InvalidArgumentException();$a=(array)$v;self::exact($a,$keys);return $a;}
 public static function integer(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;}
 public static function id(mixed $v):int{return self::integer($v,1,9007199254740991);}
 public static function choice(mixed $v,array $allowed):string{if(!is_string($v)||!in_array($v,$allowed,true))throw new InvalidArgumentException();return $v;}
 private static function ceildiv(int $a,int $b):int{if($a<0||$b<=0)throw new InvalidArgumentException();return intdiv($a+$b-1,$b);}
 public static function policy(mixed $v):array{
  $keys=['hourly_cents','burden_bps','materials_cents','mile_cents','overhead_cents','contingency_bps','fee_bps','fee_fixed_cents','margin_bps','minimum_cents','discount_bps','extras'];
  $a=self::object($v,$keys);$out=[];
  foreach(['hourly_cents'=>[100,100000],'burden_bps'=>[0,10000],'materials_cents'=>[0,1000000],'mile_cents'=>[0,10000],
    'overhead_cents'=>[0,1000000],'contingency_bps'=>[0,5000],'fee_bps'=>[0,1000],'fee_fixed_cents'=>[0,10000],
    'margin_bps'=>[0,7000],'minimum_cents'=>[100,10000000]] as $k=>[$min,$max])$out[$k]=self::integer($a[$k],$min,$max);
  if($out['fee_bps']+$out['margin_bps']>=10000)throw new InvalidArgumentException();
  $d=self::object($a['discount_bps'],self::FREQUENCIES);
  foreach(self::FREQUENCIES as $f)$out['discount_bps'][$f]=self::integer($d[$f],0,$f==='onetime'?0:3000);
  $e=self::object($a['extras'],self::EXTRAS);
  foreach(self::EXTRAS as $key){$x=self::object($e[$key],['price_cents','person_minutes','materials_cents']);$out['extras'][$key]=[
   'price_cents'=>self::integer($x['price_cents'],0,1000000),'person_minutes'=>self::integer($x['person_minutes'],0,600),'materials_cents'=>self::integer($x['materials_cents'],0,1000000)];}
  return $out;
 }
 public static function quantities(mixed $v):array{
  if(!is_object($v))throw new InvalidArgumentException();$a=(array)$v;if(array_diff(array_keys($a),self::EXTRAS))throw new InvalidArgumentException();
  $out=[];foreach(self::EXTRAS as $key)$out[$key]=self::integer(array_key_exists($key,$a)?$a[$key]:0,0,10);return $out;
 }
 public static function inputs(array $a):array{
  self::exact($a,['property_id','property_revision','policy_version','service','frequency','city','crew','travel_minutes','distance_hundredths','extras','proposed_cents']);
  return ['property_id'=>self::id($a['property_id']),'property_revision'=>self::integer($a['property_revision'],1,1000000),
   'policy_version'=>self::integer($a['policy_version'],1,1000000),'service'=>self::choice($a['service'],['residential','deep','move','commercial']),
   'frequency'=>self::choice($a['frequency'],self::FREQUENCIES),'city'=>self::choice($a['city'],['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem','Other']),
   'crew'=>self::integer($a['crew'],1,12),'travel_minutes'=>self::integer($a['travel_minutes'],0,480),
   'distance_hundredths'=>self::integer($a['distance_hundredths'],0,100000),'extras'=>self::quantities($a['extras']),
   'proposed_cents'=>$a['proposed_cents']===null?null:self::integer($a['proposed_cents'],0,2000000000)];
 }
 private static function bps(int $amount,int $price):?int{if($price<=0)return null;$n=$amount*10000;return $n>=0?intdiv($n,$price):-self::ceildiv(-$n,$price);}
 private static function fee(int $price,array $p):int{return self::ceildiv($price*$p['fee_bps'],10000)+$p['fee_fixed_cents'];}
 private static function passes(int $price,int $cost,array $p):bool{
  return $price>0&&($price-$cost-self::fee($price,$p))*10000 >= $price*$p['margin_bps'];
 }
 private static function floor(int $cost,array $p):int{
  // Exact minimum accounting for independently rounded-up processing fees.
  $start=max($p['minimum_cents'],self::ceildiv(($cost+$p['fee_fixed_cents'])*10000,10000-$p['margin_bps']-$p['fee_bps']));
  for($i=0;$i<=10;$i++){if(self::passes($start+$i,$cost,$p))return $start+$i;}
  throw new \RuntimeException('Price floor not found');
 }
 public static function calculate(array $p,array $in,array $home):array{
  // Reuse the canonical v1 room labor and undiscounted price. Never edit v1.
  $rooms=[];foreach($home['rooms'] as $i=>$r)$rooms[]=(object)['id'=>$r['key'],'type'=>$r['type'],'size'=>$r['size'],'heavy'=>$r['heavy'],'position'=>$i];
  $base=Estimate::calculate(['rooms'=>$rooms,'service'=>$in['service'],'frequency'=>'onetime','city'=>$in['city'],'version'=>1]);
  $scaled=(int)round($base['laborMin']*10000);if(abs($scaled/10000-$base['laborMin'])>0.000000001)throw new \RuntimeException('Unsupported v1 precision');
  $person=self::ceildiv($scaled,10000);$extrasPrice=0;$extrasMaterials=0;$extrasMinutes=0;
  foreach(self::EXTRAS as $key){$n=$in['extras'][$key];$x=$p['extras'][$key];$extrasPrice+=$n*$x['price_cents'];$extrasMaterials+=$n*$x['materials_cents'];$extrasMinutes+=$n*$x['person_minutes'];}
  $person+=$extrasMinutes;$onsite=self::ceildiv($person,$in['crew']);$paid=$in['crew']*($onsite+$in['travel_minutes']);
  $wage=self::ceildiv($paid*$p['hourly_cents'],60);$burden=self::ceildiv($wage*$p['burden_bps'],10000);
  $materials=$p['materials_cents']+$extrasMaterials;$travel=self::ceildiv($in['distance_hundredths']*$p['mile_cents'],100);
  $direct=$wage+$burden+$materials+$travel;$contingency=self::ceildiv($direct*$p['contingency_bps'],10000);
  $variable=$direct+$contingency;$fixed=$variable+$p['overhead_cents'];
  $floor=self::floor($fixed,$p);$baseCents=$base['price']*100;$discount=intdiv($baseCents*$p['discount_bps'][$in['frequency']],10000);
  // Discount only the base room price, never extras; preserve v1 minimum base.
  $catalog=max(12000,$baseCents-$discount)+$extrasPrice;
  $recommended=max($catalog,$floor);
  while(!self::passes($recommended,$fixed,$p))$recommended++;
  $price=$in['proposed_cents']??$recommended;
  $fee=self::fee($price,$p);$contribution=$price-$variable-$fee;$profit=$contribution-$p['overhead_cents'];
  $contributionBps=self::bps($contribution,$price);
  $marginBps=self::bps($profit,$price);
  // Exact integer decision, not the displayed rounded margin.
  $eligible=$price>=$p['minimum_cents']&&self::passes($price,$fixed,$p)&&$in['city']!=='Other';
  return ['currency'=>'USD','base_price_cents'=>$baseCents,'discount_cents'=>$baseCents-max(12000,$baseCents-$discount),
   'extras_price_cents'=>$extrasPrice,'catalog_price_cents'=>$catalog,'person_minutes'=>$person,'onsite_minutes'=>$onsite,'paid_person_minutes'=>$paid,
   'wages_cents'=>$wage,'burden_cents'=>$burden,'materials_cents'=>$materials,'travel_cents'=>$travel,'contingency_cents'=>$contingency,
   'overhead_cents'=>$p['overhead_cents'],'processing_fee_cents'=>$fee,'variable_cost_cents'=>$variable+$fee,'total_cost_cents'=>$fixed+$fee,
   'contribution_cents'=>$contribution,'profit_cents'=>$profit,'contribution_bps'=>$contributionBps,'margin_bps'=>$marginBps,
   'target_bps'=>$p['margin_bps'],'minimum_price_cents'=>$floor,'recommended_price_cents'=>$recommended,'proposed_price_cents'=>$price,
   'decision'=>$eligible?'eligible_for_review':'requires_revision','booking_authorized'=>false];
 }
}
