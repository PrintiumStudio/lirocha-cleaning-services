<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Orchestrator.php';
require_once __DIR__.'/../src/MemoryLedger.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Orchestration\{OC,ProviderRegistry,CostPolicy,QuotaLedger,RequestQueue,Router,FixtureProvider,Orchestrator,MemoryLedger};
function ck(bool $x,string $m):void{if(!$x)throw new RuntimeException($m);}
function deny(callable $f,string $code):void{try{$f();}catch(Denied $e){ck($e->reason===$code,'unexpected denial '.$e->reason);return;}throw new RuntimeException('expected '.$code);}
function uid():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);}
function db(string $role):PDO{$side=getenv('SIDE');$central=$role==='control';$user=$central?'api_tenant_'.$side:match($role){'memory'=>'memory_runtime','reader'=>'knowledge_reader','curator'=>'knowledge_curator'};$secret=$central?'control_'.$side:$side.'_'.$role;
 return new PDO('pgsql:host='.($central?'control':$side).';dbname='.($central?'helena_control':'helena_lab'),$user,trim(file_get_contents('/run/secrets/'.$secret)),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
function actor(int $id=1,string $role='owner'):Actor{return new Actor(getenv('HELENA_TENANT'),$id,$role);}
function request(array $x=[]):array{return array_replace(['id'=>uid(),'purpose'=>'cleaning.help','locale'=>'en-US','input_tokens'=>20,'max_output_tokens'=>30,'retain_summary'=>false],$x);}
function orch(array $out=[]):Orchestrator{$d=db('control');return new Orchestrator(db('memory'),new RequestQueue($d),new QuotaLedger($d),new Router(),new FixtureProvider($out),new ProviderRegistry(),new CostPolicy());}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 $a=actor();$o=orch();$q=request();ck($o->enqueue($a,OC::json($q))['state']==='queued','enqueue');ck($o->enqueue($a,OC::json($q))['state']==='queued','idempotent enqueue');$r=$o->tick($a,$q['id']);ck($r['state']==='complete'&&$r['provider']==='fixture-local'&&$r['actual_micro']===0,'eligible local cost');ck($o->tick($a,$q['id'])['state']==='complete','no duplicate execution');
 $q=request(['purpose'=>'cleaning.safety']);$o=orch(['fixture-a'=>'rate_limited']);$o->enqueue($a,OC::json($q));$r=$o->tick($a,$q['id']);ck($r['state']==='queued'&&$r['provider']==='fixture-a','safe failure');$r=$o->tick($a,$q['id']);ck($r['state']==='complete'&&$r['provider']==='fixture-b'&&$r['actual_micro']===60,'authorized fallback');
 $q=request(['purpose'=>'cleaning.help']);$o=orch(['fixture-local'=>'unknown']);$o->enqueue($a,OC::json($q));$r=$o->tick($a,$q['id']);ck($r['state']==='unknown','uncertain state');ck($o->tick($a,$q['id'])['state']==='unknown','no unknown retry');
 $l=new QuotaLedger(db('control'));$s=$l->reconcile($q['id'],$r['attempt'],10);ck($s['state']==='failed'&&$s['actual_tokens']===10,'explicit reconcile');ck(($l->reconcile($q['id'],$r['attempt'],10)['duplicate']??false)===true,'no double refund');
 echo "Routing, cost, safe failover, circuit cooldown, unknown reconciliation and idempotency: PASS\n";
}
