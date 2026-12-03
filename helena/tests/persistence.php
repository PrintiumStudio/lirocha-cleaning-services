<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';
use Synmeron\Helena\{Actor,Denied,Engine,FixtureProvider,Gateway,Ledger,Provider};
$db=new PDO('pgsql:host=db;port=5432;dbname=helena_lab','helena_runtime',trim(file_get_contents('/run/secrets/runtime')),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$t=getenv('HELENA_TENANT');$other=getenv('HELENA_OTHER_TENANT');$a=new Actor($t,1,'owner');
$engine=new Engine(new Ledger($db),new Gateway(new FixtureProvider()));
$mode=$argv[1]??'main';
if($mode==='paused'){denied(fn()=>$engine->handle($a,payload(['policy_revision'=>1])),'paused');echo "Default paused: PASS\n";exit;}
if($mode==='race'){
 try{$engine->handle(new Actor($t,2,'owner'),payload());echo "ADMITTED\n";}catch(Denied $e){if($e->reason!=='quota_exceeded')throw $e;echo "LIMITED\n";}exit;
}
if($mode==='count'){check((int)$db->query('SELECT count(*) FROM helena.helena_usage WHERE actor_id=2')->fetchColumn()===4,'atomic quota');echo "Concurrent quota: PASS\n";exit;}
if($mode==='kill'){denied(fn()=>$engine->handle($a,payload(['policy_revision'=>3])),'paused');echo "Kill switch: PASS\n";exit;}
$first=$engine->handle($a,$raw=payload());check($first['action_authorized']===false,'no authorization');
denied(fn()=>$engine->handle($a,$raw),'duplicate_request');
denied(fn()=>$engine->handle(new Actor($other,1,'owner'),payload()),'tenant_mismatch');
denied(fn()=>$engine->handle(new Actor($t,1,'viewer'),payload()),'forbidden');
denied(fn()=>$engine->handle(new Actor($t,1,'staff'),payload(['intent'=>'skill.preview','skill'=>'smart-quote'])),'forbidden');
denied(fn()=>$engine->handle($a,payload(['policy_revision'=>1])),'stale_policy');
$broken=new Engine(new Ledger($db),new Gateway(new class implements Provider{public function respond(array $r):array{throw new RuntimeException('fixture failure');}}));
denied(fn()=>$broken->handle($a,payload()),'provider_invalid');
$second=$engine->handle($a,payload(['intent'=>'cleaning.safety']));check($second['code']==='safety_handoff','safety');
$third=$engine->handle($a,payload(['intent'=>'skill.preview','skill'=>'smart-quote']));check($third['bridge']['executed']===false,'bridge');
foreach(['helena_requests','helena_audit_events','helena_evaluations','helena_usage'] as $table)check((int)$db->query('SELECT count(*) FROM helena.'.$table)->fetchColumn()===3,'atomic records '.$table);
foreach(["UPDATE helena.helena_settings SET enabled=false","DELETE FROM helena.helena_requests","TRUNCATE helena.helena_usage","CREATE TABLE helena.bad(id int)","INSERT INTO helena.helena_usage(request_id,actor_id,units) VALUES ('00000000-0000-4000-a000-000000000000',1,1)"] as $sql){try{$db->exec($sql);throw new RuntimeException('forbidden SQL accepted');}catch(PDOException $e){check(in_array($e->getCode(),['42501','23503'],true),'unexpected SQL rejection');}}
echo "Persistent audit, isolation, RBAC, idempotency rejection, rollback and ACL: PASS\n";
