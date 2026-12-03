<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class Retriever{
 public function __construct(private readonly PDO $db){}
 public function search(Actor $actor,string $raw):array{
  $q=KnowledgeContract::search($raw);
  if($this->db->inTransaction())throw new Denied('knowledge_storage');
  try{
   $this->db->beginTransaction();
   $this->db->exec("SET TRANSACTION READ ONLY; SET LOCAL statement_timeout='3s'; SET LOCAL lock_timeout='2s'");
   KnowledgeContract::actor($this->db,$actor);
   $s=$this->db->prepare('WITH input AS (SELECT plainto_tsquery(CAST(? AS regconfig),?) AS terms) SELECT document_id,version,ordinal,title,locale,category,source_id,canonical_url,content_sha256,body,ts_rank_cd(search_vector,input.terms) AS score FROM knowledge.approved_chunks CROSS JOIN input WHERE locale=? AND search_vector @@ input.terms ORDER BY score DESC,document_id,ordinal LIMIT ?');
   $s->bindValue(1,KnowledgeContract::LANG[$q['locale']]);$s->bindValue(2,$q['query']);$s->bindValue(3,$q['locale']);$s->bindValue(4,$q['limit'],PDO::PARAM_INT);$s->execute();
   $rows=$s->fetchAll(PDO::FETCH_ASSOC);$this->db->commit();return $rows;
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('knowledge_storage');}
 }
}
