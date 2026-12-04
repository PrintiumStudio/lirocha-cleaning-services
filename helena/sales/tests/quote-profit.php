<?php
declare(strict_types=1);
require_once __DIR__.'/intake-qualification.php';
use Synmeron\Helena\Sales\{SL,QuoteBridge,HomeDnaBridge};
 $q=QuoteBridge::calculate(need(),1,quoteInput());$r=$q['result'];
 ck($r['person_minutes']===85&&$r['onsite_minutes']===43&&$r['paid_person_minutes']===146,'canonical labor');
 ck($r['total_cost_cents']===11225&&$r['minimum_price_cents']===16036&&$r['recommended_price_cents']===16036,'canonical cents');
 ck($r['profit_cents']===4811&&$r['margin_bps']===3000&&$r['booking_authorized']===false,'canonical margin');
 ck(QuoteBridge::calculate(need(),1,quoteInput(['proposed_cents'=>16035]))['result']['decision']==='requires_revision','one cent below floor');
 ck(QuoteBridge::calculate(need(),1,quoteInput(['proposed_cents'=>0]))['result']['decision']==='requires_revision','zero price');
 deny(fn()=>QuoteBridge::calculate(need(['city'=>'Other']),1,quoteInput()),'sales_not_qualified');
 deny(fn()=>QuoteBridge::calculate(need(),2,quoteInput()),'sales_stale');
 deny(fn()=>QuoteBridge::calculate(need(),1,quoteInput(['policy_confirmed'=>false])),'sales_policy_unconfirmed');
 deny(fn()=>QuoteBridge::calculate(need(),1,quoteInput(['crew'=>0])),'sales_invalid');
 $bad=need();$bad['profile']['label']='Personal address';deny(fn()=>QuoteBridge::calculate($bad,1,quoteInput()),'invalid_shape');
 ck(QuoteBridge::verify($q,need(),1)===$q,'quote exact digest');
 $z=$q;$z['result']['profit_cents']++;deny(fn()=>QuoteBridge::verify($z,need(),1),'sales_stale');
 $s=sales();$e=saleEngine($s);$a=actor(34);$op=qualify($e,$a);
 $req=saleReq($op,'estimate',quoteInput(['proposed_cents'=>16035]));saleReply($e,$a,$req,'requires_revision');
 deny(fn()=>$e->respond($a,SL::json(saleReq($op,'proposal',['estimate_id'=>$req['id'],'reviewer_id'=>35]))),'sales_independent_review');
 echo "Actual HomeDNA, canonical Estimate and ProfitIntelligence, exact cents, margin boundary and under-floor rejection: PASS\n";

