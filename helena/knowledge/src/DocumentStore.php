<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/SourceRegistry.php';
require_once __DIR__.'/ReviewPolicy.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class DocumentStore{
 public function __construct(private readonly PDO $db,private readonly SourceRegistry $registry){}
 private function q(string $sql,array $args=[]):\PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 private function tx(Actor $actor,callable $fn):mixed{
  if($this->db->inTransaction())throw new Denied('knowledge_storage');
  try{
   $this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");
   $this->q('SELECT pg_advisory_xact_lock(771202)');
   KnowledgeContract::actor($this->db,$actor,true);$out=$fn();$this->db->commit();return $out;
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('knowledge_storage');}
 }
 public function publishCandidate(Actor $a,string $id,string $source,string $category,int $expected,string $title,string $locale,string $expiry,array $chunks):int{
  KnowledgeContract::id($id);$url=$this->registry->url($source);
  if(!in_array($category,KnowledgeContract::CATEGORIES,true)||$expected<0||$expected>=10000)throw new Denied('knowledge_invalid');
  $title=KnowledgeContract::text($title,200);$locale=KnowledgeContract::lang($locale);$expiry=KnowledgeContract::expiry($expiry);$chunks=KnowledgeContract::chunks($chunks);
  return $this->tx($a,function()use($a,$id,$source,$category,$expected,$title,$locale,$expiry,$chunks,$url){
   $s=$this->q('SELECT canonical_url,enabled FROM knowledge.knowledge_sources WHERE id=?',[$source])->fetch(PDO::FETCH_ASSOC);
   if(!$s||$s['canonical_url']!==$url||$s['enabled']!==true)throw new Denied('source_invalid');
   $d=$this->q('SELECT source_id,category FROM knowledge.knowledge_documents WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
   if(!$d){
    if($expected!==0)throw new Denied('version_conflict');
    $this->q('INSERT INTO knowledge.knowledge_documents(id,source_id,category) VALUES (?,?,?)',[$id,$source,$category]);
   }elseif($d['source_id']!==$source||$d['category']!==$category)throw new Denied('version_conflict');
   $latest=(int)$this->q('SELECT COALESCE(max(version),0) FROM knowledge.knowledge_versions WHERE document_id=?',[$id])->fetchColumn();
   if($latest!==$expected)throw new Denied('version_conflict');
   $v=$latest+1;$hash=KnowledgeContract::digest($title,$locale,$expiry,$chunks);
   $this->q('INSERT INTO knowledge.knowledge_versions(document_id,version,title,locale,expires_at,author_id,content_sha256,chunk_count) VALUES (?,?,?,?,?,?,?,?)',[$id,$v,$title,$locale,$expiry,$a->id,$hash,count($chunks)]);
   foreach($chunks as $i=>$body)$this->q('INSERT INTO knowledge.knowledge_chunks(document_id,version,locale,ordinal,body) VALUES (?,?,?,?,?)',[$id,$v,$locale,$i+1,$body]);
   $this->q("INSERT INTO knowledge.knowledge_audit(document_id,version,actor_id,event) VALUES (?,?,?,'candidate')",[$id,$v,$a->id]);
   return $v;
  });
 }
 public function review(Actor $a,string $id,int $version,string $decision):void{
  KnowledgeContract::id($id);KnowledgeContract::version($version);
  $this->tx($a,function()use($a,$id,$version,$decision){
   $v=$this->q("SELECT v.*,to_char(v.expires_at AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS expiry,v.expires_at>statement_timestamp() AS fresh,s.enabled,s.canonical_url,s.id AS source_id FROM knowledge.knowledge_versions v JOIN knowledge.knowledge_documents d ON d.id=v.document_id JOIN knowledge.knowledge_sources s ON s.id=d.source_id WHERE v.document_id=? AND v.version=?",[$id,$version])->fetch(PDO::FETCH_ASSOC);
   if(!$v)throw new Denied('version_conflict');
   if($v['canonical_url']!==$this->registry->url($v['source_id']))throw new Denied('source_invalid');
   $latest=(int)$this->q('SELECT max(version) FROM knowledge.knowledge_versions WHERE document_id=?',[$id])->fetchColumn();
   if($latest!==$version)throw new Denied('version_conflict');
   $last=$this->q('SELECT decision,seq FROM knowledge.knowledge_reviews WHERE document_id=? AND version=? ORDER BY seq DESC LIMIT 1',[$id,$version])->fetch(PDO::FETCH_ASSOC);
   ReviewPolicy::check((int)$v['author_id'],$a->id,$last?$last['decision']:null,$decision,$v['fresh']===true,$v['enabled']===true);
   $chunks=$this->q('SELECT body FROM knowledge.knowledge_chunks WHERE document_id=? AND version=? ORDER BY ordinal',[$id,$version])->fetchAll(PDO::FETCH_COLUMN);
   if(count($chunks)!==(int)$v['chunk_count']||!hash_equals($v['content_sha256'],KnowledgeContract::digest($v['title'],$v['locale'],$v['expiry'],$chunks)))throw new Denied('content_integrity');
   $seq=$last?(int)$last['seq']+1:1;
   $this->q('INSERT INTO knowledge.knowledge_reviews(document_id,version,seq,reviewer_id,decision) VALUES (?,?,?,?,?)',[$id,$version,$seq,$a->id,$decision]);
   $this->q('INSERT INTO knowledge.knowledge_audit(document_id,version,actor_id,event) VALUES (?,?,?,?)',[$id,$version,$a->id,$decision]);
  });
 }
}
