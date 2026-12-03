<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/MemoryLedger.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class LearningReview{
 public function __construct(private readonly MemoryLedger $memory,private readonly PDO $reader){}
 public function propose(Actor $a,string $id,string $interaction,string $document,int $version,int $ordinal):void{
  foreach([$id,$interaction,$document] as $v)OC::id($v);OC::integer($version,1,10000);OC::integer($ordinal,1,8);
  OC::actor($this->reader,$a,true);
  $s=$this->reader->prepare('SELECT document_id,version,ordinal,title,locale,category,source_id,content_sha256,body FROM knowledge.approved_chunks WHERE document_id=? AND version=? AND ordinal=?');$s->execute([$document,$version,$ordinal]);$ref=$s->fetch(PDO::FETCH_ASSOC);
  if(!$ref)throw new Denied('evidence_unavailable');
  // Exact approved HAI02 excerpt only, never model output. The pending draft is not a new scientific finding.
  $this->memory->tx($a,function()use($a,$id,$interaction,$ref){
   if(!$this->memory->query('SELECT 1 FROM memory.interaction_memory WHERE id=? AND expires_at>clock_timestamp()',[$interaction])->fetchColumn())throw new Denied('memory_invalid');
   if($this->memory->query('SELECT 1 FROM memory.learning_candidates WHERE source_document=? AND source_version=? AND source_ordinal=?',[$ref['document_id'],$ref['version'],$ref['ordinal']])->fetchColumn())throw new Denied('duplicate_candidate');
   $this->memory->query('INSERT INTO memory.learning_candidates(id,interaction_id,author_id,source_document,source_version,source_ordinal,source_id,source_hash,excerpt_hash) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$interaction,$a->id,$ref['document_id'],$ref['version'],$ref['ordinal'],$ref['source_id'],$ref['content_sha256'],hash('sha256',$ref['body'])]);
   $this->memory->query("INSERT INTO memory.memory_audit(object_id,event) VALUES (?,'candidate')",[$id]);
  },true);
 }
 public function review(Actor $a,string $id,string $decision):void{
  OC::id($id);if(!in_array($decision,['approve','reject','revoke'],true))throw new Denied('learning_invalid');
  $this->memory->tx($a,function()use($a,$id,$decision){
   $c=$this->memory->query('SELECT c.* FROM memory.learning_candidates c JOIN memory.interaction_memory m ON m.id=c.interaction_id WHERE c.id=? AND m.expires_at>clock_timestamp()',[$id])->fetch(PDO::FETCH_ASSOC);
   if(!$c)throw new Denied('learning_invalid');
   if((int)$c['author_id']===$a->id)throw new Denied('independent_review_required');
   $last=$this->memory->query('SELECT decision FROM memory.learning_reviews WHERE candidate_id=? ORDER BY seq DESC LIMIT 1',[$id])->fetchColumn();
   if(!($last===false&&in_array($decision,['approve','reject'],true))&&!($last==='approve'&&$decision==='revoke'))throw new Denied('review_conflict');
   if($decision==='approve')$this->evidence($a,$c);
   $this->memory->query('INSERT INTO memory.learning_reviews(candidate_id,seq,reviewer_id,decision) VALUES (?,?,?,?)',[$id,$last===false?1:2,$a->id,$decision]);
   $this->memory->query('INSERT INTO memory.memory_audit(object_id,event) VALUES (?,?)',[$id,$decision]);
  },true);
 }
 public function evidence(Actor $a,array $c):array{
  OC::actor($this->reader,$a,true);$q=$this->reader->prepare('SELECT * FROM knowledge.approved_chunks WHERE document_id=? AND version=? AND ordinal=?');$q->execute([$c['source_document'],$c['source_version'],$c['source_ordinal']]);$r=$q->fetch(PDO::FETCH_ASSOC);
  if(!$r||$r['source_id']!==$c['source_id']||!hash_equals($c['source_hash'],$r['content_sha256'])||!hash_equals($c['excerpt_hash'],hash('sha256',$r['body'])))throw new Denied('evidence_unavailable');
  return $r;
 }
}
