<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/MetricRegistry.php';
require_once __DIR__.'/../../sales/src/SalesStore.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Sales\{SalesStore,MetricsEngine};
use PDO;
final class SalesBridge{static function report(PDO $db,Actor $a,array $w,string $now):array{$s=new SalesStore($db);$n=(int)$s->q('SELECT count(*) FROM sales.sales_opportunities WHERE owner_id=? AND created_at>=? AND created_at<? AND created_at<=?',[$a->id,$w['from'],$w['until'],$w['as_of']])->fetchColumn();if($n>1000)throw new Denied('command_limit');$events=(int)$s->q('SELECT count(*) FROM sales.sales_events e JOIN sales.sales_opportunities o ON o.id=e.opportunity_id WHERE o.owner_id=? AND o.created_at>=? AND o.created_at<? AND o.created_at<=?',[$a->id,$w['from'],$w['until'],$w['as_of']])->fetchColumn();if($events>20000)throw new Denied('command_limit');$r=MetricsEngine::report($s,$a,$w,$now);if($r['actual_revenue']!==false||$r['cohort']!==$w)throw new Denied('command_source');return MetricRegistry::validate('sales',$r['metrics']);}}
