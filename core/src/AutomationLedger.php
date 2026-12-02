<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use RuntimeException;
final class AutomationConflict extends RuntimeException {}
final class AutomationLedger {
 public const TABLES=['rules','rule_versions','rule_events','runs','run_events','tasks'];
 private const COLUMNS=[
  'rules'=>['owner_id','name','request_key','payload_hash'],
  'rule_versions'=>['owner_id','rule_id','version','skill','metric','operator','threshold','params','manifest_hash','request_key','payload_hash'],
  'rule_events'=>['owner_id','rule_id','version_id','kind','request_key','payload_hash'],
  'runs'=>['owner_id','skill','skill_version','manifest_hash','rule_id','version_id','state_id','params_hash','snapshot','snapshot_hash','request_key','payload_hash'],
  'run_events'=>['owner_id','run_id','kind','request_key','payload_hash'],
  'tasks'=>['owner_id','run_id']
 ];
 public function __construct(private PDO $p){}
 public function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 public function lock():void{$this->q("SELECT pg_advisory_xact_lock(hashtextextended('automation-skills:v1',0))");}
 public function insert(string $table,array $a):int{
  FinanceLedger::exact($a,self::COLUMNS[$table]??throw new RuntimeException('Unknown table'));$columns=array_keys($a);$values=array_values($a);
  $s='INSERT INTO core.automation_'.$table.'('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).') RETURNING id';
  return (int)$this->q($s,$values)->fetchColumn();
 }
 public function row(string $table,int $owner,int $id):array{
  if(!in_array($table,self::TABLES,true))throw new RuntimeException('Unknown table');
  $r=$this->q("SELECT * FROM core.automation_$table WHERE owner_id=? AND id=?",[$owner,$id])->fetch();if(!$r)throw new AutomationSource(404);return $r;
 }
 public function replay(string $table,int $owner,array $key):?array{
  if(!in_array($table,['rules','rule_versions','rule_events','runs','run_events'],true))throw new RuntimeException('Unknown replay table');
  $old=$this->q("SELECT * FROM core.automation_$table WHERE owner_id=? AND request_key=?",[$owner,$key['request_key']])->fetch();
  if(!$old)return null;if(!hash_equals(trim($old['payload_hash']),$key['payload_hash']))throw new AutomationConflict();return $old;
 }
 public function rule(int $owner,int $id):array{
  $r=$this->row('rules',$owner,$id);$v=$this->q('SELECT * FROM core.automation_rule_versions WHERE rule_id=? AND owner_id=? ORDER BY version DESC LIMIT 1',[$id,$owner])->fetch();
  if(!$v)throw new RuntimeException('Rule missing version');$e=$this->q('SELECT id,kind FROM core.automation_rule_events WHERE rule_id=? AND owner_id=? ORDER BY id DESC LIMIT 1',[$id,$owner])->fetch();
  return ['id'=>(int)$r['id'],'name'=>$r['name'],'version_id'=>(int)$v['id'],'version'=>(int)$v['version'],'skill'=>$v['skill'],'metric'=>$v['metric'],'operator'=>$v['operator'],'threshold'=>(int)$v['threshold'],'params'=>json_decode($v['params'],false,8,JSON_THROW_ON_ERROR),'manifest_hash'=>trim($v['manifest_hash']),'state_id'=>$e?(int)$e['id']:null,'enabled'=>$e&&$e['kind']==='enabled'];
 }
 public function state(int $owner,int $id):string{$s=$this->q('SELECT kind FROM core.automation_run_events WHERE run_id=? AND owner_id=? ORDER BY id DESC LIMIT 1',[$id,$owner])->fetchColumn();return $s===false?'prepared':$s;}
 public function fresh(array $r,string $manifest):bool{
  if(!hash_equals(trim($r['manifest_hash']),$manifest))return false;
  return $this->q('SELECT core.automation_fresh(r) FROM core.automation_runs r WHERE id=? AND owner_id=?',[(int)$r['id'],(int)$r['owner_id']])->fetchColumn()===true;
 }
 public function view(int $owner,int $id,string $manifest,bool $events=false):array{
  $r=$this->row('runs',$owner,$id);$state=$this->state($owner,$id);$task=$this->q('SELECT id FROM core.automation_tasks WHERE run_id=? AND owner_id=?',[$id,$owner])->fetchColumn();
  $out=['id'=>$id,'skill'=>$r['skill'],'skill_version'=>$r['skill_version'],'manifest_hash'=>trim($r['manifest_hash']),'rule_id'=>$r['rule_id']===null?null:(int)$r['rule_id'],'version_id'=>$r['version_id']===null?null:(int)$r['version_id'],'snapshot'=>json_decode($r['snapshot'],true,16,JSON_THROW_ON_ERROR),'snapshot_hash'=>trim($r['snapshot_hash']),'state'=>$state,'fresh'=>$this->fresh($r,$manifest),'created_at'=>$r['created_at'],'expires_at'=>$r['expires_at'],'task_id'=>$task===false?null:(int)$task,'business_write_authorized'=>false];
  if($events)$out['events']=$this->q('SELECT id,kind,created_at FROM core.automation_run_events WHERE owner_id=? AND run_id=? ORDER BY id',[$owner,$id])->fetchAll();
  return $out;
 }
 public function page(string $table,int $owner,int $after,int $limit):array{
  if(!in_array($table,['rules','runs'],true))throw new RuntimeException('Unknown page');
  $rows=$this->q("SELECT id FROM core.automation_$table WHERE owner_id=? AND id>? ORDER BY id LIMIT ".($limit+1),[$owner,$after])->fetchAll(PDO::FETCH_COLUMN);$more=count($rows)>$limit;if($more)array_pop($rows);
  return ['ids'=>array_map('intval',$rows),'next_after_id'=>$more?(int)end($rows):null];
 }
}
