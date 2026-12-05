<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Command\CM;
$s=commandStore();$e=commandEngine($s);$a=actor(106);configPolicy($e,$a,['finance_negative_margin'=>0]);publishFixture($e,$a,financeFixture());$x=captureFixture($e,$a,['finance','inventory']);$id=$x['snapshot'];ck($x['metric_count']===6&&$x['alert_count']===2,'atomic metrics and missing source');$r=cr($e,$a,cq('command center',['mode'=>'show'],$id),'overview');ck($r['sources']['finance']['status']==='current'&&$r['sources']['inventory']['metrics']===[],'fresh vs missing');publishFixture($e,$a,financeFixture(1,100000,90000));$r=cr($e,$a,cq('command center',['mode'=>'show'],$id),'overview');ck($r['sources']['finance']['status']==='stale','source version invalidation');configPolicy($e,$a,[],1);$y=captureFixture($e,$a,['finance']);ck($y['alert_count']===0,'new policy');echo "Atomic snapshot, explicit coverage, source and policy version invalidation: PASS\n";
