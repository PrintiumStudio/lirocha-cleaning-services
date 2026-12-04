<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/SopPolicy.php';
require_once __DIR__.'/EquipmentPolicy.php';
require_once __DIR__.'/EvidenceBridge.php';
require_once __DIR__.'/SourceRegistry.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class SkillStore{
 public function __construct(private readonly PDO $db,private readonly EvidenceBridge $bridge){SkillRegistry::all();SourceRegistry::load();}
 public function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
 public function tx(Actor $a,callable $fn,bool $owner=false,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('cleaning_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771207)');SC::actor($this->db,$a,$owner,$active);$v=$fn();$this->db->commit();return $v;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('cleaning_storage');}
 }
 public function audit(string $object,string $event,int $actor):void{$this->q('INSERT INTO cleaning.cleaning_audit(object_key,event,actor_id) VALUES (?,?,?) ON CONFLICT(object_key,event) DO NOTHING',[$object,$event,$actor]);}
 public function latest(string $id):int{return (int)$this->q('SELECT COALESCE(max(version),0) FROM cleaning.cleaning_versions WHERE skill_id=?',[$id])->fetchColumn();}
 public function last(string $id,int $v):string|false{return $this->q('SELECT decision FROM cleaning.cleaning_reviews WHERE skill_id=? AND version=? ORDER BY seq DESC LIMIT 1',[$id,$v])->fetchColumn();}
 public function add(Actor $a,string $id,int $expected,array $evidence):int{
  SC::one($id,SC::SKILLS);SC::n($expected,0,9999);
  return $this->tx($a,function()use($a,$id,$expected,$evidence){
   if($this->latest($id)!==$expected)throw new Denied('version_conflict');$this->bridge->verify($a,$evidence);
   $m=MethodCatalog::fixture($id);SopPolicy::validate($m['steps']);$v=$expected+1;
   $e=['reference'=>$evidence,'local_sop_sha256'=>SC::digest($m),'source_kind'=>'original_synthetic_sop','rights'=>'fixture_permission'];
   if($expected===0)$this->q('INSERT INTO cleaning.cleaning_skills(id,title) VALUES (?,?)',[$id,$m['skill']['title']]);
   $this->q("INSERT INTO cleaning.cleaning_versions(skill_id,version,author_id,sha256,expires_at) VALUES (?,?,?,?,statement_timestamp()+interval '1 hour')",[$id,$v,$a->id,SC::digest(['method'=>$m,'evidence'=>$e])]);
   foreach($m['steps'] as $i=>$s)$this->q('INSERT INTO cleaning.cleaning_steps(skill_id,version,ordinal,payload,sha256) VALUES (?,?,?,?,?)',[$id,$v,$i+1,SC::json($s),SC::digest($s)]);
   foreach(['equipment'=>$m['equipment'],'evidence'=>$e] as $t=>$payload)$this->q("INSERT INTO cleaning.cleaning_$t(skill_id,version,payload,sha256) VALUES (?,?,?,?)",[$id,$v,SC::json($payload),SC::digest($payload)]);
   $this->audit($id.':'.$v,'candidate',$a->id);return $v;
  },true);
 }
 private static function payload(array $r):array{$v=json_decode($r['payload'],true,16,JSON_THROW_ON_ERROR);if(!is_array($v)||!hash_equals($r['sha256'],SC::digest($v)))throw new Denied('sop_integrity');return $v;}
 public function snapshot(string $id,int $v):array{
  $r=$this->q('SELECT v.*,s.title FROM cleaning.cleaning_versions v JOIN cleaning.cleaning_skills s ON s.id=v.skill_id WHERE skill_id=? AND version=?',[$id,$v])->fetch(PDO::FETCH_ASSOC);if(!$r)throw new Denied('sop_missing');
  $m=MethodCatalog::fixture($id);if($r['title']!==$m['skill']['title'])throw new Denied('sop_integrity');
  $steps=[];foreach($this->q('SELECT ordinal,payload,sha256 FROM cleaning.cleaning_steps WHERE skill_id=? AND version=? ORDER BY ordinal',[$id,$v])->fetchAll(PDO::FETCH_ASSOC) as $i=>$row){if((int)$row['ordinal']!==$i+1)throw new Denied('sop_integrity');$steps[]=self::payload($row);}
  $x=[];foreach(['equipment','evidence'] as $t){$row=$this->q("SELECT payload,sha256 FROM cleaning.cleaning_$t WHERE skill_id=? AND version=?",[$id,$v])->fetch(PDO::FETCH_ASSOC);if(!$row)throw new Denied('sop_integrity');$x[$t]=self::payload($row);}
  if($steps!==$m['steps']||$x['equipment']!==$m['equipment'])throw new Denied('sop_integrity');
  SopPolicy::validate($steps);$e=$x['evidence'];if(($e['local_sop_sha256']??null)!==SC::digest($m)||($e['source_kind']??null)!=='original_synthetic_sop'||($e['rights']??null)!=='fixture_permission'||!hash_equals($r['sha256'],SC::digest(['method'=>$m,'evidence'=>$e])))throw new Denied('sop_integrity');
  return ['method'=>$m,'evidence'=>$e,'author_id'=>(int)$r['author_id'],'expiry'=>$r['expires_at'],'sha256'=>$r['sha256']];
 }
 public function current(Actor $a,string $id,int $v,bool $approved=true):array{
  if($this->latest($id)!==$v||($approved&&$this->last($id,$v)!=='approve'))throw new Denied('sop_unapproved');
  $r=$this->snapshot($id,$v);if(strtotime($r['expiry'])<=time())throw new Denied('sop_expired');
  $this->bridge->verify($a,$r['evidence']['reference']);return $r;
 }
}
