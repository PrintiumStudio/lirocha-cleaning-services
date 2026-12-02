<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/SmartAIPolicy.php';
require_once __DIR__.'/SmartAIRegistry.php';
require_once __DIR__.'/SmartAIIdentity.php';
require_once __DIR__.'/SmartAISources.php';
require_once __DIR__.'/SmartAIPlanner.php';
require_once __DIR__.'/SmartAILedger.php';
final class SmartAIIntelligence{
 const OWNER=['catalog','preview','prepare','review','run-get','run-list','policy-get','policy-event','feedback','dashboard'];
 const PORTAL=['catalog','preview'];
 private SmartAIIdentity $identity;private SmartAIRegistry $registry;private SmartAILedger $l;private SmartAISources $sources;private Auth $auth;
 function __construct(private PDO $p){$this->identity=new SmartAIIdentity($p);$this->registry=new SmartAIRegistry();$this->l=new SmartAILedger($p);$this->sources=new SmartAISources($p,$this->identity);$this->auth=new Auth($p);}
 private function enabled(int $o):array{$p=$this->l->policy($o);if(!$p['enabled']||$p['manifest_hash']!==$this->registry->manifest)throw new SmartAIFault(409);return $p;}
 private function tx(array $actor,string $t,callable $fn):mixed{return Database::transaction($this->p,function()use($actor,$t,$fn){$this->l->lock($actor['owner']);$this->identity->check($actor,$t);return $fn();});}
 private function audit(int $o,string $action,int $id):void{$this->auth->audit($o,'smart-ai-'.$action,'smart_ai',$id,'success');}
 private function preview(string $id,array $params,array $actor,string $t):array{
  $pol=$this->enabled($actor['owner']);$s=$this->sources->collect($id,$params,$actor,$t);$this->identity->check($actor,$t);if($this->enabled($actor['owner'])!==$pol)throw new SmartAIFault(409);
  $decision=SmartAIPlanner::decide($id,$s);$scope=in_array($id,SmartAIRegistry::SAVABLE,true)?(object)$params:null;$hash=AutomationPolicy::hash([$id,$pol['version'],$this->registry->manifest,$scope,$s['digest'],$decision]);
  return ['intent'=>$id,'policy_version'=>$pol['version'],'manifest_hash'=>$this->registry->manifest,'skills_manifest_hash'=>$this->registry->skillsHash,'sources'=>[$s],'recommendation'=>$decision,'evidence_hash'=>$hash,'as_of'=>gmdate('c'),'dry_run'=>true,'non_atomic_sources'=>true,'commercial_action_authorized'=>false];
 }
 private function prepare(array $a,array $actor,string $t):array{
  FinanceLedger::exact($a,['intent','params','policy_version','evidence_hash','request_key','confirmed']);SmartAIPolicy::confirmed($a);$id=$this->registry->intent($a['intent'],'owner');if(!in_array($id,SmartAIRegistry::SAVABLE,true))throw new SmartAIFault(400);
  $params=SmartAIPolicy::params($id,$a['params']);$o=$actor['owner'];$key=SmartAIPolicy::key('prepare',$a);$version=SmartAIPolicy::version($a['policy_version']);$hash=SmartAIPolicy::digest($a['evidence_hash']);
  $this->enabled($o);
  if($old=$this->l->replay('runs',$o,$key))return [200,$this->tx($actor,$t,fn()=>$this->l->view($o,(int)$old['id']))];
  $v=$this->preview($id,$params,$actor,$t);if($version!==$v['policy_version']||$hash!==$v['evidence_hash']||!$v['recommendation']['reviewable'])throw new SmartAIFault(409);
  return $this->tx($actor,$t,function()use($o,$id,$params,$key,$v,$version,$hash){
   if($this->enabled($o)['version']!==$version)throw new SmartAIFault(409);
   if($old=$this->l->replay('runs',$o,$key))return [200,$this->l->view($o,(int)$old['id'])];
   $count=(int)$this->l->q('SELECT count(*) FROM core.smart_ai_runs WHERE owner_id=?',[$o])->fetchColumn();$daily=(int)$this->l->q("SELECT count(*) FROM core.smart_ai_runs WHERE owner_id=? AND created_at>now()-interval '24 hours'",[$o])->fetchColumn();if($count>=500||$daily>=50)throw new SmartAIFault(503);
   $run=$this->l->insert('runs',['owner_id'=>$o,'intent'=>$id,'policy_version'=>$version,'manifest_hash'=>$this->registry->manifest,'params'=>AutomationPolicy::json((object)$params),'evidence_hash'=>$hash,'recommendation'=>$v['recommendation']['code'],'risk'=>$v['recommendation']['risk'],'source_count'=>count($v['sources'])]+$key);
   foreach($v['sources'] as $i=>$s)$this->l->insert('run_sources',['owner_id'=>$o,'run_id'=>$run,'ordinal'=>$i+1,'source'=>$s['source'],'source_version'=>$s['version'],'evidence'=>AutomationPolicy::json($s['evidence']),'evidence_hash'=>$s['digest'],'request_key'=>AutomationPolicy::childKey($key['request_key'],$i+1),'payload_hash'=>$s['digest']]);
   $this->audit($o,'prepare',$run);return [201,$this->l->view($o,$run)];
  });
 }
 private function refresh(array $row,array $actor,string $t):string{
  if(strtotime($row['expires_at'])<=time())return 'expired';
  $pol=$this->l->policy($actor['owner']);if(!$pol['enabled']||$pol['version']!==(int)$row['policy_version']||$pol['manifest_hash']!==trim($row['manifest_hash'])||$pol['manifest_hash']!==$this->registry->manifest)return 'stale';
  try{$a=SmartAIPolicy::params($row['intent'],json_decode($row['params'],false,16,JSON_THROW_ON_ERROR));$v=$this->preview($row['intent'],$a,$actor,$t);return $v['recommendation']['reviewable']&&$v['evidence_hash']===trim($row['evidence_hash'])?'current':'stale';}
  catch(SmartAIFault $e){if(in_array($e->status,[401,403],true))throw $e;return in_array($e->status,[404,409],true)?'stale':'unavailable';}
 }
 private function review(array $a,array $actor,string $t):array{
  FinanceLedger::exact($a,['run_id','decision','expected_review_id','evidence_hash','request_key','confirmed']);SmartAIPolicy::confirmed($a);$o=$actor['owner'];$id=SmartAIPolicy::id($a['run_id']);$d=$a['decision'];if(!in_array($d,['approved','rejected','cancelled'],true)||$a['expected_review_id']!==null)throw new InvalidArgumentException();
  $key=SmartAIPolicy::key('review',$a);$hash=SmartAIPolicy::digest($a['evidence_hash']);
  if($old=$this->l->replay('review_events',$o,$key))return [200,$this->tx($actor,$t,fn()=>$this->l->view($o,(int)$old['run_id']))];
  $row=$this->l->row($o,$id);if($hash!==trim($row['evidence_hash']))throw new SmartAIFault(409);$fresh=$d==='approved'?$this->refresh($row,$actor,$t):'not_required';
  return $this->tx($actor,$t,function()use($o,$id,$d,$key,$hash,$fresh){
   if($old=$this->l->replay('review_events',$o,$key))return [200,$this->l->view($o,(int)$old['run_id'])];
   $v=$this->l->view($o,$id);if($v['state']!=='prepared'||$hash!==$v['evidence_hash'])throw new SmartAIFault(409);
   if($d==='approved'){
    if($fresh==='unavailable')throw new SmartAIFault(503);
    $p=$this->l->policy($o);if($fresh!=='current'||!$p['enabled']||$p['version']!==$v['policy_version']||$p['manifest_hash']!==$this->registry->manifest||strtotime($v['expires_at'])<=time()){
     // Record terminal staleness using an independent event key so failed approval never replays as success.
     $this->l->insert('review_events',['owner_id'=>$o,'run_id'=>$id,'kind'=>'stale','request_key'=>AutomationPolicy::childKey($key['request_key'],1),'payload_hash'=>$key['payload_hash']]);$this->audit($o,'stale',$id);return FinanceLedger::fail(409);
    }
   }
   $this->l->insert('review_events',['owner_id'=>$o,'run_id'=>$id,'kind'=>$d]+$key);$this->audit($o,$d,$id);return [201,$this->l->view($o,$id)];
  });
 }
 private function dispatch(string $action,array $a,array $actor,string $t):array{
  $o=$actor['owner'];$role=$actor['role'];
  switch($action){
   case 'catalog':FinanceLedger::exact($a,[]);$p=$role==='owner'?$this->l->policy($o):$this->enabled($o);return [200,$this->registry->catalog($role)+['policy'=>$p]];
   case 'policy-get':FinanceLedger::exact($a,[]);return [200,$this->l->policy($o)];
   case 'policy-event':FinanceLedger::exact($a,['expected_version','enabled','confirmed','request_key']);SmartAIPolicy::confirmed($a);$v=SmartAIPolicy::version($a['expected_version']);if(!is_bool($a['enabled']))throw new InvalidArgumentException();$k=SmartAIPolicy::key($action,$a);
    return $this->tx($actor,$t,function()use($o,$v,$a,$k){if($old=$this->l->replay('policy_events',$o,$k))return [200,$this->l->policy($o)];$p=$this->l->policy($o);if($p['version']!==$v||$p['enabled']===$a['enabled'])throw new SmartAIFault(409);$id=$this->l->insert('policy_events',['owner_id'=>$o,'version'=>$v+1,'enabled'=>$a['enabled'],'manifest_hash'=>$this->registry->manifest]+$k);$this->audit($o,'policy',$id);return [201,$this->l->policy($o)];});
   case 'preview':FinanceLedger::exact($a,['intent','params']);$id=$this->registry->intent($a['intent'],$role);return [200,$this->preview($id,SmartAIPolicy::params($id,$a['params']),$actor,$t)];
   case 'prepare':return $this->prepare($a,$actor,$t);
   case 'review':return $this->review($a,$actor,$t);
   case 'run-get':FinanceLedger::exact($a,['run_id']);$id=SmartAIPolicy::id($a['run_id']);$v=$this->l->view($o,$id);$v['freshness']=$this->refresh($this->l->row($o,$id),$actor,$t);$this->identity->check($actor,$t);return [200,$v];
   case 'run-list':FinanceLedger::exact($a,['after_id','limit']);return [200,$this->l->page($o,SmartAIPolicy::num($a['after_id'],0,9007199254740991),SmartAIPolicy::num($a['limit'],1,50))];
   case 'feedback':FinanceLedger::exact($a,['run_id','useful','request_key','confirmed']);SmartAIPolicy::confirmed($a);if(!is_bool($a['useful']))throw new InvalidArgumentException();$id=SmartAIPolicy::id($a['run_id']);$k=SmartAIPolicy::key($action,$a);
    return $this->tx($actor,$t,function()use($o,$id,$a,$k){if($old=$this->l->replay('feedback',$o,$k))return [200,['id'=>(int)$old['id'],'learning_enabled'=>false]];$this->l->row($o,$id);$f=$this->l->insert('feedback',['owner_id'=>$o,'run_id'=>$id,'useful'=>$a['useful']]+$k);$this->audit($o,'feedback',$f);return [201,['id'=>$f,'learning_enabled'=>false]];});
   case 'dashboard':FinanceLedger::exact($a,['from','through']);[$from,$to]=SmartAIPolicy::period($a);$rows=$this->l->q("SELECT coalesce(e.kind,'prepared') AS state,count(*) AS n FROM core.smart_ai_runs r LEFT JOIN core.smart_ai_review_events e ON e.run_id=r.id AND e.owner_id=r.owner_id WHERE r.owner_id=? AND (r.created_at AT TIME ZONE 'America/New_York')::date BETWEEN ? AND ? GROUP BY 1",[$o,$from,$to])->fetchAll();$counts=[];foreach($rows as $r)$counts[$r['state']]=(int)$r['n'];return [200,['from'=>$from,'through'=>$to,'run_counts'=>$counts,'policy'=>$this->l->policy($o),'autonomous_execution'=>false,'learning_enabled'=>false]];
  }
  throw new SmartAIFault(404);
 }
 function handle(string $method,string $path,array $query,string $t,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin|customer-portal|professional-portal)/smart-ai/([a-z-]+)$~D',$path,$m))return FinanceLedger::fail(404);
  $role=match($m[1]){'admin'=>'owner','customer-portal'=>'customer','professional-portal'=>'professional'};$action=$m[2];if(!in_array($action,$role==='owner'?self::OWNER:self::PORTAL,true))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')return [415,['error'=>'JSON required']];if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  try{$actor=$this->identity->actor($role,$t);$a=SmartAIPolicy::object(json_decode($raw,false,16,JSON_THROW_ON_ERROR));$r=$this->dispatch($action,$a,$actor,$t);$this->identity->check($actor,$t);if(in_array($r[0],[200,201],true))$r[1]+=['synthetic'=>true,'commercial_action_authorized'=>false];if(strlen(AutomationPolicy::json($r[1]))>65536)throw new SmartAIFault(503);return $r;}
  catch(SmartAIFault $e){return FinanceLedger::fail($e->status);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return FinanceLedger::fail(409);throw $e;}
 }
}
