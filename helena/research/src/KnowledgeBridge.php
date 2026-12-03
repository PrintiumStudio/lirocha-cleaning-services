<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/ResearchStore.php';
require_once __DIR__.'/../../knowledge/src/DocumentStore.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Knowledge\{DocumentStore,KnowledgeContract};
use PDO;
final class KnowledgeBridge{
 public function __construct(private readonly ResearchStore $research,private readonly DocumentStore $store,private readonly PDO $curator){}
 public function draft(Actor $a,string $id):array{
  RC::id($id);
  return $this->research->tx($a,function()use($a,$id){
   $r=$this->research->artifact($id);$v=$this->research->checkArtifact($r);$m=$v['metadata'];
   $review=$this->research->q('SELECT decision FROM research.research_reviews WHERE artifact_id=? ORDER BY seq DESC LIMIT 1',[$id])->fetchColumn();
   $ass=$this->research->q('SELECT eligible,assisted FROM research.research_assessments WHERE artifact_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
   if($review!=='approve'||!$ass||$ass['eligible']!==true||!$v['assessment']['eligible']||($r['assist']===true&&$ass['assisted']!==true))throw new Denied('research_quarantine');
   $title=$m['title'];$chunks=$v['chunks'];$expiry=$m['expires_at'];
   $q=$this->curator->prepare('SELECT v.title,v.locale,v.content_sha256,d.source_id,d.category FROM knowledge.knowledge_versions v JOIN knowledge.knowledge_documents d ON d.id=v.document_id WHERE v.document_id=? AND v.version=1');$q->execute([$id]);$old=$q->fetch(PDO::FETCH_ASSOC);
   $hash=KnowledgeContract::digest($title,$m['locale'],$expiry,$chunks);
   if($old){
    if($old['source_id']!==$r['source_id']||$old['category']!==$m['category']||$old['title']!==$title||$old['locale']!==$m['locale']||!hash_equals($old['content_sha256'],$hash))throw new Denied('research_draft_conflict');
   }else $this->store->publishCandidate($a,$id,$r['source_id'],$m['category'],0,$title,$m['locale'],$expiry,$chunks);
   $this->research->event($id,'draft_linked',$a->id);
   return ['document_id'=>$id,'version'=>1,'automatic_approval'=>false,'synthetic'=>true];
  });
 }
}
