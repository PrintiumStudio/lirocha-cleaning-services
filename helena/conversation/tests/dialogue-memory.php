<?php
declare(strict_types=1);
require_once __DIR__.'/intent-locale.php';
use Synmeron\Helena\Conversation\VC;
$s=conv();$d=conversation($s);$a=actor(12);$sid=newSession($s,$a);manualDoc();
$q=turnReq($sid,1,'knowledge lookup',['topic'=>'manual']);reply($d,$a,$q,'references');
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_memory WHERE session_id=?',[$sid])->fetchColumn()===0,'default no optional memory');
 $s->consent($a,$sid,true);
 reply($d,$a,turnReq($sid,2,'knowledge lookup',['topic'=>'manual']),'references');
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_memory WHERE session_id=?',[$sid])->fetchColumn()===1,'consented structured memory');
 reply($d,$a,turnReq($sid,3,'help'),'help');
 reply($d,$a,turnReq($sid,4,'continue'),'references');
 $s->consent($a,$sid,false);
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_memory WHERE session_id=?',[$sid])->fetchColumn()===0,'immediate revoke');
 $s->close($a,$sid);deny(fn()=>$d->respond($a,VC::json(turnReq($sid,5,'help'))),'conversation_expired');
 ck(!$s->delete(actor(99),$sid),'foreign deletion denied');ck($s->delete($a,$sid),'own deletion');
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_turns WHERE session_id=?',[$sid])->fetchColumn()===0,'cascade turns');
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_audit WHERE session_id=?',[$sid])->fetchColumn()===0,'cascade audit');
 $b=actor(13);$sid=newSession($s,$b);
 deny(fn()=>$d->respond($b,VC::json(turnReq($sid,2,'help'))),'conversation_sequence');
 reply($d,$b,turnReq($sid,1,'continue'),'clarify');
 echo "Session context, consent, opt-in memory, revocation, close, deletion and sequence: PASS\n";

