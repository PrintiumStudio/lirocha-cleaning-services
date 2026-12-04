<?php
declare(strict_types=1);
require_once __DIR__.'/intake-qualification.php';
use Synmeron\Helena\Sales\{SL,CrmBridge};
 $s=sales();$e=saleEngine($s);$a=actor(41);$b=actor(42);$p=proposal($e,$a,$b);
 $v=['proposal_id'=>$p['proposal'],'outcome'=>'won','evidence'=>'synthetic_acceptance'];
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'record outcome',$v))),'sales_stale');
 approve($e,$b,$p);$r=saleReply($e,$a,saleReq($p['op'],'record outcome',$v),'outcome');
 ck($r['data']['simulated_value_cents']===16036&&$r['data']['actual_sale']===false,'simulated conversion only');
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'record outcome',$v))),'sales_closed');
 // One additional draft in same cohort; owner has one remaining HAI01 minute request.
 $other=uid();saleReply($e,$a,saleReq($other,'new inquiry',['need'=>need()]),'draft');
 $now=$s->now();$w=['from'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($now)-86400),'until'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($now)+86400),'as_of'=>$now];
 $r=saleReply($e,$a,saleReq(null,'sales metrics',$w),'metrics')['data']['metrics'];
 ck($r['opportunities']===2&&$r['qualified']===1&&$r['proposed']===1&&$r['won']===1&&$r['lost']===0&&$r['conversion_bps']===5000&&$r['simulated_won_proposal_cents']===16036,'dedup exact cohort');
 $r=saleReply($e,actor(43),saleReq(null,'sales metrics',$w),'metrics')['data']['metrics'];ck($r['opportunities']===0&&$r['conversion_bps']===null,'empty cohort and owner scope');
 deny(fn()=>$e->respond(actor(44,'staff'),SL::json(saleReq(null,'sales metrics',$w))),'sales_forbidden');
 ck(CrmBridge::next('new')===['contacted','closed']&&CrmBridge::next('contacted')===['closed']&&CrmBridge::conversionRequires('contacted'),'official CRM mapping');
 ck(CrmBridge::snapshot(['lead_status'=>'converted','estimate_status'=>'accepted','has_client'=>true,'synthetic'=>true])['conversion_authorized']===false,'no live CRM write');
 $shape=['leads'=>['new'=>1,'contacted'=>2],'clients'=>1,'estimates'=>['requested'=>1,'accepted'=>1],'jobs'=>['active'=>1],'upcoming'=>0,'synthetic'=>true];
 ck(CrmBridge::aggregate($shape)['overview']['estimates']['requested']===1,'official aggregate codes');
 $bad=$shape;$bad['estimates']=['sent'=>1];deny(fn()=>CrmBridge::aggregate($bad),'sales_invalid');
 $bad=$shape;$bad['jobs']=['in_progress'=>1];deny(fn()=>CrmBridge::aggregate($bad),'sales_invalid');
 echo "Explicit simulated outcome, no automatic conversion, exact cohort rates, zero denominator and CRM state mapping: PASS\n";

