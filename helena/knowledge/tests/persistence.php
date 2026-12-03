<?php
declare(strict_types=1);
require_once __DIR__.'/retrieval.php';
use Synmeron\Helena\{Denied};
use Synmeron\Helena\Knowledge\{DocumentStore,SourceRegistry};
$db=conn('curator');$store=new DocumentStore($db,new SourceRegistry());$a=envActor();$b=envActor(2);
$id='44444444-4444-4444-a444-444444444444';$mode=$argv[1]??'main';
if($mode==='race'){try{$store->publishCandidate($a,$id,'fixture-manual','commercial',0,'Concurrent candidate','en-US',until(),['concurrentmarker']);echo "ADMITTED\n";}catch(Denied $e){if($e->reason!=='version_conflict')throw $e;echo "CONFLICT\n";}exit;}
if($mode==='count'){
 $q=$db->prepare('SELECT count(*) FROM knowledge.knowledge_versions WHERE document_id=?');$q->execute([$id]);ck((int)$q->fetchColumn()===1,'single winner');
 $q=$db->prepare('SELECT count(*) FROM knowledge.knowledge_audit WHERE document_id=?');$q->execute([$id]);ck((int)$q->fetchColumn()===1,'atomic audit');echo "Concurrent version admission: PASS\n";exit;
}
$q=$db->query("SELECT count(*) FROM knowledge.knowledge_versions v WHERE (SELECT count(*) FROM knowledge.knowledge_chunks c WHERE c.document_id=v.document_id AND c.version=v.version)<>v.chunk_count OR NOT EXISTS(SELECT 1 FROM knowledge.knowledge_audit a WHERE a.document_id=v.document_id AND a.version=v.version AND event='candidate')");ck((int)$q->fetchColumn()===0,'all candidate chunks and audit complete');
$q=$db->query("SELECT count(*) FROM knowledge.knowledge_reviews r WHERE NOT EXISTS(SELECT 1 FROM knowledge.knowledge_audit a WHERE a.document_id=r.document_id AND a.version=r.version AND a.event=r.decision AND a.actor_id=r.reviewer_id)");ck((int)$q->fetchColumn()===0,'review audit complete');
// Deliberate DB error midway through a trusted transaction; rollback is observable.
$bad=kid();$db->beginTransaction();$q=$db->prepare("INSERT INTO knowledge.knowledge_documents(id,source_id,category) VALUES (?,'fixture-manual','safety')");$q->execute([$bad]);
try{$db->prepare("INSERT INTO knowledge.knowledge_versions(document_id,version,title,locale,expires_at,author_id,content_sha256,chunk_count) VALUES (?,1,'Bad','en-US',now(),1,'bad',1)")->execute([$bad]);throw new RuntimeException('invalid hash accepted');}catch(PDOException $e){ck($e->getCode()==='23514','hash constraint');$db->rollBack();}
$q=$db->prepare('SELECT count(*) FROM knowledge.knowledge_documents WHERE id=?');$q->execute([$bad]);ck((int)$q->fetchColumn()===0,'rollback preserved');
echo "Audit completeness, database constraints and transaction rollback: PASS\n";
