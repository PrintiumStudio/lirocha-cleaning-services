<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/../../orchestration/src/Orchestrator.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Orchestration\{Orchestrator,QuotaLedger,OC};
final class OrchestrationBridge{
 public function __construct(private readonly Orchestrator $orchestrator,private readonly QuotaLedger $ledger){}
 public function complete(Actor $a,string $id,string $template,string $locale):void{
  // Existing cleaning-help/safety evaluation only, no invented research intent or raw research data.
  $purpose=$template==='safety'?'cleaning.safety':'cleaning.help';
  $q=['id'=>$id,'purpose'=>$purpose,'locale'=>$locale,'input_tokens'=>20,'max_output_tokens'=>30,'retain_summary'=>false];
  $this->orchestrator->enqueue($a,OC::json($q));
  $r=$this->ledger->status($id);
  if(($r['purpose']??null)!==$purpose)throw new Denied('research_assistance_pending');
  if($r['state']==='queued')$r=$this->orchestrator->tick($a,$id);
  if($r['state']!=='complete')throw new Denied('research_assistance_pending');
 }
}
