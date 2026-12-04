<?php
declare(strict_types=1);
require_once __DIR__.'/intake-qualification.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Sales\SL;
$s=sales();$e=saleEngine($s);$mode=$argv[1]??'main';$a=actor(in_array($mode,['prepare','expire-proposal','paused'],true)?51:47);
if($mode==='paused'){
 deny(fn()=>$e->respond($a,SL::json(saleReq(uid(),'new inquiry',['need'=>need()]))),'paused');
 saleReply($e,actor(2,'viewer'),saleReq(null,'cannot breathe'),'emergency_911');
 if(isset($argv[2])){saleReply($e,$a,saleReq($argv[2],'opt out',['channel'=>'all']),'optout');ck($s->q("SELECT decision FROM sales.sales_consents WHERE opportunity_id=? AND channel='email' ORDER BY seq DESC LIMIT 1",[$argv[2]])->fetchColumn()==='revoke','paused optout');}
 echo "Pause, emergency and independent optout: PASS\n";exit;
}
if($mode==='race'){
 $q=saleReq($argv[2],'new inquiry',['need'=>need()],['id'=>$argv[3]]);$r=$e->respond($a,SL::json($q));ck(in_array($r['code'],['draft','replay'],true)&&!$r['action_authorized'],'race safe');exit;
}
if($mode==='race-check'){
 ck((int)$s->q('SELECT count(*) FROM sales.sales_opportunities WHERE id=?',[$argv[2]])->fetchColumn()===1,'single opportunity');
 ck((int)$s->q("SELECT count(*) FROM sales.sales_routes WHERE request_id=? AND event='admitted'",[$argv[3]])->fetchColumn()===1,'single durable admission');
 $p=convDb('runtime')->prepare('SELECT count(*) FROM helena.helena_requests WHERE id=?');$p->execute([SL::child($argv[3],'foundation')]);ck((int)$p->fetchColumn()===1,'single quota charge');
 echo "Concurrent semantic replay: PASS\n";exit;
}
if($mode==='peer-absent'){ck((int)$s->q('SELECT count(*) FROM sales.sales_opportunities WHERE id=?',[$argv[2]])->fetchColumn()===0,'peer opportunity absent');echo "Independent tenant: PASS\n";exit;}
if($mode==='expired'){
 deny(fn()=>$e->respond($a,SL::json(saleReq($argv[2],'qualify lead',['expected_revision'=>1]))),'sales_closed');
 echo "Expired opportunity blocks qualification: PASS\n";exit;
}
if($mode==='expire-proposal'){
 $op=$argv[2];$pid=$argv[3];deny(fn()=>$e->respond($a,SL::json(saleReq($op,'record outcome',['proposal_id'=>$pid,'outcome'=>'won','evidence'=>'synthetic_acceptance']))),'sales_stale');
 echo "Expired proposal blocks conversion: PASS\n";exit;
}
if($mode==='prepare'){
 $p=proposal($e,$a,actor(48),$argv[2]);approve($e,actor(48),$p);
 saleReply($e,$a,saleReq($p['op'],'follow up',['mode'=>'grant','channel'=>'email','purpose'=>'quote_followup']),'consent');
 echo $p['proposal']."\n";exit;
}
 $op=uid();$q=saleReq($op,'new inquiry',['need'=>need()]);saleReply($e,$a,$q,'draft');saleReply($e,$a,$q,'replay');
 $fake=saleReq($op,'sales status');
 deny(fn()=>$s->execute($a,$fake,'sales.status',[],null,2),'sales_not_found');
 deny(fn()=>$s->execute($a,$q,'sales.intake',['need'=>need()],null,2),'sales_replay_conflict');
 $x=$q;$x['slots']['need']['city']='Nashua';deny(fn()=>$e->respond($a,SL::json($x)),'sales_replay_conflict');
 deny(fn()=>$e->respond(actor(49),SL::json(saleReq($op,'sales status'))),'sales_not_found');
 deny(fn()=>$e->respond(new Actor(getenv('OTHER_TENANT'),47,'owner'),SL::json(saleReq($op,'sales status'))),'tenant_mismatch');
 deny(fn()=>$e->respond(actor(49,'viewer'),SL::json(saleReq($op,'sales status'))),'sales_forbidden');
 foreach([[salesDb(),'DELETE FROM sales.sales_opportunities'],[salesDb(),'UPDATE sales.sales_estimates SET payload=payload'],[salesDb(),'SELECT * FROM chemical.chemical_products'],[chemicalDb(),'SELECT * FROM sales.sales_opportunities']] as [$db,$sql]){
  try{$db->query($sql);throw new RuntimeException('ACL expected');}catch(PDOException $ex){ck($ex->getCode()==='42501','least privilege');}
 }
 echo "Tenant and actor scope, replay conflict, viewer denial and append-only ACL: PASS\n";

