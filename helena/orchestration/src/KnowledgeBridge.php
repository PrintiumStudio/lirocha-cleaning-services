<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/LearningReview.php';
require_once __DIR__.'/../../knowledge/src/DocumentStore.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Knowledge\{DocumentStore,KnowledgeContract};
use PDO;
final class KnowledgeBridge{
 public function __construct(private readonly MemoryLedger $memory,private readonly LearningReview $learning,private readonly DocumentStore $store,private readonly PDO $curator){}
 public function draft(Actor $a,string $id):array{
  OC::id($id);
  return $this->memory->tx($a,function()use($a,$id){
   $c=$this->memory->query("SELECT c.* FROM memory.learning_candidates c JOIN memory.interaction_memory m ON m.id=c.interaction_id WHERE c.id=? AND m.expires_at>clock_timestamp() AND (SELECT decision FROM memory.learning_reviews r WHERE r.candidate_id=c.id ORDER BY seq DESC LIMIT 1)='approve'",[$id])->fetch(PDO::FETCH_ASSOC);
   if(!$c)throw new Denied('learning_not_approved');
   $r=$this->learning->evidence($a,$c);
   // Stable candidate UUID as new draft UUID; no change to original source document.
   $title='Synthetic reviewed excerpt';$chunks=[$r['body']];
   $q=$this->curator->prepare("SELECT v.title,v.locale,v.content_sha256,to_char(v.expires_at AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') expiry,d.source_id,d.category FROM knowledge.knowledge_versions v JOIN knowledge.knowledge_documents d ON d.id=v.document_id WHERE v.document_id=? AND v.version=1");$q->execute([$id]);$existing=$q->fetch(PDO::FETCH_ASSOC);
   if($existing){
    if($existing['source_id']!==$r['source_id']||$existing['category']!==$r['category']||$existing['title']!==$title||$existing['locale']!==$r['locale']||!hash_equals($existing['content_sha256'],KnowledgeContract::digest($title,$r['locale'],$existing['expiry'],$chunks)))throw new Denied('draft_conflict');
   }else{
    $this->store->publishCandidate($a,$id,$r['source_id'],$r['category'],0,$title,$r['locale'],gmdate('Y-m-d\TH:i:s\Z',time()+3600),$chunks);
   }
   $this->memory->query("INSERT INTO memory.memory_audit(object_id,event) VALUES (?,'draft_linked') ON CONFLICT(object_id,event) DO NOTHING",[$id]);
   return ['document_id'=>$id,'version'=>1,'automatic_approval'=>false,'state'=>'draft_linked'];
  },true);
 }
}
