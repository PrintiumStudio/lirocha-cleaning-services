<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
final class SmartAISources{
 private int $calls=0;
 function __construct(private PDO $p,private SmartAIIdentity $identity){}
 private function call(string $class,string $path,array $params,array $actor,string $t,string $method='POST',int $cost=1):array{
  $this->identity->check($actor,$t);$this->calls+=$cost;if($this->calls>5||$this->p->inTransaction())throw new SmartAIFault(503);
  [$s,$r]=(new $class($this->p))->handle($method,$path,[],$t,'application/json',AutomationPolicy::json((object)$params));
  if($s!==200||!is_array($r))throw new SmartAIFault(in_array($s,[400,401,403,404,409,503],true)?$s:503);
  $this->identity->check($actor,$t);return $r;
 }
 private static function ints(array $r,array $keys):array{
  $v=[];foreach($keys as $k){$x=$r[$k]??null;if($x!==null&&!is_int($x))throw new SmartAIFault(503);$v[$k]=$x;}return $v;
 }
 private static function enum(mixed $v,array $choices):?string{if($v===null)return null;if(!in_array($v,$choices,true))throw new SmartAIFault(503);return $v;}
 private static function date(mixed $v):?string{if($v===null)return null;if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new SmartAIFault(503);return $v;}
 private static function numericTree(array $v,int $depth=0):array{
  if($depth>3||count($v)>50)throw new SmartAIFault(503);$r=[];foreach($v as $k=>$x){if(!is_string($k)||!preg_match('/^[a-z][a-z0-9_]{0,50}$/D',$k))throw new SmartAIFault(503);if(is_array($x))$r[$k]=self::numericTree($x,$depth+1);elseif(is_int($x)||$x===null||is_bool($x))$r[$k]=$x;else throw new SmartAIFault(503);}return $r;
 }
 private static function rows(array $r,array $ints,array $enums=[],array $bools=[]):array{
  $v=[];foreach($r['items'] as $x){$row=self::ints($x,$ints);foreach($enums as $k=>$allowed)$row[$k]=self::enum($x[$k]??null,$allowed);foreach($bools as $k){$b=$x[$k]??null;if($b!==null&&!is_bool($b))throw new SmartAIFault(503);$row[$k]=$b;}$v[]=$row;}return $v;
 }
 private static function scheduleRows(array $r,array $rows):array{foreach($rows as $i=>&$row){foreach(['starts_at','ends_at'] as $k){$raw=$r['items'][$i][$k]??null;if($raw===null){$row[$k]=null;continue;}if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}(?::?\d{2})?)$/D',$raw)||strtotime($raw)===false)throw new SmartAIFault(503);$row[$k]=gmdate('c',strtotime($raw));}}unset($row);return $rows;}
 private static function page(array $r,array $a,array $rows):array{return ['metrics'=>['page_count'=>count($rows)],'rows'=>$rows,'partial'=>($r['has_more']??false)||count($rows)===$a['limit']||$a['after_id']>0,'next_after_id'=>($r['next_after_id']??(count($rows)===$a['limit']?end($rows)['id']:null)),'scope'=>'page_only'];}
 private function business(string $id,array $a,array $actor,string $t):array{
  $this->identity->check($actor,$t);$this->calls+=($id==='business-intelligence'?4:1);if($this->calls>5||$this->p->inTransaction())throw new SmartAIFault(503);
  try{$v=(new SkillHandlers($this->p))->run($id,$a,$t);}catch(AutomationSource $e){throw new SmartAIFault($e->status);}
  $this->identity->check($actor,$t);
  // Only canonical numeric/enum projections, never return raw inputs or option hashes from sensitive calculations.
  $out=['metrics'=>self::numericTree($v['metrics']),'partial'=>(bool)$v['partial']];
  foreach(['property_revision','policy_version','area_revision','days'] as $k)if(isset($v[$k]))$out[$k]=self::ints($v,[$k])[$k];
  foreach(['from','through','as_of'] as $k)if(isset($v[$k]))$out[$k]=self::date($v[$k]);
  foreach(['redacted','page_only','non_atomic_sources'] as $k)if(isset($v[$k]))$out[$k]=(bool)$v[$k];
  if(isset($v['currency']))$out['currency']=self::enum($v['currency'],['USD']);
  if(isset($v['decision']))$out['decision']=self::enum($v['decision'],['eligible_for_review','requires_revision']);
  if(isset($v['mode']))$out['mode']=self::enum($v['mode'],['manual_travel_inputs','local_osrm_estimate']);
  if(in_array($id,SmartAIRegistry::SAVABLE,true))$out['legacy_summary_hash']=AutomationPolicy::hash($v);
  return $out;
 }
 function collect(string $id,array $a,array $actor,string $t):array{
  $this->calls=0;$source=$id;$p='/v1/admin/';$c='/v1/customer-portal/';$pro='/v1/professional-portal/';
  if(in_array($id,SkillRegistry::BUSINESS,true)){$v=$this->business($id,$a,$actor,$t);$source='10k:'.$id;}
  else switch($id){
   case 'crm-overview':$r=$this->call(AdminOperations::class,$p.'overview',[],$actor,$t,'GET');$v=['metrics'=>self::ints($r,['clients','upcoming']),'partial'=>false];foreach(['leads','estimates','jobs'] as $k)$v['metrics'][$k]=self::numericTree($r[$k]);break;
   case 'coverage-status':$r=$this->call(ServiceAreas::class,$p.'service-areas/get',[],$actor,$t)['policy'];$v=['metrics'=>$r?self::ints($r,['revision','max_miles','max_minutes'])+['state_count'=>count($r['states']),'included_count'=>count($r['included']),'excluded_count'=>count($r['excluded'])]:['revision'=>null,'max_miles'=>null,'max_minutes'=>null],'partial'=>!$r,'mode'=>$r?self::enum($r['mode'],['air','road']):null];break;
   case 'tracking-status':$r=$this->call(LiveTracking::class,'/v1/tracking/owner',$a,$actor,$t);$v=['metrics'=>self::ints($r,['job_id','eta_minutes','eta_valid_for_seconds']),'partial'=>$r['eta_minutes']===null,'status'=>self::enum($r['status'],['scheduled','en_route','arrived','in_progress','completed','stopped','revoked']),'eta_source'=>self::enum($r['eta_source'],['local_osrm_car_profile']),'traffic_live'=>false];break;
   case 'automation-status':$r=$this->call(AutomationIntelligence::class,$p.'automation/run-list',$a,$actor,$t);$rows=self::rows($r,['id','task_id'],['state'=>['prepared','approved','executed','cancelled','resolved','stale']],['fresh']);$v=self::page($r,$a,$rows);$v['partial']=$v['partial']||$r['next_after_id']!==null;break;
   case 'airbnb-review':$r=$this->call(RentalIntelligence::class,$p.'airbnb/dashboard',$a,$actor,$t,'POST',2);$v=['metrics'=>['properties'=>(int)$r['properties'],'stays'=>count($r['items']),'same_day'=>count(array_filter($r['items'],fn($x)=>$x['same_day'])),'current_plans'=>count(array_filter($r['items'],fn($x)=>$x['plan_current'])),'readiness_checks_required'=>count($r['items'])],'partial'=>(bool)$r['partial']||$r['inventory_overview']===null,'from'=>$a['from'],'through'=>$a['through'],'inventory_company_wide'=>true];break;
   case 'enterprise-review':$r=$this->call(EnterpriseIntelligence::class,$p.'enterprise/dashboard',$a,$actor,$t);$tickets=$r['tickets'];$v=['metrics'=>['tickets'=>count($tickets),'response_breaches'=>count(array_filter($tickets,fn($x)=>$x['response_breached']===true)),'resolution_breaches'=>count(array_filter($tickets,fn($x)=>$x['resolution_breached']===true)),'renewal_review'=>count($r['renewal_review']),'linked_sites'=>count($r['service_performance']['sites'])],'partial'=>false,'from'=>$a['from'],'through'=>$a['through']];break;
   case 'governance-status':$r=$this->call(AdminGovernance::class,$p.'governance/billing-summary',[],$actor,$t,'GET');$v=['metrics'=>['billing_drafts'=>self::numericTree($r['statuses'])],'currency'=>'USD','partial'=>false];break;
   case 'my-quotes':$r=$this->call(CustomerPortal::class,$c.'quotes',$a,$actor,$t);$v=self::page($r,$a,self::rows($r,['id','total_cents'],[],['current','approval_requested']));$v['currency']='USD';break;
   case 'my-services':$r=$this->call(CustomerPortal::class,$c.'services',$a,$actor,$t);$v=self::page($r,$a,self::scheduleRows($r,self::rows($r,['id'],['status'=>['pending','scheduled','active','completed','cancelled']])));break;
   case 'my-requests':$r=$this->call(CustomerPortal::class,$c.'requests',$a,$actor,$t);$v=self::page($r,$a,self::rows($r,['id'],['kind'=>['property','quote_approval','booking','cancellation']]));break;
   case 'my-workday':$r=$this->call(ProfessionalPortal::class,$pro.'schedule',$a,$actor,$t);$v=self::page($r,$a,self::scheduleRows($r,self::rows($r,['id'],['status'=>['scheduled','active'],'state'=>['not_started','check_in','pause','resume','check_out']])));break;
   case 'my-quality':$r=$this->call(QualityIntelligence::class,$pro.'quality/list',$a,$actor,$t);$v=self::page($r,$a,self::rows($r,['id','job_id'],['phase'=>['open','finalized','reopened','published','pending']],['current_assignment','published']));break;
   case 'my-training':$r=$this->call(AcademyIntelligence::class,$pro.'academy/list',$a,$actor,$t);$v=self::page($r,$a,self::rows($r,['id','progress_percent','lesson_count'],['status'=>['learning','assessment_ready','practical_pending','certified','superseded','locked','ready_to_certify','attempts_exhausted','review_required']]));break;
   case 'my-supplies':$r=$this->call(InventoryIntelligence::class,$pro.'inventory/list',$a,$actor,$t);$v=['metrics'=>['stock_lots'=>count($r['stock']),'products'=>count($r['products']),'requests'=>count($r['requests'])],'partial'=>false];break;
   case 'my-site-tickets':$r=$this->call(EnterpriseIntelligence::class,$pro.'enterprise/ticket-list',$a,$actor,$t);$v=self::page($r,$a,self::rows($r,['id','site_id'],['state'=>['open','acknowledge','propose-resolution','resolve','reopen','cancel'],'priority'=>['low','normal','high','urgent']],['response_breached','resolution_breached']));break;
   default:throw new SmartAIFault(400);
  }
  if(in_array($id,SmartAIRegistry::SAVABLE,true))$v['scope_params']=(object)$a;
  if(strlen(AutomationPolicy::json($v))>16384)throw new SmartAIFault(503);
  return ['source'=>$source,'version'=>1,'source_calls'=>$this->calls,'evidence'=>$v,'digest'=>AutomationPolicy::hash([$source,1,$v])];
 }
}
