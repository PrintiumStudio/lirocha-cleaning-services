<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/SourceRegistry.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class ChemicalStore{
 public function __construct(private readonly PDO $db){CC::policy();SourceRegistry::references();}
 public function q(string $sql,array $args=[]):\PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
 public function tx(Actor $a,callable $fn,bool $owner=false,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('chemical_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771206)');CC::actor($this->db,$a,$owner,$active);$v=$fn();$this->db->commit();return $v;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('chemical_storage');}
 }
 public function audit(string $id,int $version,string $event,int $actor):void{$this->q('INSERT INTO chemical.chemical_audit(object_id,version,event,actor_id) VALUES (?,?,?,?) ON CONFLICT(object_id,version,event) DO NOTHING',[$id,$version,$event,$actor]);}
 public function latest(string $id):int{return (int)$this->q('SELECT COALESCE(max(version),0) FROM chemical.chemical_versions WHERE product_id=?',[$id])->fetchColumn();}
 public function snapshot(string $id,int $version):array{
  $r=$this->q('SELECT v.*,p.synthetic FROM chemical.chemical_versions v JOIN chemical.chemical_products p ON p.id=v.product_id WHERE product_id=? AND version=?',[$id,$version])->fetch(PDO::FETCH_ASSOC);
  if(!$r||$r['synthetic']!==true)throw new Denied('chemical_not_found');
  $data=['kind'=>$r['kind'],'formulation'=>$r['formulation'],'ph'=>json_decode($r['ph'],true,8,JSON_THROW_ON_ERROR)];
  foreach(['sds','labels','surfaces','hazards','evidence'] as $table){
   $row=$this->q("SELECT payload,sha256 FROM chemical.chemical_$table WHERE product_id=? AND version=?",[$id,$version])->fetch(PDO::FETCH_ASSOC);
   if(!$row)throw new Denied('chemical_integrity');
   $v=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
   if(!hash_equals($row['sha256'],CC::digest($v)))throw new Denied('chemical_integrity');$data[$table]=$v;
  }
  if(!hash_equals($r['sha256'],CC::digest($data)))throw new Denied('chemical_integrity');
  $data['author_id']=(int)$r['author_id'];$data['expires_at']=$r['expires_at'];$data['digest']=$r['sha256'];
  return $data;
 }
 public function lastReview(string $id,int $v):string|false{return $this->q('SELECT decision FROM chemical.chemical_reviews WHERE product_id=? AND version=? ORDER BY seq DESC LIMIT 1',[$id,$v])->fetchColumn();}
}
