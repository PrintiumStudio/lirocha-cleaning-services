<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
final class PlatformLedger{
 function __construct(private PDO $p){}
 function q(string $sql,array $a=[]):\PDOStatement{return PlatformDatabase::q($this->p,$sql,$a);}
 function lock():void{$this->q('SELECT pg_advisory_xact_lock(781219)');}
 function row(string $sql,array $args):array{$v=$this->q($sql,$args)->fetch();if(!$v)throw new PlatformFault(404);return $v;}
 function context(string $id):array{$v=$this->q('SELECT platform.context_for(CAST(? AS uuid))',[$id])->fetchColumn();if(!$v)throw new PlatformFault(404);return PlatformPolicy::context(json_decode($v,true,16,JSON_THROW_ON_ERROR));}
 function organization(string $id):array{return $this->row('SELECT * FROM platform.organizations WHERE id=?',[$id]);}
 function license(string $id):array{return $this->row('SELECT l.*,e.state,e.version FROM platform.licenses l JOIN LATERAL (SELECT state,version FROM platform.license_events WHERE license_id=l.id ORDER BY version DESC LIMIT 1)e ON true WHERE l.id=?',[$id]);}
 function planVersion(int $id):array{$v=$this->row('SELECT * FROM platform.plan_versions WHERE id=?',[$id]);$v['modules']=$this->q('SELECT module FROM platform.plan_modules WHERE version_id=? ORDER BY module',[$id])->fetchAll(PDO::FETCH_COLUMN);return $v;}
 function plans():array{$out=[];foreach($this->q('SELECT id,name FROM platform.plans ORDER BY id LIMIT 100')->fetchAll() as $p){$p['versions']=$this->q('SELECT id,version,seats,price_cents FROM platform.plan_versions WHERE plan_id=? ORDER BY version DESC LIMIT 50',[$p['id']])->fetchAll();$out[]=$p;}return $out;}
 function write(array $actor,string $action,array $a,callable $fn):array{
  PlatformPolicy::confirmed($a);if($actor['role']!=='admin')throw new PlatformFault(403);$key=$a['request_key'];$h=PlatformPolicy::hash([$action,$a]);
  return PlatformDatabase::tx($this->p,function()use($actor,$action,$key,$h,$fn){
   $this->lock();$current=$this->q('SELECT u.id FROM platform.platform_users u JOIN platform.platform_sessions s ON s.user_id=u.id WHERE u.id=? AND u.role=\'admin\' AND u.active AND s.id=? AND s.expires_at>now() AND s.revoked_at IS NULL',[$actor['id'],$actor['session_id']])->fetchColumn();if(!$current)throw new PlatformFault(401);
   $old=$this->q('SELECT actor_id,payload_hash,result FROM platform.platform_audit_events WHERE request_key=?',[$key])->fetch();if($old){if((int)$old['actor_id']!==$actor['id']||!hash_equals(trim($old['payload_hash']),$h))throw new PlatformFault(409);return [200,json_decode($old['result'],true,16,JSON_THROW_ON_ERROR)];}
   $v=$fn();$entity=(string)($v['organization_id']??$v['plan_id']??$v['license_id']??$v['id']??'platform');$this->q('INSERT INTO platform.platform_audit_events(actor_id,action,entity,request_key,payload_hash,result) VALUES (?,?,?,?,?,CAST(? AS jsonb))',[$actor['id'],$action,$entity,$key,$h,json_encode($v,JSON_THROW_ON_ERROR)]);return [201,$v];
  });
 }
 function addVersion(string $plan,int $expected,int $seats,?int $price,array $mods):array{
  $this->row('SELECT id FROM platform.plans WHERE id=?',[$plan]);$last=(int)$this->q('SELECT coalesce(max(version),0) FROM platform.plan_versions WHERE plan_id=?',[$plan])->fetchColumn();if($last!==$expected||$last>=50)throw new PlatformFault(409);
  $id=(int)$this->q('INSERT INTO platform.plan_versions(plan_id,version,seats,price_cents,module_count) VALUES (?,?,?,?,?) RETURNING id',[$plan,$expected+1,$seats,$price,count($mods)])->fetchColumn();
  foreach($mods as $m)$this->q('INSERT INTO platform.plan_modules(version_id,module) VALUES (?,?)',[$id,$m]);return $this->planVersion($id);
 }
}
