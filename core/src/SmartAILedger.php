<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
final class SmartAILedger{
 const TABLES=['policy_events','runs','run_sources','review_events','feedback'];
 private const COLUMNS=[
 'policy_events'=>['version','enabled','manifest_hash'],
 'runs'=>['intent','policy_version','manifest_hash','params','evidence_hash','recommendation','risk','source_count'],
 'run_sources'=>['run_id','ordinal','source','source_version','evidence','evidence_hash'],
 'review_events'=>['run_id','kind'],'feedback'=>['run_id','useful']];
 function __construct(private PDO $p){}
 function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 function lock(int $o):void{$this->q("SELECT pg_advisory_xact_lock(hashtextextended('smart-ai:v1:'||CAST(? AS text),0))",[$o]);}
 function insert(string $table,array $a):int{
  FinanceLedger::exact($a,['owner_id','request_key','payload_hash',...(self::COLUMNS[$table]??throw new \LogicException())]);
  $q=$this->p->prepare("INSERT INTO core.smart_ai_$table(".implode(',',array_keys($a)).') VALUES ('.implode(',',array_fill(0,count($a),'?')).') RETURNING id');
  foreach(array_values($a) as $i=>$v)$q->bindValue($i+1,$v,is_bool($v)?PDO::PARAM_BOOL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR));$q->execute();return (int)$q->fetchColumn();
 }
 function replay(string $table,int $o,array $key):?array{if(!in_array($table,self::TABLES,true))throw new \LogicException();$r=$this->q("SELECT * FROM core.smart_ai_$table WHERE owner_id=? AND request_key=?",[$o,$key['request_key']])->fetch();if(!$r)return null;if(!hash_equals(trim($r['payload_hash']),$key['payload_hash']))throw new SmartAIFault(409);return $r;}
 function policy(int $o):array{$v=$this->q('SELECT version,enabled,manifest_hash FROM core.smart_ai_policy_events WHERE owner_id=? ORDER BY version DESC LIMIT 1',[$o])->fetch();return $v?['version'=>(int)$v['version'],'enabled'=>$v['enabled']===true,'manifest_hash'=>trim($v['manifest_hash'])]:['version'=>0,'enabled'=>false,'manifest_hash'=>null];}
 function row(int $o,int $id):array{$v=$this->q('SELECT * FROM core.smart_ai_runs WHERE owner_id=? AND id=?',[$o,$id])->fetch();if(!$v)throw new SmartAIFault(404);return $v;}
 function view(int $o,int $id):array{
  $r=$this->row($o,$id);$event=$this->q('SELECT id,kind FROM core.smart_ai_review_events WHERE owner_id=? AND run_id=?',[$o,$id])->fetch();
  $sources=$this->q('SELECT source,source_version,evidence,evidence_hash FROM core.smart_ai_run_sources WHERE owner_id=? AND run_id=? ORDER BY ordinal',[$o,$id])->fetchAll();$out=[];foreach($sources as $s)$out[]=['source'=>$s['source'],'version'=>(int)$s['source_version'],'evidence'=>json_decode($s['evidence'],true,16,JSON_THROW_ON_ERROR),'digest'=>trim($s['evidence_hash'])];
  $f=$this->q('SELECT useful FROM core.smart_ai_feedback WHERE owner_id=? AND run_id=?',[$o,$id])->fetch();
  return ['id'=>$id,'intent'=>$r['intent'],'state'=>$event?$event['kind']:'prepared','review_id'=>$event?(int)$event['id']:null,'policy_version'=>(int)$r['policy_version'],'manifest_hash'=>trim($r['manifest_hash']),'evidence_hash'=>trim($r['evidence_hash']),'sources'=>$out,'recommendation'=>['code'=>$r['recommendation'],'risk'=>$r['risk'],'action_authorized'=>false,'human_review_required'=>true],'created_at'=>$r['created_at'],'expires_at'=>$r['expires_at'],'feedback'=>$f===false?null:($f['useful']===true),'freshness'=>'not_rechecked','commercial_action_authorized'=>false];
 }
 function page(int $o,int $after,int $limit):array{$ids=$this->q('SELECT id FROM core.smart_ai_runs WHERE owner_id=? AND id>? ORDER BY id LIMIT '.($limit+1),[$o,$after])->fetchAll(PDO::FETCH_COLUMN);$more=count($ids)>$limit;if($more)array_pop($ids);$items=[];foreach($ids as $id){$v=$this->view($o,(int)$id);unset($v['sources']);$items[]=$v;}return ['items'=>$items,'next_after_id'=>$more?(int)end($ids):null];}
}
