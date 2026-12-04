<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/MemoryPolicy.php';
require_once __DIR__.'/PrivacyPolicy.php';
require_once __DIR__.'/ResponseComposer.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class SessionStore{
 public function __construct(private readonly PDO $db){VC::policy();}
 public function q(string $sql,array $args=[]):\PDOStatement{$p=$this->db->prepare($sql);$p->execute($args);return $p;}
 public function tx(Actor $a,callable $fn,bool $active=true,bool $owner=false):mixed{
  if($this->db->inTransaction())throw new Denied('conversation_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771208)');$rev=VC::actor($this->db,$a,$active,$owner);$r=$fn($rev);$this->db->commit();return $r;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('conversation_storage');}
 }
 private function owned(Actor $a,string $id):array{
  $s=$this->q('SELECT *,state=\'open\' AND hard_expires_at>statement_timestamp() AND last_at>statement_timestamp()-interval \'30 minutes\' AS fresh FROM conversation.conversation_sessions WHERE id=? AND actor_id=?',[$id,$a->id])->fetch(PDO::FETCH_ASSOC);
  if(!$s)throw new Denied('conversation_not_found');return $s;
 }
 private function current(Actor $a,string $id,int $revision):array{
  $s=$this->owned($a,$id);if($s['fresh']!==true)throw new Denied('conversation_expired');if((int)$s['policy_revision']!==$revision)throw new Denied('stale_policy');return $s;
 }
 private function audit(string $sid,string $event):void{$this->q('INSERT INTO conversation.conversation_audit(session_id,event) VALUES (?,?)',[$sid,$event]);}
 public function open(Actor $a,string $id,string $locale):void{
  VC::id($id);VC::one($locale,VC::LOCALES);
  $this->tx($a,function(int $rev)use($a,$id,$locale){
   $where="state='open' AND hard_expires_at>statement_timestamp() AND last_at>statement_timestamp()-interval '30 minutes'";
   if((int)$this->q("SELECT count(*) FROM conversation.conversation_sessions WHERE $where AND actor_id=?",[$a->id])->fetchColumn()>=3||(int)$this->q("SELECT count(*) FROM conversation.conversation_sessions WHERE $where")->fetchColumn()>=100)throw new Denied('conversation_limit');
   if($this->q('SELECT 1 FROM conversation.conversation_sessions WHERE id=?',[$id])->fetchColumn())throw new Denied('conversation_conflict');
   $this->q("INSERT INTO conversation.conversation_sessions(id,actor_id,locale,policy_revision,hard_expires_at) VALUES (?,?,?,?,statement_timestamp()+interval '24 hours')",[$id,$a->id,$locale,$rev]);$this->audit($id,'open');
  });
 }
 public function locale(Actor $a,string $id):string{
  return $this->tx($a,fn($rev)=>$this->current($a,$id,$rev)['locale']);
 }
 private function consented(string $sid):bool{return $this->q('SELECT decision FROM conversation.conversation_consents WHERE session_id=? ORDER BY seq DESC LIMIT 1',[$sid])->fetchColumn()==='grant';}
 public function consent(Actor $a,string $sid,bool $grant):void{
  VC::id($sid);$this->tx($a,function(int $rev)use($a,$sid,$grant){
   if($grant)$this->current($a,$sid,$rev);else $this->owned($a,$sid);
   $n=(int)$this->q('SELECT COALESCE(max(seq),0) FROM conversation.conversation_consents WHERE session_id=?',[$sid])->fetchColumn();
   if($grant&&$n>=19)throw new Denied('conversation_limit');
   if($this->consented($sid)===$grant){if(!$grant)$this->q('SELECT conversation.clear_memory(?,?,?)',[$a->tenant,$a->id,$sid]);return;}
   $this->q('INSERT INTO conversation.conversation_consents(session_id,seq,decision) VALUES (?,?,?)',[$sid,$n+1,$grant?'grant':'revoke']);
   if(!$grant)$this->q('SELECT conversation.clear_memory(?,?,?)',[$a->tenant,$a->id,$sid]);$this->audit($sid,$grant?'consent_grant':'consent_revoke');
  },$grant);
 }
 public function close(Actor $a,string $sid):void{
  VC::id($sid);$this->tx($a,function()use($a,$sid){$s=$this->owned($a,$sid);if($s['state']==='closed')return;$this->q("UPDATE conversation.conversation_sessions SET state='closed' WHERE id=?",[$sid]);$this->q('SELECT conversation.clear_memory(?,?,?)',[$a->tenant,$a->id,$sid]);$this->audit($sid,'close');},false);
 }
 public function delete(Actor $a,string $sid):bool{
  VC::id($sid);return $this->tx($a,function()use($a,$sid){return $this->q('SELECT conversation.purge_owned(?,?,?)',[$a->tenant,$a->id,$sid])->fetchColumn()===true;},false);
 }
 public function purge(Actor $a,int $limit):int{
  VC::n($limit,1,50);return $this->tx($a,fn()=>(int)$this->q('SELECT conversation.purge_expired(?,?)',[$a->tenant,$limit])->fetchColumn(),false,true);
 }
 private function context(string $sid,int $last):?array{
  $v=$this->q('SELECT payload FROM conversation.conversation_contexts WHERE session_id=? AND turn_seq=?',[$sid,$last])->fetchColumn();
  if($v!==false)return MemoryPolicy::decode($v);
  if(!$this->consented($sid))return null;
  $v=$this->q('SELECT payload FROM conversation.conversation_memory WHERE session_id=? AND expires_at>statement_timestamp()',[$sid])->fetchColumn();
  return $v===false?null:MemoryPolicy::decode($v);
 }
 public function admit(Actor $a,array $q,array $cl,array $slots):array{
  return $this->tx($a,function(int $rev)use($a,$q,$cl,$slots){
   $sid=$q['session'];$s=$this->current($a,$sid,$rev);$hash=PrivacyPolicy::semantic($q,$cl,$slots);
   $old=$this->q('SELECT session_id,semantic_sha256,intent,locale FROM conversation.conversation_turns WHERE id=?',[$q['id']])->fetch(PDO::FETCH_ASSOC);
   if($old){if($old['session_id']!==$sid||!hash_equals($old['semantic_sha256'],$hash))throw new Denied('conversation_replay_conflict');return ['replay'=>true,'intent'=>$old['intent'],'locale'=>$old['locale'],'revision'=>$rev];}
   if((int)$s['turn_seq']>=20||$q['seq']!==(int)$s['turn_seq']+1)throw new Denied('conversation_sequence');
   $d=DialoguePolicy::resolve($cl,$slots,$this->context($sid,(int)$s['turn_seq']));
   $this->q('INSERT INTO conversation.conversation_turns(id,session_id,seq,semantic_sha256,intent,locale) VALUES (?,?,?,?,?,?)',[$q['id'],$sid,$q['seq'],$hash,$d['intent'],$cl['locale']]);
   $this->q('UPDATE conversation.conversation_sessions SET turn_seq=?,last_at=statement_timestamp(),locale=? WHERE id=?',[$q['seq'],$cl['locale'],$sid]);$this->audit($sid,'admit');
   return ['replay'=>false,'intent'=>$d['intent'],'locale'=>$cl['locale'],'revision'=>$rev,'decision'=>$d];
  });
 }
 private function turn(Actor $a,string $sid,string $id,int $rev):array{
  $s=$this->current($a,$sid,$rev);$r=$this->q('SELECT * FROM conversation.conversation_turns WHERE id=? AND session_id=?',[$id,$sid])->fetch(PDO::FETCH_ASSOC);
  if(!$r)throw new Denied('conversation_not_found');
  if((int)$r['seq']!==(int)$s['turn_seq'])throw new Denied('conversation_superseded');return $r;
 }
 public function route(Actor $a,string $sid,string $id,string $module,string $event,?string $child=null):void{
  VC::one($module,['foundation','assistance','assistance_tick','knowledge','research','chemical','cleaning']);VC::one($event,['admitted','complete','pending','denied','unknown']);
  if($child!==null)VC::id($child);
  $this->tx($a,function(int $rev)use($a,$sid,$id,$module,$event,$child){
   $this->turn($a,$sid,$id,$rev);
   if($event==='admitted'){
    if($this->q('SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module=?',[$id,$module])->fetchColumn())throw new Denied('conversation_route_conflict');
    if($module==='assistance_tick'&&(!$this->q("SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module='assistance' AND event='pending'",[$id])->fetchColumn()))throw new Denied('conversation_assistance');
   }else{
    if(!$this->q("SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module=? AND event='admitted'",[$id,$module])->fetchColumn()||$this->q("SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module=? AND event<>'admitted'",[$id,$module])->fetchColumn())throw new Denied('conversation_route_conflict');
   }
   $this->q('INSERT INTO conversation.conversation_routes(turn_id,module,event,child_id) VALUES (?,?,?,?)',[$id,$module,$event,$child]);
  });
 }
 public function pending(Actor $a,string $sid,string $id):array{
  return $this->tx($a,function(int $rev)use($a,$sid,$id){
   $r=$this->turn($a,$sid,$id,$rev);
   if(!$this->q("SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module='assistance' AND event='pending'",[$id])->fetchColumn()||$this->q("SELECT 1 FROM conversation.conversation_routes WHERE turn_id=? AND module='assistance_tick'",[$id])->fetchColumn())throw new Denied('conversation_assistance');
   return $r+['revision'=>$rev];
  },true,true);
 }
 public function finish(Actor $a,string $sid,string $id,array $response,?array $context):void{
  $this->tx($a,function(int $rev)use($a,$sid,$id,$response,$context){
   $t=$this->turn($a,$sid,$id,$rev);
   $this->q('INSERT INTO conversation.conversation_responses(turn_id,code,status,locale) VALUES (?,?,?,?)',[$id,$response['code'],$response['status'],$response['locale']]);
   foreach($response['references'] as $i=>$r)$this->q('INSERT INTO conversation.conversation_evidence(turn_id,ordinal,document_id,version,chunk,source_id,sha256,excerpt_sha256,locale) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$i+1,$r['document_id'],$r['version'],$r['chunk'],$r['source_id'],$r['sha256'],$r['excerpt_sha256'],$r['locale']]);
   if($response['handoff']['recommended'])$this->q('INSERT INTO conversation.conversation_handoffs(turn_id,reason) VALUES (?,?)',[$id,$response['code']]);
   if($context!==null&&$response['status']==='fixture_response'){
    $context=MemoryPolicy::checked($context);$payload=VC::json($context);
    $this->q('INSERT INTO conversation.conversation_contexts(session_id,turn_seq,payload) VALUES (?,?,?)',[$sid,$t['seq'],$payload]);
    if($this->consented($sid))$this->q("INSERT INTO conversation.conversation_memory(session_id,payload,expires_at) SELECT id,?,hard_expires_at FROM conversation.conversation_sessions WHERE id=? ON CONFLICT(session_id) DO UPDATE SET payload=EXCLUDED.payload,expires_at=EXCLUDED.expires_at",[$payload,$sid]);
   }
   $this->audit($sid,'finish');
  });
 }
}
