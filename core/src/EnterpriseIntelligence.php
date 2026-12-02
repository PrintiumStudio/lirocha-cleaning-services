<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/EnterprisePolicy.php';
require_once __DIR__.'/EnterpriseLedger.php';
require_once __DIR__.'/EnterpriseSLA.php';
require_once __DIR__.'/EnterpriseReporting.php';
final class EnterpriseIntelligence {
 const ADMIN=['account-create','account-list','site-create','site-revise','site-list','site-get','contract-create','contract-revise','contract-list','contract-get','access-event','access-list','service-link','ticket-create','ticket-event','ticket-list','ticket-get','dashboard','statement-preview','statement-issue','statement-list','statement-get','statement-export'];
 const PRO=['site-list','site-get','ticket-create','ticket-list','ticket-get','ticket-event'];
 private EnterpriseLedger $l;private EnterpriseReporting $report;private Auth $auth;
 public function __construct(private PDO $p){$this->l=new EnterpriseLedger($p);$this->report=new EnterpriseReporting($this->l);$this->auth=new Auth($p);}
 private function actor(bool $pro,string $token):array{
  if($pro){$a=$this->l->professional($token);if(!$a)throw new EnterpriseFault(401);return $a;}
  $a=$this->auth->actor($token);if(!$a)throw new EnterpriseFault(401);$o=(int)$a['id'];if($a['role']!=='owner'||(int)$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()!==$o)throw new EnterpriseFault(403);return ['owner'=>$o,'professional'=>null];
 }
 private function site(array $a,int $id):array{$s=$this->l->site($a['owner'],$id);if($a['professional']!==null&&!$this->l->allowed($a['owner'],$id,$a['professional']))throw new EnterpriseFault(404);return $s;}
 private function ticket(array $a,int $id):array{$t=$this->l->ticket($a['owner'],$id);$this->site($a,$t['site_id']);return $t;}
 private function writeArgs(string $action,array $a,array $fields):array{FinanceLedger::exact($a,[...$fields,'request_key','confirmed']);EnterprisePolicy::confirmed($a);return EnterprisePolicy::key($action,$a);}
 private function siteWrite(string $action,array $a,int $o):array{
  $create=$action==='site-create';$k=$this->writeArgs($action,$a,$create?['account_id','property_id','config']:['site_id','expected_version','config']);$cfg=EnterprisePolicy::site($a['config']);
  if($old=$this->l->replay($create?'sites':'site_versions',$o,$k))return [200,$this->l->site($o,(int)($create?$old['id']:$old['site_id']))];
  if($create){$account=EnterprisePolicy::id($a['account_id']);$this->l->account($o,$account);$id=$this->l->insert('sites',['owner_id'=>$o,'account_id'=>$account,'property_id'=>EnterprisePolicy::id($a['property_id'])]+$k);$v=1;}
  else{$id=EnterprisePolicy::id($a['site_id']);$s=$this->l->site($o,$id);if($s['version']!==EnterprisePolicy::number($a['expected_version'],1,999))throw new EnterpriseFault(409);$v=$s['version']+1;}
  $this->l->insert('site_versions',['owner_id'=>$o,'site_id'=>$id,'version'=>$v]+$cfg+($create?EnterprisePolicy::childKey():$k));return [201,$this->l->site($o,$id)];
 }
 private function contractWrite(string $action,array $a,int $o):array{
  $create=$action==='contract-create';$k=$this->writeArgs($action,$a,$create?['account_id','config']:['contract_id','expected_version','config']);$cfg=EnterprisePolicy::contract($a['config']);$sites=$cfg['site_ids'];unset($cfg['site_ids']);
  if($old=$this->l->replay($create?'contracts':'contract_versions',$o,$k))return [200,$this->l->contract($o,(int)($create?$old['id']:$old['contract_id']))];
  if($create){$account=EnterprisePolicy::id($a['account_id']);$this->l->account($o,$account);$id=$this->l->insert('contracts',['owner_id'=>$o,'account_id'=>$account]+$k);$v=1;}
  else{$id=EnterprisePolicy::id($a['contract_id']);$c=$this->l->contract($o,$id);if($c['version']!==EnterprisePolicy::number($a['expected_version'],1,999)||$c['status']==='closed')throw new EnterpriseFault(409);$account=$c['account_id'];$v=$c['version']+1;}
  foreach($sites as $site){$s=$this->l->site($o,$site);if($s['account_id']!==$account||!$s['home_current'])throw new EnterpriseFault(409);}
  $vid=$this->l->insert('contract_versions',['owner_id'=>$o,'contract_id'=>$id,'version'=>$v,'site_count'=>count($sites)]+$cfg+($create?EnterprisePolicy::childKey():$k));
  foreach($sites as $site)$this->l->insert('contract_sites',['owner_id'=>$o,'contract_version_id'=>$vid,'site_id'=>$site]+EnterprisePolicy::childKey());
  return [201,$this->l->contract($o,$id)];
 }
 private function service(array $a,int $o):array{
  $k=$this->writeArgs('service-link',$a,['site_id','job_id','kind','contract_version_id','expected_link_id']);$site=$this->l->site($o,EnterprisePolicy::id($a['site_id']));$job=EnterprisePolicy::id($a['job_id']);$kind=EnterprisePolicy::choice($a['kind'],['link','unlink']);$vid=EnterprisePolicy::id($a['contract_version_id']);
  if($old=$this->l->replay('service_links',$o,$k))return [200,['id'=>(int)$old['id'],'kind'=>$old['kind'],'current'=>$this->l->linkCurrent($old)]];
  $last=$this->l->lastLink($o,$job);$expected=$a['expected_link_id']===null?null:EnterprisePolicy::id($a['expected_link_id']);if(($last?(int)$last['id']:null)!==$expected)throw new EnterpriseFault(409);
  if($kind==='unlink'){if(!$last||$last['kind']!=='link'||(int)$last['site_id']!==$site['id']||(int)$last['contract_version_id']!==$vid)throw new EnterpriseFault(409);$facts=array_intersect_key($last,array_flip(['assignment_id','assignment_updated_at','schedule_id','starts_at','ends_at','home_revision']));}
  else{if(!$site['home_current']||($last&&$last['kind']==='link'))throw new EnterpriseFault(409);
   $rows=$this->l->q("SELECT a.id AS assignment_id,a.updated_at AS assignment_updated_at,s.id AS schedule_id,s.starts_at,s.ends_at FROM core.job_assignments a JOIN core.schedules s ON s.job_id=a.job_id WHERE a.job_id=?",[$job])->fetchAll();if(count($rows)!==1)throw new EnterpriseFault(409);$facts=$rows[0]+['home_revision'=>$site['home_revision']];}
  $id=$this->l->insert('service_links',['owner_id'=>$o,'site_id'=>$site['id'],'job_id'=>$job,'kind'=>$kind,'contract_version_id'=>$vid]+$facts+$k);return [201,['id'=>$id,'kind'=>$kind,'current'=>$this->l->linkCurrent($this->l->row('service_links',$o,$id))]];
 }
 private function ticketWrite(string $action,array $a,array $actor):array{
  $o=$actor['owner'];$pro=$actor['professional'];$create=$action==='ticket-create';
  $k=$this->writeArgs($action,$a,$create?['site_id','priority','category','note']:['ticket_id','kind','expected_event_id','note']);$note=EnterprisePolicy::text($a['note'],240,true);
  if($create){$site=$this->site($actor,EnterprisePolicy::id($a['site_id']));$priority=EnterprisePolicy::choice($a['priority'],EnterprisePolicy::PRIORITIES);$category=EnterprisePolicy::choice($a['category'],EnterprisePolicy::CATEGORIES);
   if($old=$this->l->replay('tickets',$o,$k)){if(($old['professional_account_id']===null?null:(int)$old['professional_account_id'])!==$pro)throw new EnterpriseFault(409);return [200,$this->ticket($actor,(int)$old['id'])];}
   $contract=$this->l->activeContract($o,$site['id'],FinanceLedger::today());$id=$this->l->insert('tickets',['owner_id'=>$o,'site_id'=>$site['id'],'priority'=>$priority,'category'=>$category,'note'=>$note,'professional_account_id'=>$pro]+EnterpriseSLA::deadlines($contract,$priority,time())+$k);
  }else{$id=EnterprisePolicy::id($a['ticket_id']);$t=$this->ticket($actor,$id);$kind=EnterprisePolicy::choice($a['kind'],['acknowledge','propose-resolution','resolve','reopen','cancel']);if($pro!==null&&!in_array($kind,['acknowledge','propose-resolution'],true))throw new EnterpriseFault(403);
   if($old=$this->l->replay('ticket_events',$o,$k)){if(($old['professional_account_id']===null?null:(int)$old['professional_account_id'])!==$pro)throw new EnterpriseFault(409);return [200,$this->ticket($actor,(int)$old['ticket_id'])];}
   $expected=$a['expected_event_id']===null?null:EnterprisePolicy::id($a['expected_event_id']);if($t['last_event_id']!==$expected||count($t['events'])>=1000)throw new EnterpriseFault(409);
   $this->l->insert('ticket_events',['owner_id'=>$o,'ticket_id'=>$id,'kind'=>$kind,'note'=>$note,'professional_account_id'=>$pro]+$k);
  }
  return [201,$this->ticket($actor,$id)];
 }
 private function statement(string $action,array $a,int $o):array{
  $save=$action==='statement-issue';$fields=['account_id','from','through'];$k=$save?$this->writeArgs($action,$a,[...$fields,'reviewed_at','preview_hash','supersedes']):null;if(!$save)FinanceLedger::exact($a,$fields);
  $id=EnterprisePolicy::id($a['account_id']);[$from,$to]=EnterprisePolicy::range($a,366);if($to>FinanceLedger::today())throw new InvalidArgumentException();
  if($save&&($old=$this->l->replay('statements',$o,$k)))return [200,$this->l->statement($o,(int)$old['id'])];
  $s=$this->report->snapshot($o,$id,$from,$to);$reviewed=$save?EnterprisePolicy::number($a['reviewed_at'],1,4102444800):time();$hash=EnterprisePolicy::hash([$s,$reviewed]);
  if(!$save)return [200,['statement'=>$s,'totals'=>EnterpriseReporting::totals($s['lines']),'reviewed_at'=>$reviewed,'preview_hash'=>$hash,'dry_run'=>true]];
  if($reviewed>time()||time()-$reviewed>900||!is_string($a['preview_hash'])||!hash_equals($hash,$a['preview_hash'])||$s['supersedes']!==$a['supersedes'])throw new EnterpriseFault(409);
  if($s['supersedes']!==null&&$this->l->statement($o,$s['supersedes'])['source_hash']===$s['source_hash'])throw new EnterpriseFault(409);
  $sid=$this->l->insert('statements',['owner_id'=>$o,'account_id'=>$id,'from_on'=>$from,'through_on'=>$to,'source_hash'=>$s['source_hash'],'supersedes'=>$s['supersedes'],'excluded_count'=>$s['excluded_count'],'line_count'=>count($s['lines'])]+$k);
  foreach($s['lines'] as $line)$this->l->insert('statement_lines',['owner_id'=>$o,'statement_id'=>$sid]+$line+EnterprisePolicy::childKey());return [201,$this->l->statement($o,$sid)];
 }
 private function dispatch(string $action,array $a,array $actor):array{
  $o=$actor['owner'];$pro=$actor['professional'];
  switch($action){
   case 'account-create':$k=$this->writeArgs($action,$a,['client_id']);if($old=$this->l->replay('accounts',$o,$k))return [200,$this->l->account($o,(int)$old['id'])];$id=$this->l->insert('accounts',['owner_id'=>$o,'client_id'=>EnterprisePolicy::id($a['client_id'])]+$k);return [201,$this->l->account($o,$id)];
   case 'site-create':case 'site-revise':return $this->siteWrite($action,$a,$o);
   case 'contract-create':case 'contract-revise':return $this->contractWrite($action,$a,$o);
   case 'access-event':$k=$this->writeArgs($action,$a,['site_id','professional_account_id','kind','expires_at']);$site=$this->l->site($o,EnterprisePolicy::id($a['site_id']));$kind=EnterprisePolicy::choice($a['kind'],['grant','revoke']);$pa=EnterprisePolicy::id($a['professional_account_id']);$expiry=$kind==='grant'?gmdate('c',EnterprisePolicy::number($a['expires_at'],time()+1,time()+366*86400)):null;if($kind==='revoke'&&$a['expires_at']!==null)throw new InvalidArgumentException();if($old=$this->l->replay('access_events',$o,$k))return [200,['id'=>(int)$old['id']]];$id=$this->l->insert('access_events',['owner_id'=>$o,'site_id'=>$site['id'],'professional_account_id'=>$pa,'kind'=>$kind,'expires_at'=>$expiry]+$k);return [201,['id'=>$id]];
   case 'service-link':return $this->service($a,$o);
   case 'ticket-create':case 'ticket-event':return $this->ticketWrite($action,$a,$actor);
   case 'statement-preview':case 'statement-issue':return $this->statement($action,$a,$o);
   case 'site-get':case 'contract-get':case 'ticket-get':case 'statement-get':case 'statement-export':
    FinanceLedger::exact($a,['id']);$id=EnterprisePolicy::id($a['id']);
    if($action==='site-get')return [200,$this->site($actor,$id)];
    if($action==='contract-get')return [200,$this->l->contract($o,$id)];
    if($action==='ticket-get')return [200,$this->ticket($actor,$id)];
    $s=$this->l->statement($o,$id);$current=$this->report->snapshot($o,$s['account_id'],$s['from'],$s['through']);$s['source_current']=$s['source_hash']===$current['source_hash'];$s['latest']=$current['supersedes']===$id;$s['totals']=EnterpriseReporting::totals($s['lines']);if($action==='statement-export'){$csv=EnterpriseReporting::csv($s);return [200,['csv'=>$csv,'sha256'=>hash('sha256',$csv),'source_current'=>$s['source_current'],'currency'=>'USD']];}return [200,$s];
   case 'dashboard':
    FinanceLedger::exact($a,['from','through']);[$from,$to]=EnterprisePolicy::range($a,31);$r=$this->l->q("SELECT id FROM core.enterprise_tickets WHERE owner_id=? AND (created_at AT TIME ZONE 'America/New_York')::date BETWEEN ? AND ? ORDER BY id LIMIT 201",[$o,$from,$to])->fetchAll(PDO::FETCH_COLUMN);if(count($r)>200)throw new EnterpriseFault(503);
    $tickets=[];foreach($r as $id){$t=$this->l->ticket($o,(int)$id);unset($t['events'],$t['note']);$tickets[]=$t;}
    $contracts=$this->l->q("SELECT id,contract_id,ends_on,renewal_days FROM core.enterprise_contract_versions v WHERE owner_id=? AND status='active' AND version=(SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=v.contract_id) AND ends_on BETWEEN ? AND CAST(? AS date)+renewal_days ORDER BY ends_on,id LIMIT 201",[$o,$from,$to])->fetchAll();if(count($contracts)>200)throw new EnterpriseFault(503);
    return [200,['from'=>$from,'through'=>$to,'tickets'=>$tickets,'renewal_review'=>$contracts,'service_performance'=>$this->report->dashboard($o,$from,$to),'links'=>['quality'=>'/quality','finance'=>'/finance','inventory'=>'/inventory','academy'=>'/academy','automation'=>'/automation','smart_quote'=>'/smart-quote','smart_booking'=>'/smart-booking','logistics'=>'/'],'external_notifications'=>false]];
  }
  $table=match($action){'account-list'=>'accounts','site-list'=>'sites','contract-list'=>'contracts','access-list'=>'access_events','ticket-list'=>'tickets','statement-list'=>'statements',default=>throw new EnterpriseFault(404)};
  $scope=match($table){'sites','contracts','statements'=>'account_id','access_events','tickets'=>'site_id',default=>null};
  FinanceLedger::exact($a,$scope?['after_id','limit',$scope]:['after_id','limit']);[$after,$limit]=EnterprisePolicy::page($a);$where='';$args=[];
  if($scope&&$a[$scope]!==null){$id=EnterprisePolicy::id($a[$scope]);if($scope==='site_id')$this->site($actor,$id);elseif($pro===null)$this->l->account($o,$id);$where=" AND $scope=?";$args[]=$id;}
  if($pro!==null){if($table==='sites'){$where.=' AND core.enterprise_allowed(owner_id,id,?)';$args[]=$pro;}elseif($table==='tickets'){$where.=' AND core.enterprise_allowed(owner_id,site_id,?)';$args[]=$pro;}}
  $p=$this->l->list($table,$o,$after,$limit,$where,$args);$items=[];foreach($p['items'] as $x){$id=(int)$x['id'];$items[]=match($table){'accounts'=>$this->l->account($o,$id),'sites'=>$this->site($actor,$id),'contracts'=>$this->l->contract($o,$id),'tickets'=>$this->ticket($actor,$id),'statements'=>['id'=>$id,'account_id'=>(int)$x['account_id'],'from'=>$x['from_on'],'through'=>$x['through_on'],'source_hash'=>trim($x['source_hash'])],default=>array_intersect_key($x,array_flip(['id','site_id','professional_account_id','kind','expires_at','created_at']))};}return [200,['items'=>$items,'next_after_id'=>$p['next_after_id']]];
 }
 public function handle(string $method,string $path,array $query,string $token,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin|professional-portal)/enterprise/([a-z-]+)$~D',$path,$m))return FinanceLedger::fail(404);$pro=$m[1]!=='admin';$action=$m[2];if(!in_array($action,$pro?self::PRO:self::ADMIN,true))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')return [415,['error'=>'JSON required']];if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  try{$actor=$this->actor($pro,$token);$a=AutomationPolicy::object(json_decode($raw,false,16,JSON_THROW_ON_ERROR));return Database::transaction($this->p,function()use($actor,$pro,$token,$action,$a){$this->l->lock();if($this->actor($pro,$token)!==$actor)throw new EnterpriseFault(403);$r=$this->dispatch($action,$a,$actor);if($r[0]===201)$this->auth->audit($actor['owner'],'enterprise-'.$action,'enterprise',$r[1]['id']??null,'success');$r[1]+=['synthetic'=>true,'commercial_write_authorized'=>false];if(strlen(AutomationPolicy::json($r[1]))>800000)throw new EnterpriseFault(503);return $r;});}
  catch(EnterpriseFault $e){return FinanceLedger::fail($e->status);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return FinanceLedger::fail(409);throw $e;}
 }
}
