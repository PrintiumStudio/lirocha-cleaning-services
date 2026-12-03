<?php
declare(strict_types=1);
require_once __DIR__.'/extraction.php';
use Synmeron\Helena\Research\{RC,KnowledgeBridge};
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry,Retriever,ContextBuilder};
$a=actor();$b=actor(2);$s=store();$q=queue($s);$cur=db('curator');$doc=new DocumentStore($cur,new SourceRegistry());$bridge=new KnowledgeBridge($s,$doc,$cur);
$mode=$argv[1]??'main';
if($mode==='quota'||$mode==='unknown'){
 $j=job(['template'=>'safety','locale'=>'en-US','assist'=>true]);$q->enqueue($a,RC::json($j));$id=uid();$q->collect($a,$j['id'],$id,$mode==='quota'?'alternate':'valid');
 $x=$mode==='unknown'?assist(['fixture-a'=>'unknown']):assist();
 deny(fn()=>$s->assess($a,$id,$x),'research_assistance_pending');
 ck((int)$s->q('SELECT count(*) FROM research.research_assessments WHERE artifact_id=?',[$id])->fetchColumn()===0,'no assessment on pending');
 if($mode==='unknown')deny(fn()=>$s->assess($a,$id,$x),'research_assistance_pending');
 deny(fn()=>$s->review($b,$id,'approve'),'research_quarantine');
 echo "Assistance ".$mode." denied, no assessment or export: PASS\n";exit;
}
$j=job(['assist'=>true]);$q->enqueue($a,RC::json($j));$id=uid();$q->collect($a,$j['id'],$id);
deny(fn()=>$s->assess($a,$id),'research_assistance_required');
$ass=$s->assess($a,$id,assist());ck($ass['eligible']&&$ass['assisted'],'HAI02A completed evaluation');ck($s->assess($a,$id,assist())===$ass,'assessment replay');
deny(fn()=>$bridge->draft($a,$id),'research_quarantine');$s->review($b,$id,'approve');$draft=$bridge->draft($a,$id);ck($draft['document_id']===$id&&!$draft['automatic_approval'],'pending HAI02');ck($bridge->draft($a,$id)===$draft,'stable draft replay');
$ctx=new ContextBuilder(new Retriever(db('reader')),new SourceRegistry());$query=RC::json(['query'=>'researchfixture','locale'=>'en-US','limit'=>5]);$ids=array_column(array_column($ctx->build($a,$query)['items'],'reference'),'document_id');ck(!in_array($id,$ids,true),'pending invisible');
$doc->review($b,$id,1,'approve');$ids=array_column(array_column($ctx->build($a,$query)['items'],'reference'),'document_id');ck(in_array($id,$ids,true),'independent HAI02 review');
$s->review($b,$id,'revoke');deny(fn()=>$bridge->draft($a,$id),'research_quarantine');ck($s->q("SELECT 1 FROM research.research_audit WHERE object_id=? AND event='recall_pending'",[$id])->fetchColumn()!==false,'recall recorded');
$doc->review($b,$id,1,'revoke');$ids=array_column(array_column($ctx->build($a,$query)['items'],'reference'),'document_id');ck(!in_array($id,$ids,true),'explicit HAI02 recall');
echo "Real HAI02A fixture reservation/settlement, independent HAI02 draft, replay and explicit recall: PASS\n";
