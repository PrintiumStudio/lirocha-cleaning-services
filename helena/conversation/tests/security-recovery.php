<?php
declare(strict_types=1);
require_once __DIR__.'/intent-locale.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Conversation\VC;
$s=conv();$d=conversation($s);$mode=$argv[1]??'main';$a=actor(19);
if($mode==='paused'){
 deny(fn()=>$s->open($a,uid(),'en-US'),'paused');
 $q=turnReq(uid(),1,'cannot breathe');$r=reply($d,actor(4,'viewer'),$q,'emergency_911');ck($r['handoff']['automatic_call']===false,'static emergency independent');
 if(isset($argv[2]))ck($s->delete($a,$argv[2]),'own deletion while paused');
 echo "Pause and static emergency: PASS\n";exit;
}
if($mode==='open-only'){newSession($s,$a,'en-US',$argv[2]);exit;}
if($mode==='race'){
 $q=turnReq($argv[2],1,'hello',[],['id'=>$argv[3]]);
 $r=$d->respond($a,VC::json($q));ck(in_array($r['code'],['greeting','replay_review'],true)&&!$r['action_authorized'],'race safe response');exit;
}
if($mode==='race-check'){
 $sid=$argv[2];$id=$argv[3];
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_turns WHERE session_id=?',[$sid])->fetchColumn()===1,'single durable admission');
 ck((int)$s->q("SELECT count(*) FROM conversation.conversation_routes WHERE turn_id=? AND module='foundation' AND event='admitted'",[$id])->fetchColumn()===1,'single route');
 $p=convDb('runtime')->prepare('SELECT count(*) FROM helena.helena_requests WHERE id=?');$p->execute([VC::child($id,'foundation')]);ck((int)$p->fetchColumn()===1,'single foundation charge');
 ck($s->q('SELECT code FROM conversation.conversation_responses WHERE turn_id=?',[$id])->fetchColumn()==='greeting','one completed response');
 echo "Concurrent semantic replay: PASS\n";exit;
}
if($mode==='peer-absent'){ck((int)$s->q('SELECT count(*) FROM conversation.conversation_sessions WHERE id=?',[$argv[2]])->fetchColumn()===0,'peer session absent');echo "Independent tenant session: PASS\n";exit;}
if($mode==='expiry'){deny(fn()=>$d->respond($a,VC::json(turnReq($argv[2],2,'help'))),'conversation_expired');ck($s->purge($a,50)>=1,'bounded expiry purge');echo "Expiry and purge: PASS\n";exit;}
if($mode==='withdraw'){
 $ev=evidence();$sid=newSession($s,actor(22));$q=turnReq($sid,1,'knowledge lookup',['topic'=>'safety']);reply($d,actor(22),$q,'references');
 if($argv[2]==='research')store()->review(actor(2),$ev['artifact'],'revoke');else (new \Synmeron\Helena\Knowledge\DocumentStore(db('curator'),new \Synmeron\Helena\Knowledge\SourceRegistry()))->review(actor(2),$ev['document'],1,'revoke');
 reply($d,actor(22),turnReq($sid,2,'knowledge lookup',['topic'=>'safety']),'insufficient');echo "Current evidence withdrawal: PASS\n";exit;
}
 $sid=newSession($s,$a);$q=turnReq($sid,1,'hello');reply($d,$a,$q,'greeting');reply($d,$a,$q,'replay_review');
 $x=$q;$x['text']='help';deny(fn()=>$d->respond($a,VC::json($x)),'conversation_replay_conflict');
 deny(fn()=>$d->respond(actor(20),VC::json($q)),'conversation_not_found');
 deny(fn()=>$d->respond(new Actor(getenv('OTHER_TENANT'),19,'owner'),VC::json($q)),'tenant_mismatch');
 deny(fn()=>$s->open(actor(3,'viewer'),uid(),'en-US'),'conversation_forbidden');
 foreach([[convDb(),'DELETE FROM conversation.conversation_sessions'],[convDb(),'UPDATE conversation.conversation_turns SET semantic_sha256=semantic_sha256'],[convDb(),'SELECT * FROM chemical.chemical_products'],[chemicalDb(),'SELECT * FROM conversation.conversation_sessions']] as [$pdo,$sql]){
  try{$pdo->query($sql);throw new RuntimeException('ACL expected');}catch(PDOException $e){ck($e->getCode()==='42501','least privilege');}
 }
 $s2=newSession($s,$a);$s3=newSession($s,$a);deny(fn()=>$s->open($a,uid(),'en-US'),'conversation_limit');
 $s->delete($a,$s2);$s->delete($a,$s3);
 echo "Role/tenant/session isolation, semantic replay, admission limit and append-only ACL: PASS\n";

