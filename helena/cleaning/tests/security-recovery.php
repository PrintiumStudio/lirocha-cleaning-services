<?php
declare(strict_types=1);
require_once __DIR__.'/registry-sop.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Cleaning\{SC,DecisionEngine,ReviewPolicy};
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry as KnowledgeSources};
$s=cleaning();$d=engine($s);$mode=$argv[1]??'main';
if($mode==='paused'){
 deny(fn()=>$d->preview(actor(),SC::json(planReq())),'paused');
 $r=DecisionEngine::safety(SC::json(planReq('healthcare_environment',['exposure'=>'severe'])));ck($r['contact']==='911','emergency while paused');echo "Foundation pause and emergency independence: PASS\n";exit;
}
if($mode==='peer-create'){$q=planReq('glass_mirrors',['id'=>$argv[2]]);preview($d,$q,'fixture_preview','checks_passed');exit;}
if($mode==='peer-absent'){ck((int)$s->q('SELECT count(*) FROM cleaning.cleaning_plans WHERE id=?',[$argv[2]])->fetchColumn()===0,'peer plan absent');echo "Peer plan absent: PASS\n";exit;}
if($mode==='expiry'){preview($d,planReq('glass_mirrors',['id'=>$argv[2]]),'review','plan_expired');echo "Expired plan blocks replay: PASS\n";exit;}
if($mode==='withdraw-research'||$mode==='withdraw-knowledge'){
 $q=planReq('glass_mirrors');preview($d,$q,'fixture_preview','checks_passed');$ev=evidence();
 if($mode==='withdraw-research')store()->review(actor(2),$ev['artifact'],'revoke');else (new DocumentStore(db('curator'),new KnowledgeSources()))->review(actor(2),$ev['document'],1,'revoke');
 preview($d,$q,'review','cleaning_evidence');echo "Current ".$mode." blocks replay: PASS\n";exit;
}
deny(fn()=>$d->preview(new Actor(getenv('OTHER_TENANT'),1,'owner'),SC::json(planReq())),'tenant_mismatch');
deny(fn()=>$d->preview(actor(3,'viewer'),SC::json(planReq())),'cleaning_forbidden');
deny(fn()=>$s->add(actor(3,'staff'),'glass_mirrors',1,evidence()),'cleaning_forbidden');
deny(fn()=>$d->preview(actor(),SC::json(planReq('glass_mirrors',['passed'=>true]))),'invalid_shape');
foreach([[cleaningDb(),'UPDATE cleaning.cleaning_versions SET sha256=sha256'],[cleaningDb(),'DELETE FROM cleaning.cleaning_steps'],[cleaningDb(),'SELECT * FROM chemical.chemical_products'],[chemicalDb(),'SELECT * FROM cleaning.cleaning_plans'],[db('reader'),'SELECT * FROM cleaning.cleaning_plans']] as [$pdo,$sql]){
 try{$pdo->query($sql);throw new RuntimeException('ACL expected');}catch(PDOException $e){ck($e->getCode()==='42501','ACL');}
}
$id=uid();try{$s->tx(actor(),function()use($s,$id){$s->audit($id,'preview',1);$s->q("INSERT INTO cleaning.cleaning_audit(object_key,event,actor_id) VALUES (?,'invalid',1)",[$id]);});throw new RuntimeException('rollback expected');}catch(Denied $e){ck($e->reason==='cleaning_storage','rollback');}
ck((int)$s->q('SELECT count(*) FROM cleaning.cleaning_audit WHERE object_key=?',[$id])->fetchColumn()===0,'atomic rollback');
$q=planReq('deep_cleaning');preview($d,$q,'fixture_preview','checks_passed');(new ReviewPolicy($s))->review(actor(2),'deep_cleaning',1,'revoke');preview($d,$q,'review','sop_unapproved');
echo "Tenant isolation, roles, ACL, strict request shape, rollback and revoked SOP: PASS\n";

