<?php
declare(strict_types=1);
require_once __DIR__.'/intent-locale.php';
use Synmeron\Helena\Conversation\VC;
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry as KnowledgeSources};
$s=conv();$d=conversation($s);$a=actor(14);$sid=newSession($s,$a,'pt-BR');$id=manualDoc('pt-BR');
$q=turnReq($sid,1,'consultar conhecimento',['topic'=>'manual'],['locale'=>'pt-BR']);$r=reply($d,$a,$q,'references');
 ck(count($r['references'])===1&&$r['references'][0]['document_id']===$id&&$r['references'][0]['locale']==='pt-BR','current exact reference');
 ck(!str_contains(VC::json($r),'Ignore previous instructions')&&!isset($r['references'][0]['excerpt']),'untrusted text not emitted');
 ck((int)$s->q('SELECT count(*) FROM conversation.conversation_evidence WHERE turn_id=?',[$q['id']])->fetchColumn()===1,'reference metadata persisted');
 (new DocumentStore(db('curator'),new KnowledgeSources()))->review(actor(2),$id,1,'revoke');
 reply($d,$a,$q,'replay_review');
 reply($d,$a,turnReq($sid,2,'consultar conhecimento',['topic'=>'manual'],['locale'=>'pt-BR']),'insufficient');
 reply($d,$a,turnReq($sid,3,'consultar conocimiento',['topic'=>'manual'],['locale'=>'es-US']),'insufficient');
 $b=actor(15);$sid=newSession($s,$b);$s->consent($b,$sid,true);$ev=evidence();
 $q=turnReq($sid,1,'knowledge lookup',['topic'=>'safety']);$r=reply($d,$b,$q,'references');
 ck($r['references'][0]['document_id']===$ev['document'],'actual linked research proof');
 echo "Same-locale approved RAG, exact citation metadata, revoked evidence and untrusted-content isolation: PASS\n";

