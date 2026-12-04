<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Booking\BK;
$s=bookings();$e=bookEngine($s);$a=actor(73);$mode=$argv[1]??'main';
if($mode==='paused'){
 deny(fn()=>$e->respond($a,BK::json(bq(null,'availability',['mode'=>'resource','resource'=>uid(),'code'=>'FIXTURE-1']))),'paused');
 br($e,actor(1,'viewer'),bq(null,'cannot breathe'),'emergency_911');
 if(isset($argv[2],$argv[3]))br($e,$a,bq($argv[2],'cancel proposal',['proposal'=>$argv[3]]),'cancelled');
 echo "Pause, emergency and protective cancel: PASS\n";exit;
}
if($mode==='prepare'){
 $sale=sold($a,actor(74));$sp=spec(5);$rid=requestBooking($e,$a,$sale,$sp,null,$argv[2]);$res=setupResource($e,$a,$sp['date']);$c=candidate($res);$r=previewBooking($e,$a,$rid,$c);ck(count($r['options'])===1,'race preview');
 echo BK::json(['rid'=>$rid,'candidate'=>$c,'sha256'=>$r['options'][0]['sha256']])."\n";exit;
}
if($mode==='race'){
 $v=BK::decode($argv[2]);$q=bq($v['rid'],'booking preview',['mode'=>'save','candidate'=>$v['candidate'],'sha256'=>$v['sha256'],'reviewer'=>74],['id'=>$argv[3]]);
 try{$r=$e->respond($a,BK::json($q));ck(in_array($r['code'],['proposed','replay'],true),'race safe');}catch(Denied $x){ck($x->reason==='booking_conflict','concurrent conflicting save denied');}exit;
}
if($mode==='race-check'){
 ck((int)$s->q('SELECT count(*) FROM booking.booking_proposals WHERE request_id=?',[$argv[2]])->fetchColumn()===1,'one proposal');
 ck((int)$s->q('SELECT count(*) FROM booking.booking_slots s JOIN booking.booking_proposals p ON p.id=s.proposal_id WHERE p.request_id=?',[$argv[2]])->fetchColumn()===1,'one slot');
 echo "Concurrent conflicting saves: PASS\n";exit;
}
if($mode==='peer-absent'){ck((int)$s->q('SELECT count(*) FROM booking.booking_requests WHERE id=?',[$argv[2]])->fetchColumn()===0,'peer absent');echo "Independent tenant: PASS\n";exit;}
if($mode==='sales-revoked'){
 $r=$s->q('SELECT opportunity_id,sales_proposal_id FROM booking.booking_requests WHERE owner_id=63')->fetch(PDO::FETCH_ASSOC);
 deny(fn()=>(new \Synmeron\Helena\Booking\SalesBridge(bookingDb()))->proof(63,$r['opportunity_id'],$r['sales_proposal_id'],$s->now()),'booking_sales_stale');
 echo "Revoked upstream approval suppresses booking proof: PASS\n";exit;
}
if($mode==='expired'){
 $r=br($e,$a,bq($argv[2],'booking status',['mode'=>'status','proposal'=>$argv[3]]),'status');ck($r['data']['state']==='expired'&&!$r['data']['current'],'expiry suppressed');echo "Expiry suppression: PASS\n";exit;
}
 $q=bq(null,'availability',['mode'=>'resource','resource'=>uid(),'code'=>'FIXTURE-999']);$z=actor(75);br($e,$z,$q,'configured');br($e,$z,$q,'replay');$bad=$q;$bad['slots']['code']='FIXTURE-998';deny(fn()=>$e->respond($z,BK::json($bad)),'booking_replay_conflict');
 deny(fn()=>$e->respond(new Actor(getenv('OTHER_TENANT'),75,'owner'),BK::json($q)),'tenant_mismatch');
 foreach([[bookingDb(),'DELETE FROM booking.booking_resources'],[bookingDb(),'UPDATE booking.booking_capacity SET payload=payload'],[bookingDb(),'SELECT * FROM sales.sales_audit'],[bookingDb(),'UPDATE sales.sales_opportunities SET state=state'],[salesDb(),'SELECT * FROM booking.booking_resources']] as [$db,$sql]){
  try{$db->query($sql);throw new RuntimeException('ACL expected');}catch(PDOException $ex){ck($ex->getCode()==='42501','least privilege');}
 }
 $v=bq(null,'availability',['mode'=>'resource','resource'=>uid(),'code'=>'customer@example.invalid']);deny(fn()=>$e->respond($z,BK::json($v)),'booking_invalid');
 echo "Semantic replay, no forged data, tenant and schema isolation, no writes to Sales: PASS\n";

