<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/QuotaLedger.php';
require_once __DIR__.'/Router.php';
require_once __DIR__.'/RequestQueue.php';
require_once __DIR__.'/CircuitBreaker.php';
require_once __DIR__.'/FixtureProvider.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class Orchestrator{
 public function __construct(private readonly PDO $tenant,private readonly RequestQueue $queue,private readonly QuotaLedger $ledger,private readonly Router $router,private readonly FixtureProvider $fixture,private readonly ProviderRegistry $registry,private readonly CostPolicy $policy){}
 public function enqueue(Actor $a,string $raw):array{
  OC::actor($this->tenant,$a);$q=OC::request($raw);
  if($q['purpose']==='skill.preview'&&$a->role!=='owner')throw new Denied('orchestration_forbidden');
  return $this->queue->enqueue($q);
 }
 // Explicit trusted worker tick only; jobs use synthetic metadata, no customer text or network.
 public function tick(Actor $a,string $id):array{
  OC::actor($this->tenant,$a,true);$state=$this->ledger->status($id);
  if($state['state']!=='queued')return $state;
  $r=$this->ledger->reserve($id,$this->router->candidates($state['purpose']));
  if(($r['state']??'')!=='reserved')return $r;
  try{
   OC::actor($this->tenant,$a,true);
   $p=$this->registry->get($r['provider']);
   if($p['price_version']!==$r['price_version']||$p['price_micro']*$r['reserved_tokens']!==$r['reserved_micro'])throw new Denied('price_mismatch');
   $answer=CircuitBreaker::validate($this->fixture->invoke($r['provider'],$r['reserved_tokens']),$r['reserved_tokens']);
  }catch(\Throwable){$answer=['outcome'=>'unknown','tokens'=>0,'retry_after'=>0];}
  return $this->ledger->finish($id,$r['attempt'],$answer);
 }
}
