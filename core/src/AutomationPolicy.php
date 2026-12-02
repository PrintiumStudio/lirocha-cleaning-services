<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
use stdClass;
final class AutomationPolicy {
 public const METRICS=[
  'quality-inspector'=>['rework_bps','open_corrections','overdue_corrections','average_score_bps'],
  'finance-analyst'=>['margin_bps','profit_cents','overdue_receivable_cents','overdue_payable_cents'],
  'inventory-manager'=>['low_stock_count','pending_requests','open_orders_count'],
  'academy-coach'=>['expiring_certificates','practical_pending','recommendation_count']
 ];
 public static function object(mixed $v):array{if(!$v instanceof stdClass)throw new InvalidArgumentException();return (array)$v;}
 public static function canonical(mixed $v):mixed{
  if($v instanceof stdClass){$a=(array)$v;ksort($a,SORT_STRING);foreach($a as &$x)$x=self::canonical($x);return (object)$a;}
  if(is_array($v)){if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as &$x)$x=self::canonical($x);return $v;}
  return $v;
 }
 public static function json(mixed $v):string{return json_encode(self::canonical($v),JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION|JSON_UNESCAPED_SLASHES);}
 public static function hash(mixed $v):string{return hash('sha256',self::json($v));}
 public static function digest(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v))throw new InvalidArgumentException();return $v;}
 public static function name(mixed $v):string{if(!is_string($v)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,59}$/D',$v))throw new InvalidArgumentException();return $v;}
 public static function confirm(array $a):void{if(($a['confirmed']??null)!==true)throw new InvalidArgumentException();}
 public static function config(array $a,SkillRegistry $registry):array{
  FinanceLedger::exact($a,['skill','metric','operator','threshold','params']);$skill=$registry->business($a['skill'])['id'];
  if(!in_array($a['metric'],self::METRICS[$skill]??[],true))throw new InvalidArgumentException();
  $op=InventoryLedger::choice($a['operator'],['gte','gt','lte','lt','eq']);
  $threshold=InventoryLedger::number($a['threshold'],-1000000000000,1000000000000);
  $p=self::object($a['params']);
  // Rules store only non-identifying, strictly bounded report parameters.
  if($skill==='quality-inspector'){FinanceLedger::exact($p,['days']);if(!in_array($p['days'],[30,90],true))throw new InvalidArgumentException();}
  elseif($skill==='finance-analyst'){FinanceLedger::exact($p,['from','through']);$from=FinanceLedger::date($p['from']);$to=FinanceLedger::date($p['through']);if($from>$to||$from<FinanceLedger::shift($to,-365))throw new InvalidArgumentException();}
  else FinanceLedger::exact($p,[]);
  return ['skill'=>$skill,'metric'=>$a['metric'],'operator'=>$op,'threshold'=>$threshold,'params'=>(object)$p];
 }
 public static function matches(array $config,array $summary):?bool{
  $value=$summary['metrics'][$config['metric']]??null;if(($summary['partial']??true)||!is_int($value))return null;
  $t=$config['threshold'];return match($config['operator']){'gte'=>$value>=$t,'gt'=>$value>$t,'lte'=>$value<=$t,'lt'=>$value<$t,'eq'=>$value===$t};
 }
 public static function childKey(string $parent,int $id):string{
  $h=hash('sha256','automation-rule:'.$parent.':'.$id);return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
 }
}
