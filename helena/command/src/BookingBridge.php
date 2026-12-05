<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/MetricRegistry.php';
require_once __DIR__.'/../../booking/src/BookingStore.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\${mod}\{BookingStore,MetricsEngine};
use PDO;
final class BookingBridge{static function report(PDO $db,Actor $a,array $w,string $now):array{$s=new BookingStore($db);$n=(int)$s->q('SELECT count(*) FROM booking.booking_requests WHERE owner_id=? AND created_at>=? AND created_at<? AND created_at<=?',[$a->id,$w['from'],$w['until'],$w['as_of']])->fetchColumn();if($n>1000)throw new Denied('command_limit');$r=MetricsEngine::report($s,$a,$w,$now);if($r['actual_revenue']!==false||$r['actual_productivity']!==false||$r['cohort']!==$w)throw new Denied('command_source');return MetricRegistry::validate('booking',$r['metrics']);}}
