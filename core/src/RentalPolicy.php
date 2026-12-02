<?php
declare(strict_types=1);
namespace LiRocha\Core;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
final class RentalPolicy {
 public const LINENS=['sheets','pillowcases','bath_towels','hand_towels','bath_mats'];
 public const CHANNELS=['airbnb','vrbo','booking','direct','other'];
 public static function id(mixed $v):int{return FinanceLedger::id($v);}
 public static function number(mixed $v,int $min,int $max):int{return InventoryLedger::number($v,$min,$max);}
 public static function object(mixed $v,array $keys):array{$a=AutomationPolicy::object($v);FinanceLedger::exact($a,$keys);return $a;}
 public static function confirmed(array $a):void{AutomationPolicy::confirm($a);}
 public static function profile(mixed $v):array{
  $a=self::object($v,['home_revision','checkin_minute','checkout_minute','cleaning_minutes','buffer_minutes','linen_required']);
  $r=self::object($a['linen_required'],self::LINENS);foreach($r as $k=>$n)$r[$k]=self::number($n,0,999);
  return ['home_revision'=>self::number($a['home_revision'],1,1000000),'checkin_minute'=>self::number($a['checkin_minute'],0,1439),'checkout_minute'=>self::number($a['checkout_minute'],0,1439),'cleaning_minutes'=>self::number($a['cleaning_minutes'],15,720),'buffer_minutes'=>self::number($a['buffer_minutes'],0,240),'linen_required'=>$r];
 }
 public static function instant(mixed $v):DateTimeImmutable{
  $a=self::object($v,['date','minute']);$day=BookingPlanner::day($a['date']);
  if($day->format('Y-m-d')<'2020-01-01'||$day->format('Y-m-d')>'2099-12-31')throw new InvalidArgumentException();
  return BookingPlanner::local($a['date'],self::number($a['minute'],0,1439));
 }
 public static function stamp(DateTimeImmutable $d):string{return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');}
 public static function dbstamp(string $d):string{return self::stamp(new DateTimeImmutable($d));}
 public static function wall(string $d):array{$v=(new DateTimeImmutable($d))->setTimezone(new DateTimeZone(BookingPlanner::ZONE));return ['date'=>$v->format('Y-m-d'),'minute'=>(int)$v->format('H')*60+(int)$v->format('i')];}
 public static function stay(mixed $a,mixed $b):array{
  $start=self::instant($a);$end=self::instant($b);
  $days=(int)BookingPlanner::day($start->format('Y-m-d'))->diff(BookingPlanner::day($end->format('Y-m-d')))->format('%r%a');
  if($end<=$start||$days>365)throw new InvalidArgumentException();
  return ['arrival_at'=>self::stamp($start),'departure_at'=>self::stamp($end)];
 }
 public static function linens(mixed $v):array{
  $a=self::object($v,self::LINENS);foreach($a as $cat=>$row){$b=self::object($row,['clean','dirty','damaged','missing']);foreach($b as $k=>$n)$b[$k]=self::number($n,0,999);$a[$cat]=$b;}return $a;
 }
 public static function linenResult(array $required,?array $counts):array{
  $out=[];$ok=$counts!==null;foreach(self::LINENS as $cat){$v=$counts[$cat]??null;$short=$v===null?$required[$cat]:max(0,$required[$cat]-$v['clean']);$out[$cat]=['required'=>$required[$cat],'counts'=>$v,'shortage'=>$short];if($v===null||$short>0||$v['missing']>0||$v['damaged']>0)$ok=false;}
  return ['complete'=>$ok,'categories'=>$out,'stock_modified'=>false];
 }
 public static function hash(mixed $v):string{return AutomationPolicy::hash($v);}
}
