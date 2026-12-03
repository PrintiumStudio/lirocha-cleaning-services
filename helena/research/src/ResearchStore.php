<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/SourceRegistry.php';
require_once __DIR__.'/Provenance.php';
require_once __DIR__.'/EvidencePolicy.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class ResearchStore{
 public function __construct(private readonly PDO $db,private readonly SourceRegistry $sources){RC::policy();}
 public function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
 public function tx(Actor $a,callable $fn,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('research_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771205)');RC::actor($this->db,$a,$active);$r=$fn();$this->db->commit();return $r;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('research_storage');}
 }
 public function source(string $id):array{return $this->sources->fixture($this->db,$id);}
 public function event(string $id,string $event,int $actor):void{$this->q('INSERT INTO research.research_audit(object_id,event,actor_id) VALUES (?,?,?) ON CONFLICT(object_id,event) DO NOTHING',[$id,$event,$actor]);}
 public function artifact(string $id):array{
  $r=$this->q('SELECT a.*,j.assist,j.template,j.actor_id,j.locale AS job_locale FROM research.research_artifacts a JOIN research.research_jobs j ON j.id=a.job_id WHERE a.id=?',[$id])->fetch(PDO::FETCH_ASSOC);
  if(!$r)throw new Denied('research_not_found');return $r;
 }
 public function checkArtifact(array $r):array{
  $s=$this->source($r['source_id']);
  $m=json_decode($r['metadata'],true,12,JSON_THROW_ON_ERROR);
  // Restore canonical key order from original stored text JSON; raw body position is immaterial to metadata digest.
  if(!hash_equals($r['metadata_sha256'],hash('sha256',RC::json($m))))throw new Denied('research_integrity');
  // Re-extraction after retrieval uses recorded bytes, not new timestamp validation.
  if($m['url']!==$s['url']||$m['locale']!==$r['job_locale']||$m['synthetic']!==true)throw new Denied('research_integrity');
  $x=Extractor::extract($m['mime'],$r['raw_body']);
  if(!hash_equals($r['raw_sha256'],$x['raw_sha256'])||!hash_equals($r['normalized_sha256'],$x['normalized_sha256']))throw new Denied('research_integrity');
  $rows=$this->q('SELECT ordinal,start_byte,length_bytes,body,sha256 FROM research.research_excerpts WHERE artifact_id=? ORDER BY ordinal',[$r['id']])->fetchAll(PDO::FETCH_ASSOC);
  if(count($rows)!==count($x['excerpts']))throw new Denied('research_integrity');
  foreach($rows as $i=>$e){$z=$x['excerpts'][$i];if((int)$e['ordinal']!==$z['ordinal']||(int)$e['start_byte']!==$z['start']||(int)$e['length_bytes']!==$z['length']||$e['body']!==$z['body']||!hash_equals($e['sha256'],$z['sha256']))throw new Denied('research_integrity');}
  return ['metadata'=>$m,'chunks'=>array_column($rows,'body'),'assessment'=>EvidencePolicy::assess($m)];
 }
 public function assess(Actor $a,string $id,?OrchestrationBridge $bridge=null):array{
  RC::id($id);
  return $this->tx($a,function()use($a,$id,$bridge){
   $r=$this->artifact($id);$v=$this->checkArtifact($r);$e=$v['assessment'];
   $old=$this->q('SELECT eligible,reason,assisted FROM research.research_assessments WHERE artifact_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
   if($old)return ['eligible'=>$old['eligible']===true&&$e['eligible'],'reason'=>$e['eligible']?$old['reason']:$e['reason'],'assisted'=>$old['assisted']===true];
   if($r['assist']===true){
    if(!$bridge)throw new Denied('research_assistance_required');
    $bridge->complete($a,$id,$r['template'],$r['job_locale']);
   }
   $this->q('INSERT INTO research.research_assessments(artifact_id,eligible,reason,evidence_rank,assisted) VALUES (?,CAST(? AS boolean),?,?,CAST(? AS boolean))',[$id,$e['eligible']?'true':'false',$e['reason'],$e['rank'],$r['assist']?'true':'false']);
   $this->event($id,'assessed',$a->id);
   return ['eligible'=>$e['eligible'],'reason'=>$e['reason'],'assisted'=>$r['assist']===true];
  });
 }
 public function review(Actor $a,string $id,string $decision):void{
  RC::id($id);if(!in_array($decision,['approve','reject','revoke'],true))throw new Denied('research_invalid');
  $this->tx($a,function()use($a,$id,$decision){
   $r=$this->artifact($id);
   if((int)$r['actor_id']===$a->id)throw new Denied('independent_review_required');
   $last=$this->q('SELECT decision FROM research.research_reviews WHERE artifact_id=? ORDER BY seq DESC LIMIT 1',[$id])->fetchColumn();
   if(!($last===false&&in_array($decision,['approve','reject'],true))&&!($last==='approve'&&$decision==='revoke'))throw new Denied('review_conflict');
   if($decision==='approve'){
    $v=$this->checkArtifact($r);
    $ass=$this->q('SELECT eligible,assisted FROM research.research_assessments WHERE artifact_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
    if(!$ass||$ass['eligible']!==true||!$v['assessment']['eligible']||($r['assist']===true&&$ass['assisted']!==true))throw new Denied('research_quarantine');
   }
   $this->q('INSERT INTO research.research_reviews(artifact_id,seq,reviewer_id,decision) VALUES (?,?,?,?)',[$id,$last===false?1:2,$a->id,$decision]);
   $this->event($id,$decision,$a->id);
   if($decision==='revoke'&&$this->q("SELECT 1 FROM research.research_audit WHERE object_id=? AND event='draft_linked'",[$id])->fetchColumn())$this->event($id,'recall_pending',$a->id);
  },$decision!=='revoke');
 }
}
