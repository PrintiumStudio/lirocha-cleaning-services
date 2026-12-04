<?php
declare(strict_types=1);
require_once __DIR__.'/catalog-sds.php';
use Synmeron\Helena\Chemical\{CC,DecisionEngine,ProductCatalog,ReviewPolicy,OrchestrationBridge};
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry as KnowledgeSources};
$s=chem();$b=evidenceBridge();$mode=$argv[1]??'main';
if(in_array($mode,['quota','unknown'],true)){
 $id=product($s,$b);$d=new DecisionEngine($s,$b,new OrchestrationBridge(assist($mode==='unknown'?['fixture-a'=>'unknown']:[])));
 $q=req($id,['assist'=>true]);evaluate($d,$q,'review','chemical_assistance_pending');
 ck((int)$s->q('SELECT count(*) FROM chemical.chemical_decisions WHERE id=?',[$q['id']])->fetchColumn()===0,'no terminal decision');
 if($mode==='unknown')evaluate($d,$q,'review','chemical_assistance_pending');
 echo "HAI02A ".$mode." fails closed: PASS\n";exit;
}
$cat=new ProductCatalog($s,$b);$r=new ReviewPolicy($s,$b);
$ev=evidence();$bad=$ev;$bad['raw_sha256']=str_repeat('0',64);deny(fn()=>$cat->add(actor(),uid(),0,'benign',$bad),'chemical_evidence');
$bad=$ev;$bad['document_sha256']=str_repeat('0',64);deny(fn()=>$cat->add(actor(),uid(),0,'benign',$bad),'chemical_evidence');
$id=product($s,$b,'benign',null,false);$d=new DecisionEngine($s,$b,new OrchestrationBridge(assist()));
evaluate($d,req($id),'review','chemical_unapproved');$r->review(actor(2),$id,1,'approve');
$q=req($id,['assist'=>true]);evaluate($d,$q,'fixture_validated','synthetic_checks_passed');evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
ck((int)$s->q('SELECT count(*) FROM chemical.chemical_decisions WHERE id=?',[$q['id']])->fetchColumn()===1,'idempotent historical record');
$changed=$q;$changed['surface']='marble';deny(fn()=>$d->evaluate(actor(),CC::json($changed)),'chemical_replay_conflict');
evaluate($d,req($id),'fixture_validated','synthetic_checks_passed',actor(3,'staff'));
evaluate($d,req($id,['assist'=>true]),'review','chemical_assistance_pending',actor(3,'staff'));
$r->review(actor(2),$id,1,'revoke');evaluate($d,$q,'review','chemical_unapproved');
$cat->add(actor(),$id,1,'benign',$ev);$r->review(actor(2),$id,2,'approve');
evaluate($d,req($id),'review','chemical_unapproved');evaluate($d,req($id,['version'=>2]),'fixture_validated','synthetic_checks_passed');
echo "HAI03/HAI02 exact provenance, HAI02A settled fixture, replay and current version/revocation: PASS\n";

