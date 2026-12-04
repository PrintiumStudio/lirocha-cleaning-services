<?php
declare(strict_types=1);
require_once __DIR__.'/intake-qualification.php';
use Synmeron\Helena\Sales\{SL,FollowUpPolicy};
 $n='2026-12-01T21:00:00Z';$t='2026-12-02T15:00:00Z';
 ck(FollowUpPolicy::suggest($n,$t,[])['local_due']==='2026-12-02 10:00 EST','New York due');
 deny(fn()=>FollowUpPolicy::suggest($n,'2026-12-02T02:00:00Z',[]),'sales_followup_window');
 deny(fn()=>FollowUpPolicy::suggest($n,$t,['2026-12-03T15:00:00Z']),'sales_followup_spacing');
 ck(FollowUpPolicy::visible($t,$t,true,true)&&!FollowUpPolicy::visible($t,$t,false,true)&&!FollowUpPolicy::visible($t,$t,true,false),'due suppression');
 $s=sales();$e=saleEngine($s);$a=actor(39);$b=actor(40);$p=proposal($e,$a,$b);approve($e,$b,$p);
 $due=(new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->modify('+1 weekday')->setTime(10,0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
 $v=['mode'=>'suggest','channel'=>'email','purpose'=>'quote_followup','proposal_id'=>$p['proposal'],'due_at'=>$due];
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'follow up',$v))),'sales_no_consent');
 saleReply($e,$a,saleReq($p['op'],'follow up',['mode'=>'grant','channel'=>'email','purpose'=>'quote_followup']),'consent');
 $r=saleReply($e,$a,saleReq($p['op'],'follow up',$v),'followup');ck($r['data']['dispatch_authorized']===false,'local suggestion only');
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'follow up',$v))),'sales_followup_spacing');
 saleReply($e,$a,saleReq($p['op'],'opt out',['channel'=>'all']),'optout');
 ck(saleReply($e,$a,saleReq($p['op'],'follow up',['mode'=>'due']),'followup')['data']['items']===[],'revoked hidden');
 deny(fn()=>$e->respond($a,SL::json(saleReq($p['op'],'follow up',$v))),'sales_no_consent');
 saleReply($e,$a,saleReq($p['op'],'follow up',['mode'=>'grant','channel'=>'email','purpose'=>'quote_followup']),'consent');
 $old=$s->q('SELECT consent_seq FROM sales.sales_followups WHERE opportunity_id=?',[$p['op']])->fetchColumn();
 $latest=$s->q('SELECT max(seq) FROM sales.sales_consents WHERE opportunity_id=? AND channel=?',[$p['op'],'email'])->fetchColumn();
 ck((int)$old===1&&(int)$latest===3,'revoked suggestions never reactivate on new consent');
 echo "Explicit consent, opt-out, local quiet hours, spacing and suppression; no sending: PASS\n";

