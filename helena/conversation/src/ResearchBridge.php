<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/EvidencePolicy.php';
require_once __DIR__.'/../../research/src/ResearchQueue.php';
require_once __DIR__.'/../../chemical/src/EvidenceBridge.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Research\{ResearchStore,ResearchQueue,RC};
use Synmeron\Helena\Chemical\EvidenceBridge as ChemicalEvidence;
final class ResearchBridge{
 public function __construct(private readonly ResearchQueue $queue,private readonly ResearchStore $store,private readonly ChemicalEvidence $evidence){}
 public function enqueue(Actor $a,string $id,string $template,string $locale):string{
  if($a->role!=='owner')throw new Denied('conversation_forbidden');
  $r=$this->queue->enqueue($a,RC::json(['id'=>VC::child($id,'research'),'template'=>$template,'locale'=>$locale,'assist'=>false]));
  if(($r['state']??null)!=='queued')throw new Denied('conversation_research');
  return 'pending';
 }
 public function verify(Actor $a,array $r):void{
  if($r['source_id']!=='fixture-safety')throw new Denied('conversation_evidence');
  try{
   $z=$this->store->artifact($r['document_id']);
   $this->evidence->verify($a,['artifact'=>$r['document_id'],'metadata_sha256'=>$z['metadata_sha256'],'raw_sha256'=>$z['raw_sha256'],'document'=>$r['document_id'],'version'=>$r['version'],'chunk'=>$r['chunk'],'document_sha256'=>$r['sha256'],'excerpt_sha256'=>$r['excerpt_sha256'],'locale'=>$r['locale']]);
  }catch(\Throwable){throw new Denied('conversation_evidence');}
 }
}
