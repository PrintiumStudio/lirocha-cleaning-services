<?php
declare(strict_types=1);
require_once __DIR__.'/intake-qualification.php';
use Synmeron\Helena\Sales\SL;
 $s=sales();$e=saleEngine($s);$a=actor(36);$b=actor(37);$p=proposal($e,$a,$b);
 $v=json_decode($s->q('SELECT payload FROM sales.sales_proposals WHERE id=?',[$p['proposal']])->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
 ck($v['price_cents']===16036&&!isset($v['profit_cents'])&&!isset($v['total_cost_cents'])&&!isset($v['margin_bps'])&&$v['agreement_authorized']===false,'redacted preview');
 foreach([$a,actor(38)] as $x)deny(fn()=>$e->respond($x,SL::json(saleReq($p['op'],'review proposal',['proposal_id'=>$p['proposal'],'decision'=>'approve']))),'sales_independent_review');
 deny(fn()=>$e->respond($b,SL::json(saleReq($p['op'],'sales status'))),'sales_not_found');
 $r=saleReply($e,$b,saleReq($p['op'],'review proposal',['proposal_id'=>$p['proposal'],'decision'=>'inspect']),'proposal_review');
 ck($r['data']['price_cents']===16036&&!isset($r['data']['profit_cents']),'independent reviewer scoped preview');
 approve($e,$b,$p);
 deny(fn()=>$e->respond($b,SL::json(saleReq($p['op'],'review proposal',['proposal_id'=>$p['proposal'],'decision'=>'approve']))),'sales_review_conflict');
 saleReply($e,$b,saleReq($p['op'],'review proposal',['proposal_id'=>$p['proposal'],'decision'=>'revoke']),'rejected');
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'record outcome',['proposal_id'=>$p['proposal'],'outcome'=>'won','evidence'=>'synthetic_acceptance']))),'sales_stale');
 $q=saleReq($p['op'],'proposal',['estimate_id'=>$p['estimate'],'reviewer_id'=>$b->id]);saleReply($e,$a,$q,'proposal_review');
 saleReply($e,$a,saleReq($p['op'],'update scope',['expected_revision'=>1,'need'=>need(['frequency'=>'weekly'])]),'draft');
 deny(fn()=>$e->respond($b,SL::json(saleReq($p['op'],'review proposal',['proposal_id'=>$q['id'],'decision'=>'approve']))),'sales_state');
 ck((int)$s->q('SELECT count(*) FROM sales.sales_proposals WHERE opportunity_id=?',[$p['op']])->fetchColumn()===2,'immutable versions');
 echo "Independent exact reviewer grant, redacted proposal, revocation, stale scope and immutable versions: PASS\n";

