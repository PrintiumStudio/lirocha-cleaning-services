<?php
declare(strict_types=1);
namespace Synmeron\Helena;
use PDO;
final class Ledger {
 public function __construct(private readonly PDO $db){}
 private function q(string $sql,array $args=[]):\PDOStatement{
  $q=$this->db->prepare($sql);$q->execute($args);return $q;
 }
 public function run(Actor $actor,array $r,Gateway $gateway):array{
  if($this->db->inTransaction())throw new Denied('storage_unavailable');
  try{
   $this->db->beginTransaction();
   $this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");
   // One per-tenant serialized admission; DB is already instance-bound.
   $this->q('SELECT pg_advisory_xact_lock(771201)');
   $s=$this->q('SELECT s.*,p.enabled AS profile_enabled,v.enabled AS provider_enabled FROM helena.helena_settings s JOIN helena.helena_profiles p ON p.id=s.profile_id JOIN helena.helena_providers v ON v.id=s.provider_id WHERE singleton')->fetch(PDO::FETCH_ASSOC);
   if(!$s||$s['profile_enabled']!==true||$s['provider_enabled']!==true)throw new Denied('configuration_invalid');
   $g=$this->q('SELECT 1 FROM helena.helena_permissions WHERE role=? AND intent=? AND allowed',[$actor->role,$r['intent']])->fetchColumn()!==false;
   Policy::check($actor,$r,$s,$g);
   if($this->q('SELECT 1 FROM helena.helena_requests WHERE id=?',[$r['request_id']])->fetchColumn()!==false)throw new Denied('duplicate_request');
   $n=(int)$this->q("SELECT count(*) FROM helena.helena_usage WHERE actor_id=? AND created_at>clock_timestamp()-interval '1 minute'",[$actor->id])->fetchColumn();
   $day=(int)$this->q("SELECT count(*) FROM helena.helena_usage WHERE created_at>clock_timestamp()-interval '24 hours'")->fetchColumn();
   if($n>=(int)$s['minute_limit']||$day>=(int)$s['day_limit'])throw new Denied('quota_exceeded');
   $bridge=$r['skill']===null?null:SkillBridge::describe($r['skill'],$actor);
   $answer=$gateway->answer($r);
   $this->q('INSERT INTO helena.helena_requests(id,actor_id,role,intent,locale,revision,code) VALUES (?,?,?,?,?,?,?)',[$r['request_id'],$actor->id,$actor->role,$r['intent'],$r['locale'],$r['policy_revision'],$answer['code']]);
   $this->q("INSERT INTO helena.helena_audit_events(request_id,event) VALUES (?,'fixture_completed')",[$r['request_id']]);
   $this->q("INSERT INTO helena.helena_evaluations(request_id,verdict) VALUES (?,'contract_valid')",[$r['request_id']]);
   $this->q('INSERT INTO helena.helena_usage(request_id,actor_id,units) VALUES (?,?,1)',[$r['request_id'],$actor->id]);
   $this->db->commit();
   return $answer+['bridge'=>$bridge,'request_id'=>$r['request_id']];
  }catch(\Throwable $e){
   if($this->db->inTransaction())$this->db->rollBack();
   if($e instanceof Denied)throw $e;
   throw new Denied('storage_unavailable');
  }
 }
}
