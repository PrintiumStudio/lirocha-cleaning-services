<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class MemoryLedger{
 public function __construct(private readonly PDO $db){}
 public function query(string $sql,array $args=[]):\PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 public function tx(Actor $a,callable $fn,bool $owner=false,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('memory_unavailable');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->query('SELECT pg_advisory_xact_lock(771203)');OC::actor($this->db,$a,$owner,$active);$r=$fn();$this->db->commit();return $r;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('memory_unavailable');}
 }
 public function record(Actor $a,array $q,array $result,int $ttl=3600):void{
  $q=OC::request(OC::json($q));OC::integer($ttl,1,3600);
  if(($result['state']??null)!=='complete'||($result['id']??null)!==$q['id']||($result['purpose']??null)!==$q['purpose']||!in_array($result['provider']??null,OC::PROVIDERS,true))throw new Denied('memory_invalid');
  $this->tx($a,function()use($a,$q,$result,$ttl){
   // No arbitrary text, raw prompt, PII or hidden reasoning accepted. Fixed synthetic summaries only.
   $summary=$q['retain_summary']?match($q['purpose']){'cleaning.help'=>'synthetic_help','cleaning.safety'=>'synthetic_safety_handoff','skill.preview'=>'synthetic_preview'}:null;
   $this->query("INSERT INTO memory.interaction_memory(id,actor_id,purpose,locale,provider,model_version,question_summary,response_summary,decision_code,expires_at) VALUES (?,?,?,?,?,'fixture-v1',?,?,'validated_fixture',clock_timestamp()+make_interval(secs=>?))",[$q['id'],$a->id,$q['purpose'],$q['locale'],$result['provider'],$summary,$summary,$ttl]);
   $this->query("INSERT INTO memory.memory_audit(object_id,event) VALUES (?,'recorded')",[$q['id']]);
  });
 }
 public function read(Actor $a,string $id):?array{
  OC::id($id);return $this->tx($a,function()use($a,$id){$r=$this->query('SELECT * FROM memory.interaction_memory WHERE id=? AND (actor_id=? OR CAST(? AS boolean)) AND expires_at>clock_timestamp()',[$id,$a->id,$a->role==='owner'?'true':'false'])->fetch(PDO::FETCH_ASSOC);return $r?:null;});
 }
 public function feedback(Actor $a,string $id,string $rating):void{
  OC::id($id);if(!in_array($rating,['useful','not_useful'],true))throw new Denied('memory_invalid');
  $this->tx($a,function()use($a,$id,$rating){
   if(!$this->query('SELECT 1 FROM memory.interaction_memory WHERE id=? AND actor_id=? AND expires_at>clock_timestamp()',[$id,$a->id])->fetchColumn())throw new Denied('memory_forbidden');
   $this->query('INSERT INTO memory.interaction_feedback(interaction_id,actor_id,rating) VALUES (?,?,?)',[$id,$a->id,$rating]);
   $this->query("INSERT INTO memory.memory_audit(object_id,event) VALUES (?,'feedback')",[$id]);
  });
 }
 public function purge(Actor $a,?string $id=null):int{
  if($id!==null)OC::id($id);
  return $this->tx($a,function()use($id){
   $rows=$id===null?$this->query('SELECT id FROM memory.interaction_memory WHERE expires_at<=clock_timestamp() ORDER BY id LIMIT 100')->fetchAll(PDO::FETCH_COLUMN):$this->query('SELECT id FROM memory.interaction_memory WHERE id=?',[$id])->fetchAll(PDO::FETCH_COLUMN);
   foreach($rows as $x){$this->query('DELETE FROM memory.interaction_memory WHERE id=?',[$x]);$this->query("INSERT INTO memory.memory_audit(object_id,event) VALUES (?,'purged')",[$x]);}
   return count($rows);
  },true,false);
 }
}
