<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/MetricRegistry.php';
require_once __DIR__.'/../../booking/src/BookingStore.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Booking\{BookingStore,MetricsEngine};
use PDO;
final class BookingBridge{static function report(PDO $db,Actor $a,array $w,string $now):array{$s=new BookingStore($db);$n=(int)$s->q('SELECT count(*) FROM booking.booking_requests WHERE owner_id=? AND created_at>=? AND created_at<? AND created_at<=?',[$a->id,$w['from'],$w['until'],$w['as_of']])->fetchColumn();if($n>1000)throw new Denied('command_limit');$args=[$a->id,$w['from'],$w['until'],$w['as_of']];$join=' FROM booking.booking_proposals p JOIN booking.booking_requests r ON r.id=p.request_id WHERE r.owner_id=? AND r.created_at>=? AND r.created_at<? AND r.created_at<=?';if((int)$s->q('SELECT count(*)'.$join,$args)->fetchColumn()>5000||(int)$s->q('SELECT count(*) FROM booking.booking_events e JOIN booking.booking_proposals p ON p.id=e.proposal_id JOIN booking.booking_requests r ON r.id=p.request_id WHERE r.owner_id=? AND r.created_at>=? AND r.created_at<? AND r.created_at<=?',$args)->fetchColumn()>100000||(int)$s->q('SELECT count(*) FROM booking.booking_slots s JOIN booking.booking_proposals p ON p.id=s.proposal_id JOIN booking.booking_requests r ON r.id=p.request_id WHERE r.owner_id=? AND r.created_at>=? AND r.created_at<? AND r.created_at<=?',$args)->fetchColumn()>60000)throw new Denied('command_limit');$r=MetricsEngine::report($s,$a,$w,$now);if($r['actual_revenue']!==false||$r['actual_productivity']!==false||$r['cohort']!==$w)throw new Denied('command_source');return MetricRegistry::validate('booking',$r['metrics']);}}
