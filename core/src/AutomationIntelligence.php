<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/SkillRegistry.php';
require_once __DIR__.'/AutomationPolicy.php';
require_once __DIR__.'/SkillHandlers.php';
require_once __DIR__.'/AutomationLedger.php';
final class AutomationIntelligence {
 private Auth $auth;private AutomationLedger $l;private SkillRegistry $registry;private SkillHandlers $handlers;
 public function __construct(private PDO $p){$this->auth=new Auth($p);$this->l=new AutomationLedger($p);$this->registry=new SkillRegistry();$this->handlers=new SkillHandlers($p);}
 private function owner(string $authorization):int{
  $a=$this->auth->actor($authorization);if(!$a)throw new AutomationSource(401);$id=(int)$a['id'];
  if($a['role']!=='owner'||(int)$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()!==$id)throw new AutomationSource(403);
  return $id;
 }
 private function tx(string $authorization,int $owner,callable $fn):mixed{
  return Database::transaction($this->p,function()use($authorization,$owner,$fn){$this->l->lock();if($this->owner($authorization)!==$owner)throw new AutomationSource(403);return $fn();});
 }
 private function key(string $action,array $a):array{return ['request_key'=>FinanceLedger::key($a['request_key']??null),'payload_hash'=>AutomationPolicy::hash([$action,(object)$a])];}
 private function audit(int $owner,string $action,int $id):void{$this->auth->audit($owner,$action,'automation',$id,'success');}
 private function ruleConfig(mixed $v):array{return AutomationPolicy::config(AutomationPolicy::object($v),$this->registry);}
 private function addVersion(int $owner,int $rule,int $version,array $config,array $key):int{
  $config['params']=AutomationPolicy::json($config['params']);
  return $this->l->insert('rule_versions',['owner_id'=>$owner,'rule_id'=>$rule,'version'=>$version,'manifest_hash'=>$this->registry->hash]+$config+$key);
 }
 private function ruleWrite(string $action,array $a,int $owner,string $t):array{
  $key=$this->key($action,$a);AutomationPolicy::confirm($a);
  if($action==='rule-create'){
   FinanceLedger::exact($a,['request_key','name','config','confirmed']);$name=AutomationPolicy::name($a['name']);$config=$this->ruleConfig($a['config']);
   return $this->tx($t,$owner,function()use($owner,$key,$name,$config){
    if($old=$this->l->replay('rules',$owner,$key))return [200,['id'=>(int)$old['id']]];
    if((int)$this->l->q('SELECT count(*) FROM core.automation_rules WHERE owner_id=?',[$owner])->fetchColumn()>=50)throw new AutomationSource(503);
    $id=$this->l->insert('rules',['owner_id'=>$owner,'name'=>$name]+$key);$this->addVersion($owner,$id,1,$config,$key);$this->audit($owner,'rule-create',$id);
    return [201,['id'=>$id]];
   });
  }
  if($action==='rule-version'){
   FinanceLedger::exact($a,['request_key','rule_id','expected_version','config','confirmed']);$id=FinanceLedger::id($a['rule_id']);$version=InventoryLedger::number($a['expected_version'],1,999);$config=$this->ruleConfig($a['config']);
   return $this->tx($t,$owner,function()use($owner,$key,$id,$version,$config){
    if($old=$this->l->replay('rule_versions',$owner,$key))return [200,['id'=>(int)$old['rule_id'],'version_id'=>(int)$old['id']]];
    $r=$this->l->rule($owner,$id);if($r['version']!==$version)throw new AutomationConflict();
    $v=$this->addVersion($owner,$id,$version+1,$config,$key);$this->audit($owner,'rule-version',$id);return [201,['id'=>$id,'version_id'=>$v]];
   });
  }
  FinanceLedger::exact($a,['request_key','rule_id','expected_version','expected_state_id','enabled','confirmed']);$id=FinanceLedger::id($a['rule_id']);$v=InventoryLedger::number($a['expected_version'],1,1000);$state=$a['expected_state_id']===null?null:FinanceLedger::id($a['expected_state_id']);if(!is_bool($a['enabled']))throw new InvalidArgumentException();$enable=$a['enabled'];
  return $this->tx($t,$owner,function()use($owner,$key,$id,$v,$state,$enable){
   if($old=$this->l->replay('rule_events',$owner,$key))return [200,['id'=>(int)$old['rule_id'],'state_id'=>(int)$old['id']]];
   $r=$this->l->rule($owner,$id);if($r['version']!==$v||$r['state_id']!==$state||$r['enabled']===$enable||($enable&&!hash_equals($r['manifest_hash'],$this->registry->hash)))throw new AutomationConflict();
   $e=$this->l->insert('rule_events',['owner_id'=>$owner,'rule_id'=>$id,'version_id'=>$r['version_id'],'kind'=>$enable?'enabled':'disabled']+$key);$this->audit($owner,'rule-state',$id);
   return [201,['id'=>$id,'state_id'=>$e]];
  });
 }
 private function source(string $skill,mixed $params,string $t):array{
  $this->registry->business($skill);$p=AutomationPolicy::object($params);return $this->handlers->run($skill,$p,$t);
 }
 private function store(int $owner,string $skill,mixed $params,array $summary,array $key,?array $rule):int{
  if($summary['partial']!==false)throw new AutomationConflict();
  $s=$this->registry->business($skill);$id=$this->l->insert('runs',['owner_id'=>$owner,'skill'=>$skill,'skill_version'=>$s['version'],'manifest_hash'=>$this->registry->hash,'rule_id'=>$rule['id']??null,'version_id'=>$rule['version_id']??null,'state_id'=>$rule['state_id']??null,'params_hash'=>AutomationPolicy::hash($params),'snapshot'=>AutomationPolicy::json($summary),'snapshot_hash'=>AutomationPolicy::hash($summary)]+$key);
  $this->audit($owner,'prepare',$id);return $id;
 }
 private function prepare(array $a,int $owner,string $t):array{
  FinanceLedger::exact($a,['request_key','skill','params']);$key=$this->key('prepare',$a);$skill=$this->registry->business($a['skill'])['id'];AutomationPolicy::object($a['params']);
  $old=$this->tx($t,$owner,fn()=>$this->l->replay('runs',$owner,$key));
  if($old)return [200,$this->l->view($owner,(int)$old['id'],$this->registry->hash)];
  $summary=$this->source($skill,$a['params'],$t);
  return $this->tx($t,$owner,function()use($a,$owner,$skill,$summary,$key){
   if($old=$this->l->replay('runs',$owner,$key))return [200,$this->l->view($owner,(int)$old['id'],$this->registry->hash)];
   $id=$this->store($owner,$skill,$a['params'],$summary,$key,null);return [201,$this->l->view($owner,$id,$this->registry->hash)];
  });
 }
 private function evaluate(array $a,int $owner,string $t):array{
  FinanceLedger::exact($a,['request_key','rule_ids']);$parent=FinanceLedger::key($a['request_key']);$ids=$a['rule_ids'];
  if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>5)throw new InvalidArgumentException();
  foreach($ids as $id)FinanceLedger::id($id);if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException();
  // Resolve all IDs first; do not partially evaluate an invalid or cross-owner batch.
  $this->tx($t,$owner,function()use($owner,$ids){foreach($ids as $id)$this->l->row('rules',$owner,$id);});
  $out=[];$start=hrtime(true);
  foreach($ids as $id){
   if(hrtime(true)-$start>10000000000){$out[]=['rule_id'=>$id,'status'=>'deferred_budget'];continue;}
   $key=['request_key'=>AutomationPolicy::childKey($parent,$id),'payload_hash'=>AutomationPolicy::hash(['evaluate',$parent,$id])];
   try{
    [$old,$rule]=$this->tx($t,$owner,fn()=>[$this->l->replay('runs',$owner,$key),$this->l->rule($owner,$id)]);
    if($old){$out[]=['rule_id'=>$id,'status'=>'replayed','run_id'=>(int)$old['id']];continue;}
    if(!$rule['enabled']||!hash_equals($rule['manifest_hash'],$this->registry->hash)){$out[]=['rule_id'=>$id,'status'=>'inactive'];continue;}
    $summary=$this->source($rule['skill'],$rule['params'],$t);$match=AutomationPolicy::matches($rule,$summary);
    $result=$this->tx($t,$owner,function()use($owner,$id,$key,$rule,$summary,$match){
     if($old=$this->l->replay('runs',$owner,$key))return ['rule_id'=>$id,'status'=>'replayed','run_id'=>(int)$old['id']];
     $current=$this->l->rule($owner,$id);if($current['version_id']!==$rule['version_id']||$current['state_id']!==$rule['state_id']||!$current['enabled'])throw new AutomationConflict();
     if($match!==true)return ['rule_id'=>$id,'status'=>$match===null?'unavailable':'not_matched'];
     $run=$this->store($owner,$rule['skill'],$rule['params'],$summary,$key,$rule);return ['rule_id'=>$id,'status'=>'prepared','run_id'=>$run];
    });$out[]=$result;
   }catch(AutomationConflict){$out[]=['rule_id'=>$id,'status'=>'conflict'];}
   catch(AutomationSource $e){if(in_array($e->status,[401,403],true))throw $e;$out[]=['rule_id'=>$id,'status'=>'unavailable'];}
  }
  return [200,['items'=>$out,'partial'=>count(array_filter($out,fn($v)=>in_array($v['status'],['deferred_budget','unavailable','conflict'],true)))>0]];
 }
 private function event(int $owner,int $id,string $kind,array $key):int{
  $e=$this->l->insert('run_events',['owner_id'=>$owner,'run_id'=>$id,'kind'=>$kind]+$key);$this->audit($owner,$kind,$id);return $e;
 }
 private function replayEvent(int $owner,array $key):?array{
  if(!$old=$this->l->replay('run_events',$owner,$key))return null;
  return $old['kind']==='stale'?[409,['error'=>'Review current evidence again']]:[200,$this->l->view($owner,(int)$old['run_id'],$this->registry->hash,true)];
 }
 private function stale(int $owner,int $id,array $key):array{$this->event($owner,$id,'stale',$key);return [409,['error'=>'Review current evidence again']];}
 private function transition(string $action,array $a,int $owner,string $t):array{
  $fields=['request_key','run_id','snapshot_hash','confirmed'];if($action==='execute')$fields[]='params';FinanceLedger::exact($a,$fields);AutomationPolicy::confirm($a);
  $key=$this->key($action,$a);$id=FinanceLedger::id($a['run_id']);$digest=AutomationPolicy::digest($a['snapshot_hash']);
  $read=$this->tx($t,$owner,function()use($owner,$id,$key,$action,$digest,$a){
   if($replay=$this->replayEvent($owner,$key))return ['response'=>$replay];
   $r=$this->l->row('runs',$owner,$id);$state=$this->l->state($owner,$id);if(!hash_equals(trim($r['snapshot_hash']),$digest))throw new AutomationConflict();
   if($action==='approve'){
    if($state!=='prepared')throw new AutomationConflict();
    if(!$this->l->fresh($r,$this->registry->hash))return ['response'=>$this->stale($owner,$id,$key)];
    $this->event($owner,$id,'approved',$key);return ['response'=>[201,$this->l->view($owner,$id,$this->registry->hash,true)]];
   }
   if($action==='cancel'||$action==='resolve'){
    if($action==='cancel'?!in_array($state,['prepared','approved'],true):$state!=='executed')throw new AutomationConflict();
    $this->event($owner,$id,$action==='cancel'?'cancelled':'resolved',$key);
    return ['response'=>[201,$this->l->view($owner,$id,$this->registry->hash,true)]];
   }
   if($state!=='approved')throw new AutomationConflict();
   if(!$this->l->fresh($r,$this->registry->hash))return ['response'=>$this->stale($owner,$id,$key)];
   if($r['rule_id']!==null){
    if($a['params']!==null)throw new InvalidArgumentException();$rule=$this->l->rule($owner,(int)$r['rule_id']);$params=$rule['params'];
   }else{$params=$a['params'];AutomationPolicy::object($params);}
   if(!hash_equals(trim($r['params_hash']),AutomationPolicy::hash($params)))throw new AutomationConflict();
   return ['run'=>$r,'params'=>$params];
  });
  if(isset($read['response']))return $read['response'];
  $summary=null;
  try{$summary=$this->source($read['run']['skill'],$read['params'],$t);}catch(AutomationSource $e){if(!in_array($e->status,[404,409],true))throw $e;}
  return $this->tx($t,$owner,function()use($owner,$id,$key,$digest,$summary){
   if($replay=$this->replayEvent($owner,$key))return $replay;
   $r=$this->l->row('runs',$owner,$id);if($this->l->state($owner,$id)!=='approved'||!hash_equals(trim($r['snapshot_hash']),$digest))throw new AutomationConflict();
   if(!$this->l->fresh($r,$this->registry->hash)||$summary===null||$summary['partial']!==false||!hash_equals($digest,AutomationPolicy::hash($summary)))return $this->stale($owner,$id,$key);
   $this->l->insert('tasks',['owner_id'=>$owner,'run_id'=>$id]);$this->event($owner,$id,'executed',$key);
   return [201,$this->l->view($owner,$id,$this->registry->hash,true)];
  });
 }
 private function read(string $action,array $a,int $owner,string $t):array{
  if($action==='catalog'){FinanceLedger::exact($a,[]);return [200,['skills'=>$this->registry->catalog(),'manifest_hash'=>$this->registry->hash,'rule_metrics'=>AutomationPolicy::METRICS,'scheduler_enabled'=>false,'worktrunk'=>['version'=>'0.83.0','pilot_run'=>46821405160,'quality_gate_run'=>46821405164,'runtime_integration'=>false]]];}
  if($action==='preview'){FinanceLedger::exact($a,['skill','params']);$s=$this->registry->business($a['skill']);$out=$this->source($s['id'],$a['params'],$t);$this->owner($t);return [200,['skill'=>$s['id'],'summary'=>$out,'snapshot_hash'=>AutomationPolicy::hash($out),'dry_run'=>true]];}
  return $this->tx($t,$owner,function()use($action,$a,$owner){
   if($action==='run-get'){FinanceLedger::exact($a,['run_id']);return [200,$this->l->view($owner,FinanceLedger::id($a['run_id']),$this->registry->hash,true)];}
   FinanceLedger::exact($a,['after_id','limit']);$after=InventoryLedger::number($a['after_id'],0,9007199254740991);$limit=InventoryLedger::number($a['limit'],1,50);$table=$action==='rule-list'?'rules':'runs';$p=$this->l->page($table,$owner,$after,$limit);
   $items=array_map(fn($id)=>$table==='rules'?$this->l->rule($owner,$id):$this->l->view($owner,$id,$this->registry->hash),$p['ids']);
   return [200,['items'=>$items,'next_after_id'=>$p['next_after_id']]];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/admin/automation/(catalog|rule-create|rule-version|rule-state|rule-list|preview|prepare|evaluate|approve|execute|cancel|resolve|run-get|run-list)$~D',$path,$m))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')return [415,['error'=>'JSON required']];if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  try{
   $owner=$this->owner($authorization);$a=AutomationPolicy::object(json_decode($raw,false,16,JSON_THROW_ON_ERROR));$action=$m[1];
   $r=match($action){'rule-create','rule-version','rule-state'=>$this->ruleWrite($action,$a,$owner,$authorization),'prepare'=>$this->prepare($a,$owner,$authorization),'evaluate'=>$this->evaluate($a,$owner,$authorization),'approve','execute','cancel','resolve'=>$this->transition($action,$a,$owner,$authorization),default=>$this->read($action,$a,$owner,$authorization)};
   if(in_array($r[0],[200,201],true))$r[1]+=['synthetic'=>true,'internal_only'=>true,'business_write_authorized'=>false];return $r;
  }catch(AutomationConflict){return FinanceLedger::fail(409);}catch(AutomationSource $e){return FinanceLedger::fail($e->status);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return FinanceLedger::fail(409);throw $e;}
 }
}
