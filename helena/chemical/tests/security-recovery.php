<?php
declare(strict_types=1);
require_once __DIR__.'/catalog-sds.php';
use Synmeron\Helena\{Actor};
use Synmeron\Helena\Chemical\{CC,DecisionEngine,ProductCatalog};
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry as KnowledgeSources};
$s=chem();$b=evidenceBridge();$d=new DecisionEngine($s,$b);$mode=$argv[1]??'main';
if($mode==='paused'){
 deny(fn()=>$d->evaluate(actor(),CC::json(req(null))),'paused');
 $r=DecisionEngine::safetyHandoff(CC::json(req(null,['exposure'=>'severe'])));ck($r['contact']==='911','emergency even paused');echo "Pause and static emergency: PASS\n";exit;
}
if($mode==='peer-create'){product($s,$b,'benign',$argv[2]);exit;}
if($mode==='peer-absent'){ck($s->latest($argv[2])===0,'peer isolated');evaluate($d,req($argv[2]),'review','chemical_unapproved');echo "Peer product absent: PASS\n";exit;}
if($mode==='expiry'){evaluate($d,req($argv[2]),'review','chemical_expired');echo "Expired product evidence: PASS\n";exit;}
if($mode==='withdraw-research'||$mode==='withdraw-knowledge'){
 $id=product($s,$b);$q=req($id);evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
 $ev=evidence();
 if($mode==='withdraw-research')store()->review(actor(2),$ev['artifact'],'revoke');else (new DocumentStore(db('curator'),new KnowledgeSources()))->review(actor(2),$ev['document'],1,'revoke');
 evaluate($d,$q,'review','chemical_evidence');echo "Current ".$mode." blocks replay: PASS\n";exit;
}
deny(fn()=>$d->evaluate(new Actor(getenv('OTHER_TENANT'),1,'owner'),CC::json(req(null))),'tenant_mismatch');
deny(fn()=>$d->evaluate(actor(3,'viewer'),CC::json(req(null))),'chemical_forbidden');
deny(fn()=>(new ProductCatalog($s,$b))->add(actor(3,'staff'),uid(),0,'benign',evidence()),'chemical_forbidden');
deny(fn()=>$d->evaluate(actor(),CC::json(req(null,['tenant'=>'other']))),'invalid_shape');
foreach([[chemicalDb(),'UPDATE chemical.chemical_versions SET ph=ph'],[chemicalDb(),'DELETE FROM chemical.chemical_sds'],[chemicalDb(),'SELECT * FROM research.research_artifacts'],[db('reader'),'SELECT * FROM chemical.chemical_products'],[db('control'),'SELECT * FROM orchestration.api_jobs']] as [$pdo,$sql]){
 try{$pdo->query($sql);throw new RuntimeException('unexpected permission');}catch(PDOException $e){ck($e->getCode()==='42501','ACL');}
}
$id=uid();try{$s->tx(actor(),function()use($s,$id){$s->q("INSERT INTO chemical.chemical_products(id,name,synthetic) VALUES (?,'Fictional laboratory marker',true)",[$id]);$s->q("INSERT INTO chemical.chemical_audit(object_id,version,event,actor_id) VALUES (?,1,'invalid',1)",[$id]);});throw new RuntimeException('rollback expected');}catch(\Synmeron\Helena\Denied $e){ck($e->reason==='chemical_storage','rollback');}
ck((int)$s->q('SELECT count(*) FROM chemical.chemical_products WHERE id=?',[$id])->fetchColumn()===0,'atomic rollback');
echo "Tenant/role, strict request shape, least privilege, immutability and rollback: PASS\n";

