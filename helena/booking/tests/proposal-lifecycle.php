<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\BK;
$s=bookings();$e=bookEngine($s);$a=actor(67);$b=actor(68);$sale=sold($a,$b);$sp=spec();$rid=requestBooking($e,$a,$sale,$sp);$res=setupResource($e,$a,$sp['date'],1,69);$c=candidate($res);
$r=previewBooking($e,$a,$rid,$c);ck(count($r['options'])===1,'eligible synthetic option');$p=saveBooking($e,$a,$b,$rid,$c,$r['options'][0]['sha256']);
deny(fn()=>$e->respond($a,BK::json(bq($rid,'booking review',['proposal'=>$p['proposal'],'decision'=>'approve','sha256'=>$p['sha256']]))),'booking_reviewer');
reviewBooking($e,$b,$rid,$p,'inspect','proposed');reviewBooking($e,$b,$rid,$p);
$r=br($e,actor(69,'staff'),bq($rid,'booking status',['mode'=>'status','proposal'=>$p['proposal']]),'status');ck($r['data']['state']==='reviewed'&&$r['data']['current']&&!isset($r['data']['price_cents']),'assigned staff status only');
deny(fn()=>$e->respond(actor(70,'staff'),BK::json(bq($rid,'booking status',['mode'=>'status','proposal'=>$p['proposal']]))),'booking_not_found');
$sp2=spec(3,600);calendar($e,$a,$res,$sp2['date']);
$r=br($e,$a,bq($rid,'reschedule',['mode'=>'preview','proposal'=>$p['proposal'],'spec'=>$sp2,'candidates'=>[$c]]),'options');ck(count($r['data']['options'])===1,'replacement preview');
$v=['mode'=>'save','proposal'=>$p['proposal'],'spec'=>$sp2,'candidate'=>$c,'sha256'=>str_repeat('0',64),'reviewer'=>$b->id];
deny(fn()=>$e->respond($a,BK::json(bq($rid,'reschedule',$v))),'booking_stale');
ck($s->q('SELECT state FROM booking.booking_proposals WHERE id=?',[$p['proposal']])->fetchColumn()==='reviewed','failed replacement preserves old');
$v['sha256']=$r['data']['options'][0]['sha256'];$p2=br($e,$a,bq($rid,'reschedule',$v),'proposed')['data'];
ck($s->q('SELECT state FROM booking.booking_proposals WHERE id=?',[$p['proposal']])->fetchColumn()==='superseded','atomic supersede');
reviewBooking($e,$b,$rid,$p2);reviewBooking($e,$b,$rid,$p2,'revoke','rejected');
$r=br($e,$a,bq($rid,'booking status',['mode'=>'status','proposal'=>$p2['proposal']]),'status');ck($r['data']['state']==='revoked'&&!$r['data']['current'],'revocation suppression');
$r=br($e,$a,bq(null,'booking status',['mode'=>'metrics','window'=>['from'=>gmdate('Y-m-d\TH:i:s\Z',time()-86400),'until'=>gmdate('Y-m-d\TH:i:s\Z',time()+86400),'as_of'=>$s->now()]]),'metrics');ck($r['data']['metrics']['requests']===1&&$r['data']['metrics']['revoked']===1,'cohort current state');
echo "Proposal save, independent review, staff redaction, atomic reschedule rollback, revocation and metrics: PASS\n";

