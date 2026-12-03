<?php
declare(strict_types=1);
require_once __DIR__.'/extraction.php';
use Synmeron\Helena\{Actor};
use Synmeron\Helena\Research\RC;
$a=actor();$s=store();$q=queue($s);$mode=$argv[1]??'main';
if($mode==='paused'){deny(fn()=>$q->enqueue($a,RC::json(job())),'paused');echo "Foundation pause: PASS\n";exit;}
if($mode==='foreign'){deny(fn()=>$s->tx($a,fn()=>$s->artifact($argv[2])),'research_not_found');echo "Peer research artifact absent: PASS\n";exit;}
if($mode==='expired'){deny(fn()=>$q->collect($a,$argv[2],uid()),'research_job_closed');echo "Research TTL: PASS\n";exit;}
if($mode==='ttl-create'){$q->enqueue($a,RC::json(job(['id'=>$argv[2]])));exit;}
if($mode==='isolation-create'){$j=job(['locale'=>'es-US','template'=>'manual']);$q->enqueue($a,RC::json($j));$q->collect($a,$j['id'],$argv[2],'alternate');exit;}
if($mode==='source-disabled'){deny(fn()=>$s->source('fixture-manual'),'research_source_disabled');echo "Source disabled: PASS\n";exit;}
deny(fn()=>$q->enqueue(new Actor(getenv('OTHER_TENANT'),1,'owner'),RC::json(job())),'tenant_mismatch');deny(fn()=>$q->enqueue(actor(3,'staff'),RC::json(job())),'research_forbidden');
deny(fn()=>$q->enqueue($a,RC::json(job(['url'=>'https://example.org']))),'invalid_shape');
foreach([[db('research'),'UPDATE research.research_sources SET enabled=true'],[db('research'),'UPDATE research.research_artifacts SET raw_body=raw_body'],[db('research'),'DELETE FROM research.research_reviews'],[db('research'),'SELECT * FROM memory.interaction_memory'],[db('reader'),'SELECT * FROM research.research_artifacts'],[db('control'),'SELECT * FROM orchestration.api_jobs']] as [$d,$sql]){
 try{$d->query($sql);throw new RuntimeException('unexpected permission');}catch(PDOException $e){ck($e->getCode()==='42501','ACL');}
}
$bad=uid();try{$s->tx($a,function()use($s,$bad){$s->q("INSERT INTO research.research_jobs(id,actor_id,template,locale,assist,state,expires_at) VALUES (?,1,'manual','en-US',false,'queued',clock_timestamp()+interval '10 seconds')",[$bad]);$s->q("INSERT INTO research.research_audit(object_id,event,actor_id) VALUES (?,'invalid',1)",[$bad]);});throw new RuntimeException('rollback expected');}catch(\Synmeron\Helena\Denied $e){ck($e->reason==='research_storage','rollback code');}
ck((int)$s->q('SELECT count(*) FROM research.research_jobs WHERE id=?',[$bad])->fetchColumn()===0,'atomic rollback');
$ids=[];while((int)$s->q("SELECT count(*) FROM research.research_jobs WHERE state='queued'")->fetchColumn()<20){$j=job();$q->enqueue($a,RC::json($j));$ids[]=$j['id'];}
deny(fn()=>$q->enqueue($a,RC::json(job())),'research_queue_full');
ck((int)$s->q("SELECT count(*) FROM research.research_jobs WHERE expires_at-created_at<>interval '300 seconds'")->fetchColumn()===0,'exact deterministic TTL for all admitted jobs');
$ttlDb=db('research');try{$stmt=$ttlDb->prepare("INSERT INTO research.research_jobs(id,actor_id,template,locale,assist,state,expires_at) VALUES (?,1,'manual','en-US',false,'queued',statement_timestamp()+interval '301 seconds')");$stmt->execute([uid()]);throw new RuntimeException('excess TTL accepted');}catch(PDOException $e){ck($e->getCode()==='23514','database still enforces TTL');}
foreach($ids as $id)$q->close($a,$id);
echo "Exact 300-second queue TTL and database rejection of 301 seconds: PASS\n";
echo "Tenant and role boundaries, append-only ACL, rollback and bounded queue: PASS\n";
