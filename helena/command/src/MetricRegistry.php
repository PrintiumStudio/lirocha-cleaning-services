<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class MetricRegistry{
 const FIELDS=['sales'=>['opportunities','qualified','proposed','won','lost','simulated_won_proposal_cents','qualification_bps','conversion_bps'],'booking'=>['requests','proposed','reviewed','rejected','revoked','cancelled','superseded','expired','unplanned','simulated_occupied_minutes','reviewed_bps'],'finance'=>['revenue_cents','expenses_cents','profit_cents','margin_bps','overdue_receivable_cents','overdue_payable_cents'],'quality'=>['inspections','finalized','rework_count','open_corrections','overdue_corrections','rework_bps','average_score_bps'],'inventory'=>['low_stock_count','pending_requests','open_orders_count','inventory_value_cents','expired_value_cents'],'academy'=>['courses','valid_certificates','expiring_certificates','practical_pending','recommendation_count'],'enterprise'=>['tickets','known_sla','response_breaches','resolution_breaches','unknown_sla']];
 static function unit(string $k):string{return str_ends_with($k,'_cents')?'USD_cents':(str_ends_with($k,'_bps')?'bps':(str_ends_with($k,'_minutes')?'minutes':'count'));}
 static function floorRatio(int $n,int $d):?int{return $d===0?null:intdiv($n*10000,$d);}
 static function nearest(int $n,int $d):?int{return $d<=0?null:($n<0?-1:1)*intdiv(abs($n)*10000+intdiv($d,2),$d);}
 static function validate(string $d,array $m):array{
  $m=CM::exact($m,self::FIELDS[$d]??throw new Denied('command_invalid'));foreach($m as $k=>$v){$u=self::unit($k);if($u==='bps'&&$v===null)continue;CM::n($v,$k==='profit_cents'?-2000000000000:($k==='margin_bps'?-2000000000:0),match($u){'USD_cents'=>2000000000000,'bps'=>10000,'minutes'=>10000000,default=>1000});}
  if($d==='sales'&&($m['qualified']>$m['opportunities']||$m['proposed']>$m['qualified']||$m['won']>$m['proposed']||$m['won']+$m['lost']>$m['opportunities']||$m['qualification_bps']!==self::floorRatio($m['qualified'],$m['opportunities'])||$m['conversion_bps']!==self::floorRatio($m['won'],$m['opportunities'])))throw new Denied('command_metric');
  if($d==='booking'&&(array_sum(array_intersect_key($m,array_flip(['proposed','reviewed','rejected','revoked','cancelled','superseded','expired','unplanned'])))!==$m['requests']||$m['reviewed_bps']!==self::floorRatio($m['reviewed'],$m['requests'])))throw new Denied('command_metric');
  if($d==='finance'&&($m['profit_cents']!==$m['revenue_cents']-$m['expenses_cents']||$m['margin_bps']!==self::nearest($m['profit_cents'],$m['revenue_cents'])))throw new Denied('command_metric');
  if($d==='quality'&&($m['finalized']>$m['inspections']||$m['rework_count']>$m['finalized']||$m['overdue_corrections']>$m['open_corrections']||$m['rework_bps']!==self::nearest($m['rework_count'],$m['finalized'])||($m['average_score_bps']===null)!==($m['finalized']===0)))throw new Denied('command_metric');
  if($d==='enterprise'&&($m['known_sla']+$m['unknown_sla']!==$m['tickets']||$m['response_breaches']>$m['known_sla']||$m['resolution_breaches']>$m['known_sla']))throw new Denied('command_metric');return $m;
 }
 static function denominator(string $k,array $m):?int{return match($k){'qualification_bps','conversion_bps'=>$m['opportunities'],'reviewed_bps'=>$m['requests'],'margin_bps'=>$m['revenue_cents'],'rework_bps','average_score_bps'=>$m['finalized'],default=>null};}
}
