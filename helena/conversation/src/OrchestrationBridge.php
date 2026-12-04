<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../orchestration/src/Orchestrator.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Orchestration\{Orchestrator,QuotaLedger,OC};
final class OrchestrationBridge{
 public function __construct(private readonly Orchestrator $orch,private readonly QuotaLedger $ledger){}
 public function enqueue(Actor $a,string $id,string $intent,string $locale):string{
  $child=VC::child($id,'assistance');$purpose=$intent==='chemical.safety'?'cleaning.safety':'cleaning.help';
  $this->orch->enqueue($a,OC::json(['id'=>$child,'purpose'=>$purpose,'locale'=>$locale,'input_tokens'=>20,'max_output_tokens'=>30,'retain_summary'=>false]));
  $r=$this->ledger->status($child);
  if(($r['purpose']??null)!==$purpose)throw new Denied('conversation_assistance');
  return $this->state($r);
 }
 public function tick(Actor $a,string $id):string{
  if($a->role!=='owner')throw new Denied('conversation_forbidden');
  $child=VC::child($id,'assistance');$r=$this->ledger->status($child);
  if($r['state']==='queued')$r=$this->orch->tick($a,$child);
  return $this->state($r);
 }
 private function state(array $r):string{
  return match($r['state']??null){'complete'=>'complete','queued','reserved'=>'pending','unknown'=>'unknown',default=>'denied'};
 }
}
