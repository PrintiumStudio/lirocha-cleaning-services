<?php
declare(strict_types=1);
require_once __DIR__.'/routing.php';
use Synmeron\Helena\{Actor};
use Synmeron\Helena\Orchestration\{OC,MemoryLedger};
$a=actor();$o=orch();$m=new MemoryLedger(db('memory'));
if(($argv[1]??'')==='paused'){deny(fn()=>$o->enqueue($a,OC::json(request())),'paused');echo "Foundation pause: PASS\n";exit;}
deny(fn()=>$o->enqueue(new Actor(getenv('OTHER_TENANT'),1,'owner'),OC::json(request())),'tenant_mismatch');
deny(fn()=>$o->enqueue(actor(2,'viewer'),OC::json(request())),'orchestration_forbidden');
deny(fn()=>$o->enqueue(actor(2,'staff'),OC::json(request(['purpose'=>'skill.preview']))),'orchestration_forbidden');
foreach([['input_tokens'=>101],['max_output_tokens'=>0],['purpose'=>'shell'],['locale'=>'xx'],['retain_summary'=>'yes']] as $bad)deny(fn()=>$o->enqueue($a,OC::json(request($bad))),'orchestration_invalid');
deny(fn()=>$o->enqueue($a,OC::json(request(['prompt'=>'private text']))),'invalid_shape');
foreach([[db('control'),'SELECT * FROM orchestration.api_jobs'],[db('control'),'UPDATE orchestration.api_quota_policies SET micro_limit=999999'],[db('memory'),'SELECT * FROM knowledge.knowledge_chunks'],[db('memory'),'UPDATE memory.interaction_memory SET purpose=purpose'],[db('reader'),'SELECT * FROM memory.interaction_memory']] as [$d,$sql]){
 try{$d->query($sql);throw new RuntimeException('unexpected permission');}catch(PDOException $e){ck($e->getCode()==='42501','ACL');}
}
$q=request(['retain_summary'=>true]);$o->enqueue($a,OC::json($q));$r=$o->tick($a,$q['id']);ck($r['state']==='complete','fixture complete');$m->record($a,$q,$r,1);sleep(2);ck($m->read($a,$q['id'])===null&&$m->purge($a)>=1,'expiry purge');
echo "ACL, strict contracts, role/tenant binding and retention: PASS\n";
