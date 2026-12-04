<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\{Actor,Denied};
final class MetricsEngine{
 public static function window(array $v,string $now):array{
  $v=SL::exact($v,['from','until','as_of']);
  foreach($v as $t)SL::date($t);
  if($v['from']>=$v['until']||strtotime($v['until'])-strtotime($v['from'])>90*86400||$v['as_of']>$now||$v['as_of']<$v['from'])throw new Denied('sales_metrics_window');return $v;
 }
 public static function report(SalesStore $s,Actor $a,array $v,string $now):array{
  if($a->role!=='owner')throw new Denied('sales_forbidden');$v=self::window($v,$now);
  $r=$s->q("WITH cohort AS (SELECT id FROM sales.sales_opportunities WHERE owner_id=? AND created_at>=? AND created_at<? AND created_at<=?), flags AS (SELECT c.id,EXISTS(SELECT 1 FROM sales.sales_events e WHERE e.opportunity_id=c.id AND e.state='qualified' AND e.created_at<=?) AS qualified,EXISTS(SELECT 1 FROM sales.sales_events e WHERE e.opportunity_id=c.id AND e.state='proposal_review' AND e.created_at<=?) AS proposed,o.outcome,o.value_cents FROM cohort c LEFT JOIN sales.sales_outcomes o ON o.opportunity_id=c.id AND o.created_at<=?) SELECT count(*) AS opportunities,count(*) FILTER(WHERE qualified) AS qualified,count(*) FILTER(WHERE proposed) AS proposed,count(*) FILTER(WHERE outcome='won') AS won,count(*) FILTER(WHERE outcome='lost') AS lost,COALESCE(sum(value_cents) FILTER(WHERE outcome='won'),0) AS simulated_won_proposal_cents FROM flags",[$a->id,$v['from'],$v['until'],$v['as_of'],$v['as_of'],$v['as_of'],$v['as_of']])->fetch(\PDO::FETCH_ASSOC);
  $r=array_map('intval',$r);$r['qualification_bps']=$r['opportunities']?intdiv($r['qualified']*10000,$r['opportunities']):null;
  $r['conversion_bps']=$r['opportunities']?intdiv($r['won']*10000,$r['opportunities']):null;
  return ['cohort'=>$v,'metrics'=>$r,'currency'=>'USD','actual_revenue'=>false,'forecast'=>false];
 }
}
