<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/LifecyclePolicy.php';
use Synmeron\Helena\{Actor,Denied};
final class MetricsEngine{
 public static function input(array $v):array{$v=BK::exact($v,['from','until','as_of']);foreach($v as $d)BK::instant($d);if($v['from']>=$v['until']||$v['as_of']<$v['from']||strtotime($v['until'])-strtotime($v['from'])>90*86400)throw new Denied('booking_metrics');return $v;}
 public static function report(BookingStore $s,Actor $a,array $v,string $now):array{
  BK::owner($a);$v=self::input($v);if($v['as_of']>$now)throw new Denied('booking_metrics');
  $rows=$s->q("SELECT r.id,p.id AS proposal,p.expires_at,e.state FROM booking.booking_requests r LEFT JOIN LATERAL (SELECT id,expires_at FROM booking.booking_proposals WHERE request_id=r.id AND created_at<=CAST(? AS timestamptz) ORDER BY version DESC LIMIT 1) p ON true LEFT JOIN LATERAL (SELECT state FROM booking.booking_events WHERE proposal_id=p.id AND created_at<=CAST(? AS timestamptz) ORDER BY seq DESC LIMIT 1) e ON true WHERE r.owner_id=? AND r.created_at>=CAST(? AS timestamptz) AND r.created_at<CAST(? AS timestamptz) AND r.created_at<=CAST(? AS timestamptz)",[$v['as_of'],$v['as_of'],$a->id,$v['from'],$v['until'],$v['as_of']])->fetchAll(\PDO::FETCH_ASSOC);
  $out=['requests'=>count($rows),'proposed'=>0,'reviewed'=>0,'rejected'=>0,'revoked'=>0,'cancelled'=>0,'superseded'=>0,'expired'=>0,'unplanned'=>0,'simulated_occupied_minutes'=>0];
  foreach($rows as $r){$state=$r['state']??'unplanned';if(in_array($state,LifecyclePolicy::ACTIVE,true)&&strtotime($r['expires_at'])<=strtotime($v['as_of']))$state='expired';$out[$state]++;if(in_array($state,LifecyclePolicy::ACTIVE,true))$out['simulated_occupied_minutes']+=(int)$s->q('SELECT COALESCE(sum(EXTRACT(EPOCH FROM (occupied_until-occupied_from))/60),0) FROM booking.booking_slots WHERE proposal_id=?',[$r['proposal']])->fetchColumn();}
  $out['reviewed_bps']=$out['requests']?intdiv($out['reviewed']*10000,$out['requests']):null;return ['cohort'=>$v,'metrics'=>$out,'actual_productivity'=>false,'actual_revenue'=>false];
 }
}
