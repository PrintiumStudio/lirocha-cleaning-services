<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use DateTimeImmutable;
use InvalidArgumentException;
require_once __DIR__.'/RentalPolicy.php';
require_once __DIR__.'/RentalPlanner.php';
require_once __DIR__.'/RentalLedger.php';
final class RentalIntelligence {
 private Auth $auth;private RentalLedger $l;
 public function __construct(private PDO $p){$this->auth=new Auth($p);$this->l=new RentalLedger($p);}
 private function owner(string $token):int{
  $a=$this->auth->actor($token);if(!$a)throw new RentalFault(401);$id=(int)$a['id'];
  if($a['role']!=='owner'||(int)$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()!==$id)throw new RentalFault(403);return $id;
 }
 private function tx(string $t,int $owner,callable $fn):mixed{return Database::transaction($this->p,function()use($t,$owner,$fn){$this->l->lock();if($this->owner($t)!==$owner)throw new RentalFault(403);return $fn();});}
 private function key(string $action,array $a):array{return ['request_key'=>FinanceLedger::key($a['request_key']??null),'payload_hash'=>RentalPolicy::hash([$action,(object)$a])];}
 private function audit(int $owner,string $action,int $id):void{$this->auth->audit($owner,$action,'rental',$id,'success');}
 private function source(string $class,string $path,array $params,string $token):array{
  if($this->p->inTransaction())throw new \RuntimeException('Nested source transaction');
  [$s,$v]=(new $class($this->p))->handle('POST',$path,[],$token,'application/json',AutomationPolicy::json((object)$params));
  if($s!==200||!is_array($v))throw new RentalFault(in_array($s,[400,401,403,404,409,503],true)?$s:503);return $v;
 }
 private function profileWrite(string $action,array $a,int $owner,string $t):array{
  $create=$action==='profile-create';FinanceLedger::exact($a,$create?['property_id','config','request_key','confirmed']:['rental_id','expected_version','config','request_key','confirmed']);RentalPolicy::confirmed($a);$key=$this->key($action,$a);$cfg=RentalPolicy::profile($a['config']);
  $id=RentalPolicy::id($a[$create?'property_id':'rental_id']);$expected=$create?0:RentalPolicy::number($a['expected_version'],1,999);
  return $this->tx($t,$owner,function()use($create,$owner,$id,$expected,$cfg,$key,$action){
   if($old=$this->l->replay($create?'properties':'property_versions',$owner,$key))return [200,$this->l->property($owner,(int)($create?$old['id']:$old['rental_id']))];
   if($create){
    if(!$this->l->q('SELECT id FROM core.home_properties WHERE id=? AND owner_id=?',[$id,$owner])->fetchColumn())throw new RentalFault(404);
    $rental=$this->l->insert('properties',['owner_id'=>$owner,'property_id'=>$id]+$key);$property=$id;
   }else{$old=$this->l->property($owner,$id);if($old['version']!==$expected)throw new RentalFault(409);$rental=$id;$property=$old['property_id'];}
   if((int)$this->l->q('SELECT max(revision) FROM core.home_revisions WHERE property_id=?',[$property])->fetchColumn()!==$cfg['home_revision'])throw new RentalFault(409);
   $cfg['linen_required']=AutomationPolicy::json((object)$cfg['linen_required']);
   $this->l->insert('property_versions',['owner_id'=>$owner,'rental_id'=>$rental,'version'=>$expected+1]+$cfg+$key);$this->audit($owner,$action,$rental);
   return [201,$this->l->property($owner,$rental)];
  });
 }
 private function stayWrite(string $action,array $a,int $owner,string $t):array{
  $create=$action==='stay-create';$cancel=$action==='stay-cancel';$fields=$create?['rental_id','channel']:['stay_id','expected_version'];
  if(!$cancel)$fields=array_merge($fields,['arrival','departure']);FinanceLedger::exact($a,array_merge($fields,['request_key','confirmed']));RentalPolicy::confirmed($a);$key=$this->key($action,$a);
  $id=RentalPolicy::id($a[$create?'rental_id':'stay_id']);$expected=$create?0:RentalPolicy::number($a['expected_version'],1,999);
  $dates=$cancel?null:RentalPolicy::stay($a['arrival'],$a['departure']);$channel=$create?InventoryLedger::choice($a['channel'],RentalPolicy::CHANNELS):null;
  return $this->tx($t,$owner,function()use($create,$cancel,$owner,$id,$expected,$dates,$channel,$key,$action){
   if($old=$this->l->replay($create?'stays':'stay_versions',$owner,$key))return [200,$this->l->stay($owner,(int)($create?$old['id']:$old['stay_id']))];
   if($create){$p=$this->l->property($owner,$id);if(!$p['home_current'])throw new RentalFault(409);$rental=$id;$stay=$this->l->insert('stays',['owner_id'=>$owner,'rental_id'=>$id,'channel'=>$channel]+$key);}
   else{$s=$this->l->stay($owner,$id);if($s['version']!==$expected||$s['status']!=='confirmed')throw new RentalFault(409);$rental=$s['rental_id'];$stay=$id;if($cancel)$dates=['arrival_at'=>$s['arrival_at'],'departure_at'=>$s['departure_at']];}
   $this->l->insert('stay_versions',['owner_id'=>$owner,'rental_id'=>$rental,'stay_id'=>$stay,'version'=>$expected+1,'status'=>$cancel?'cancelled':'confirmed']+$dates+$key);$this->audit($owner,$action,$stay);
   return [201,$this->l->stay($owner,$stay)];
  });
 }
 private function planLocal(array $a,int $owner):array{
  $s=$this->l->stay($owner,RentalPolicy::id($a['stay_id']));$p=$this->l->property($owner,$s['rental_id']);
  if(!$p['home_current']||$s['status']!=='confirmed')throw new RentalFault(409);$next=$this->l->next($owner,$s);
  $manual=$a['manual_deadline']===null?null:RentalPolicy::instant($a['manual_deadline']);if($manual&&($next||$manual->getTimestamp()<=strtotime($s['departure_at'])||$manual->getTimestamp()>strtotime($s['departure_at'])+31*86400))throw new InvalidArgumentException();
  $quote=$a['quote_id']===null?null:$this->l->quote($owner,RentalPolicy::id($a['quote_id']),$p);
  $w=RentalPlanner::window($p,$s,$next,$manual,$quote['duration_minutes']??$p['cleaning_minutes']);
  return ['rental_id'=>$p['id'],'property_id'=>$p['property_id'],'property_version_id'=>$p['version_id'],'home_revision'=>$p['home_revision'],'stay_id'=>$s['id'],'stay_version_id'=>$s['version_id'],'next_stay_id'=>$next['id']??null,'next_version_id'=>$next['version_id']??null,'supersedes'=>$this->l->latestTurnover($owner,$s['id']),'window'=>$w,'quote'=>$quote];
 }
 private function planArgs(array $a,bool $save):array{
  $fields=['stay_id','manual_deadline','quote_id','booking'];if($save)$fields=array_merge($fields,['preview_hash','reviewed_at','request_key','confirmed']);FinanceLedger::exact($a,$fields);
  if($a['booking']!==null&&$a['quote_id']===null)throw new InvalidArgumentException();
  if($save){RentalPolicy::confirmed($a);AutomationPolicy::digest($a['preview_hash']);RentalPolicy::number($a['reviewed_at'],1,4102444800);if($a['reviewed_at']>time()||time()-$a['reviewed_at']>900)throw new RentalFault(409);}
  return $a;
 }
 private function planSource(array $a,array $local,string $t):?array{
  if($a['booking']===null)return null;
  $b=RentalPolicy::object($a['booking'],['quote_id','start_date','start_minute','count','team_ids','state','locality_key','area_revision','route','replace_id']);
  if($b['quote_id']!==$a['quote_id']||$b['count']!==1||$b['replace_id']!==null)throw new InvalidArgumentException();
  $v=$this->source(SmartBooking::class,'/v1/admin/smart-booking/preview',$b,$t);
  $options=[];foreach($v['options'] as $opt){$slot=$opt['slots'][0]??null;if(!$slot||!$local['window']['feasible'])continue;
   if(strtotime($slot['starts_at'])>=strtotime($local['window']['checkout_at'])&&strtotime($slot['ends_at'])<=strtotime($local['window']['deadline_at']))$options[]=['team_id'=>$opt['team_id'],'capacity_revision'=>$opt['capacity_revision'],'starts_at'=>$slot['starts_at'],'ends_at'=>$slot['ends_at']];
  }
  return ['option_count'=>count($options),'options'=>$options,'rejected_count'=>count($v['rejected'])+count($v['options'])-count($options),'source_hash'=>RentalPolicy::hash($v),'booking_authorized'=>false,'traffic_live'=>false];
 }
 private function plan(string $action,array $a,int $owner,string $t):array{
  $save=$action==='turnover-prepare';$a=$this->planArgs($a,$save);$key=$save?$this->key($action,$a):null;
  if($save){$old=$this->tx($t,$owner,fn()=>$this->l->replay('turnovers',$owner,$key));if($old)return [200,$this->turnover($owner,(int)$old['id'],$t)];}
  $local=$this->tx($t,$owner,fn()=>$this->planLocal($a,$owner));$booking=$this->planSource($a,$local,$t);
  $snapshot=$local+['booking'=>$booking];$reviewed=$save?$a['reviewed_at']:time();$hash=RentalPolicy::hash([$snapshot,$reviewed]);
  if(strlen(AutomationPolicy::json($snapshot))>7800)throw new RentalFault(503);
  if(!$save){$this->owner($t);return [200,['planning'=>$snapshot,'preview_hash'=>$hash,'reviewed_at'=>$reviewed,'dry_run'=>true]];}
  if(!$local['window']['feasible']||!hash_equals($a['preview_hash'],$hash))throw new RentalFault(409);
  $result=$this->tx($t,$owner,function()use($a,$owner,$local,$snapshot,$hash,$key,$action){
   if($old=$this->l->replay('turnovers',$owner,$key))return [200,(int)$old['id']];
   if(time()-$a['reviewed_at']>900||RentalPolicy::hash($this->planLocal($a,$owner))!==RentalPolicy::hash($local))throw new RentalFault(409);
   $w=$local['window'];$id=$this->l->insert('turnovers',['owner_id'=>$owner,'rental_id'=>$local['rental_id'],'stay_id'=>$local['stay_id'],'property_version_id'=>$local['property_version_id'],'stay_version_id'=>$local['stay_version_id'],'next_stay_id'=>$local['next_stay_id'],'next_version_id'=>$local['next_version_id'],'manual_deadline'=>$w['manual_deadline'],'checkout_at'=>$w['checkout_at'],'deadline_at'=>$w['deadline_at'],'cleaning_minutes'=>$w['cleaning_minutes'],'quote_id'=>$local['quote']['id']??null,'planning'=>AutomationPolicy::json($snapshot),'planning_hash'=>$hash,'supersedes'=>$local['supersedes']]+$key);
   $this->audit($owner,$action,$id);return [201,$id];
  });
  return [$result[0],$this->turnover($owner,$result[1],$t)];
 }
 private function localFacts(int $owner,int $id):array{
  $r=$this->l->row('turnovers',$owner,$id);$event=$this->l->event($owner,$id);$attach=$this->l->event($owner,$id,'attach-job');$linen=$this->l->linen($owner,$id);
  $pv=$this->l->row('property_versions',$owner,(int)$r['property_version_id']);$need=json_decode($pv['linen_required'],true,8,JSON_THROW_ON_ERROR);
  $lin=RentalPolicy::linenResult($need,$linen?json_decode($linen['counts'],true,8,JSON_THROW_ON_ERROR):null);
  $service=$attach?$this->l->service($owner,$r,(int)$attach['job_id'],(int)$attach['inspection_id']):null;
  return ['row'=>$r,'event'=>$event,'attach'=>$attach,'linen_id'=>$linen?(int)$linen['id']:null,'linen'=>$lin,'service'=>$service,'current_plan'=>$this->l->planCurrent($owner,$r)];
 }
 private function quality(array $facts,string $t):?array{
  if(!$facts['service'])return null;$id=(int)$facts['service']['inspection_id'];
  $q=$this->source(QualityIntelligence::class,'/v1/admin/quality/get',['inspection_id'=>$id],$t);
  $open=0;foreach($q['items'] as $i)if($i['correction']!==null&&$i['correction']['status']!=='resolved')$open++;
  return ['id'=>$id,'phase'=>$q['phase'],'score'=>$q['last_final']['score']??null,'current_assignment'=>$q['current_assignment'],'round'=>$q['round'],'open_corrections'=>$open,'complete'=>$q['summary']['answered']===$q['summary']['total'],'target'=>QualityPolicy::TARGETS['score']];
 }
 private function evidence(array $f,?array $q):array{
  $facts=['current_plan'=>$f['current_plan'],'current_service'=>$f['service']!==null&&($q['current_assignment']??false)===true,'completed'=>($f['service']['status']??null)==='completed'&&strtotime($f['service']['ends_at'])<=time(),'inspection_finalized'=>($q['phase']??null)==='finalized','inspection_passed'=>($q['score']??-1)>=QualityPolicy::TARGETS['score']&&($q['open_corrections']??-1)===0&&($q['complete']??false),'linen_complete'=>$f['linen']['complete']];
  return RentalPlanner::readiness($facts)+['hash'=>RentalPolicy::hash([$f['current_plan'],$f['service'],$f['linen_id'],$f['linen'],$q]),'quality'=>$q];
 }
 private function turnover(int $owner,int $id,string $t):array{
  $f=$this->tx($t,$owner,fn()=>$this->localFacts($owner,$id));$q=null;
  try{$q=$this->quality($f,$t);}catch(RentalFault $e){if(!in_array($e->status,[404,409,503],true))throw $e;}
  // Re-read after the module call; changed facts invalidate the projection.
  $now=$this->tx($t,$owner,fn()=>$this->localFacts($owner,$id));if(RentalPolicy::hash($now)!==RentalPolicy::hash($f)){$f=$now;$q=null;}
  $e=$this->evidence($f,$q);$r=$f['row'];$kind=$f['event']['kind']??null;
  $ready=$kind==='mark-ready'&&$e['eligible']&&hash_equals(trim($f['event']['evidence_hash']),$e['hash']);
  $state=$kind==='cancel'?'cancelled':(!$f['current_plan']?'stale':($ready?'ready':($kind==='mark-ready'?'review_required':($f['attach']?'service_linked':'planned'))));
  return ['id'=>$id,'stay_id'=>(int)$r['stay_id'],'rental_id'=>(int)$r['rental_id'],'planning'=>json_decode($r['planning'],true,16,JSON_THROW_ON_ERROR),'planning_hash'=>trim($r['planning_hash']),'state'=>$state,'current_plan'=>$f['current_plan'],'last_event_id'=>$f['event']?(int)$f['event']['id']:null,'last_event'=>$kind,'job_id'=>$f['attach']?(int)$f['attach']['job_id']:null,'inspection_id'=>$f['attach']?(int)$f['attach']['inspection_id']:null,'linen'=>$f['linen'],'linen_check_id'=>$f['linen_id'],'readiness'=>$e,'ready'=>$ready,'late'=>$ready?strtotime($f['event']['created_at'])>strtotime($r['deadline_at']):time()>strtotime($r['deadline_at']),'guest_notified'=>false,'booking_authorized'=>false];
 }
 private function linenWrite(array $a,int $owner,string $t):array{
  FinanceLedger::exact($a,['turnover_id','counts','expected_check_id','request_key','confirmed']);RentalPolicy::confirmed($a);$key=$this->key('linen-check',$a);$id=RentalPolicy::id($a['turnover_id']);$expected=$a['expected_check_id']===null?null:RentalPolicy::id($a['expected_check_id']);$counts=RentalPolicy::linens($a['counts']);
  $status=$this->tx($t,$owner,function()use($owner,$id,$expected,$counts,$key){
   if($this->l->replay('linen_checks',$owner,$key))return 200;$f=$this->localFacts($owner,$id);
   if(!$f['current_plan']||$f['linen_id']!==$expected)throw new RentalFault(409);
   $this->l->insert('linen_checks',['owner_id'=>$owner,'turnover_id'=>$id,'counts'=>AutomationPolicy::json($counts)]+$key);$this->audit($owner,'linen-check',$id);return 201;
  });return [$status,$this->turnover($owner,$id,$t)];
 }
 private function eventWrite(array $a,int $owner,string $t):array{
  FinanceLedger::exact($a,['turnover_id','kind','expected_event_id','job_id','inspection_id','evidence_hash','request_key','confirmed']);RentalPolicy::confirmed($a);
  $id=RentalPolicy::id($a['turnover_id']);$kind=InventoryLedger::choice($a['kind'],['attach-job','mark-ready','revoke-ready','cancel']);$expected=$a['expected_event_id']===null?null:RentalPolicy::id($a['expected_event_id']);$key=$this->key('turnover-event',$a);
  $job=$a['job_id']===null?null:RentalPolicy::id($a['job_id']);$inspection=$a['inspection_id']===null?null:RentalPolicy::id($a['inspection_id']);$digest=$a['evidence_hash']===null?null:AutomationPolicy::digest($a['evidence_hash']);
  if($kind==='attach-job'){if(!$job||!$inspection||$digest!==null)throw new InvalidArgumentException();}
  elseif($kind==='mark-ready'){if(!$job||!$inspection||$digest===null)throw new InvalidArgumentException();}
  elseif($job!==null||$inspection!==null||$digest!==null)throw new InvalidArgumentException();
  $read=$this->tx($t,$owner,function()use($owner,$id,$key,$kind,$expected,$job,$inspection){
   if($this->l->replay('turnover_events',$owner,$key))return ['replay'=>true];$f=$this->localFacts($owner,$id);$ev=$f['event'];
   if(($ev?(int)$ev['id']:null)!==$expected||($ev['kind']??null)==='cancel'||($this->l->latestTurnover($owner,(int)$f['row']['stay_id'])!==$id))throw new RentalFault(409);
   if(in_array($kind,['attach-job','mark-ready'],true)&&!$f['current_plan'])throw new RentalFault(409);
   if($kind==='attach-job'){$f['service']=$this->l->service($owner,$f['row'],$job,$inspection);if(!$f['service'])throw new RentalFault(409);}
   if($kind==='mark-ready'&&(!$f['attach']||(int)$f['attach']['job_id']!==$job||(int)$f['attach']['inspection_id']!==$inspection))throw new RentalFault(409);
   return $f;
  });
  if(isset($read['replay']))return [200,$this->turnover($owner,$id,$t)];
  $q=in_array($kind,['attach-job','mark-ready'],true)?$this->quality($read,$t):null;
  $status=$this->tx($t,$owner,function()use($owner,$id,$kind,$expected,$job,$inspection,$digest,$key,$read,$q){
   if($this->l->replay('turnover_events',$owner,$key))return 200;
   $f=$this->localFacts($owner,$id);if($kind==='attach-job')$f['service']=$this->l->service($owner,$f['row'],$job,$inspection);
   if(RentalPolicy::hash($f)!==RentalPolicy::hash($read))throw new RentalFault(409);
   $e=$this->evidence($f,$q);$stored=null;
   if($kind==='attach-job'){if(!$f['service']||!($q['current_assignment']??false)||($f['event']['kind']??null)==='mark-ready')throw new RentalFault(409);$stored=$e['hash'];}
   elseif($kind==='mark-ready'){if(!$e['eligible']||!hash_equals($digest,$e['hash'])||($f['event']['kind']??null)==='mark-ready')throw new RentalFault(409);$stored=$e['hash'];}
   elseif($kind==='revoke-ready'&&($f['event']['kind']??null)!=='mark-ready')throw new RentalFault(409);
   $this->l->insert('turnover_events',['owner_id'=>$owner,'turnover_id'=>$id,'kind'=>$kind,'job_id'=>$job,'inspection_id'=>$inspection,'evidence_hash'=>$stored]+$key);$this->audit($owner,$kind,$id);return 201;
  });return [$status,$this->turnover($owner,$id,$t)];
 }
 private function report(array $a,int $owner,string $t):array{
  FinanceLedger::exact($a,['from','through']);$from=BookingPlanner::day($a['from']);$to=BookingPlanner::day($a['through']);$days=(int)$from->diff($to)->format('%r%a');if($days<0||$days>30)throw new InvalidArgumentException();
  $start=RentalPolicy::stamp(BookingPlanner::local($a['from'],0));$end=RentalPolicy::stamp(BookingPlanner::local($to->modify('+1 day')->format('Y-m-d'),0));
  $r=$this->tx($t,$owner,function()use($owner,$start,$end){
   $ids=$this->l->q("SELECT s.id FROM core.rental_stays s CROSS JOIN LATERAL (SELECT * FROM core.rental_stay_versions WHERE stay_id=s.id ORDER BY version DESC LIMIT 1) v WHERE s.owner_id=? AND v.status='confirmed' AND v.arrival_at<CAST(? AS timestamptz) AND v.departure_at>=CAST(? AS timestamptz) ORDER BY v.arrival_at,s.id LIMIT 201",[$owner,$end,$start])->fetchAll(PDO::FETCH_COLUMN);
   if(count($ids)>200)throw new RentalFault(503);
   $items=[];foreach($ids as $id){$s=$this->l->stay($owner,(int)$id);$n=$this->l->next($owner,$s);$p=$this->l->property($owner,$s['rental_id']);$latest=$this->l->latestTurnover($owner,$s['id']);$turn=$latest?$this->l->row('turnovers',$owner,$latest):null;$event=$latest?$this->l->event($owner,$latest):null;$w=RentalPlanner::window($p,$s,$n,null,$p['cleaning_minutes']);$items[]=$s+['turnover_id'=>$latest,'priority'=>$w['priority'],'same_day'=>$w['same_day'],'plan_current'=>$turn?$this->l->planCurrent($owner,$turn):false,'last_event'=>$event['kind']??null,'needs_readiness_check'=>true];}
   return ['properties'=>(int)$this->l->q('SELECT count(*) FROM core.rental_properties WHERE owner_id=?',[$owner])->fetchColumn(),'items'=>$items,'partial'=>false];
  });
  // A calendar is not a live release board: inspect the individual turnover for current readiness.
  $inventory=null;try{$i=$this->source(InventoryIntelligence::class,'/v1/admin/inventory/report',[],$t);$inventory=array_intersect_key($i,array_flip(['as_of','low_stock_count','pending_requests','open_orders_count']));}catch(RentalFault $e){if(!in_array($e->status,[409,503],true))throw $e;}
  $this->owner($t);return [200,$r+['from'=>$a['from'],'through'=>$a['through'],'timezone'=>BookingPlanner::ZONE,'external_sync'=>false,'inventory_overview'=>$inventory,'inventory_is_company_wide'=>true]];
 }
 private function read(string $action,array $a,int $owner,string $t):array{
  if($action==='dashboard')return $this->report($a,$owner,$t);
  if($action==='turnover-get'){
   FinanceLedger::exact($a,['id','finance_from','finance_through','logistics']);$id=RentalPolicy::id($a['id']);$v=$this->turnover($owner,$id,$t);$v['finance']=null;$v['logistics']=null;
   if(($a['finance_from']===null)!==($a['finance_through']===null))throw new InvalidArgumentException();
   if($a['finance_from']!==null){$from=FinanceLedger::date($a['finance_from']);$to=FinanceLedger::date($a['finance_through']);if($from>$to||$from<FinanceLedger::shift($to,-365))throw new InvalidArgumentException();
    if($v['job_id']!==null){$f=$this->source(FinanceIntelligence::class,'/v1/admin/finance/report',['from'=>$from,'through'=>$to],$t);foreach($f['profitability']['job'] as $row)if($row['id']===$v['job_id']){$v['finance']=['from'=>$from,'through'=>$to,'currency'=>'USD','posted_only'=>true]+array_intersect_key($row,array_flip(['revenue_cents','expenses_cents','profit_cents','margin_bps']));break;}}
   }
   if($a['logistics']!==null){$g=RentalPolicy::object($a['logistics'],['job_id','start_date','days','context_revision','planning']);if(!$v['current_plan'])throw new RentalFault(409);$candidate=RentalPolicy::id($g['job_id']);
    // Smart Logistics accepts pending unscheduled jobs only. A same-client candidate is not proof of property identity or assignment.
    if(!$this->l->q("SELECT j.id FROM core.jobs j JOIN core.home_properties h ON h.client_id=j.client_id JOIN core.rental_properties rp ON rp.property_id=h.id WHERE rp.id=? AND rp.owner_id=? AND j.id=? AND j.status='pending'",[$v['rental_id'],$owner,$candidate])->fetchColumn())throw new RentalFault(409);
    $x=$this->source(AdminLogistics::class,'/v1/admin/logistics/recommend',$g,$t);$v['logistics']=['candidate_job_id'=>$candidate,'property_match_verified'=>false,'recommendation_count'=>count($x['recommendations']),'context_revision'=>$x['context_revision'],'mode'=>$x['mode']??'manual_travel_inputs','traffic_live'=>false,'schedule_modified'=>false];}
   $this->owner($t);return [200,$v];
  }
  if(in_array($action,['profile-get','stay-get'],true)){FinanceLedger::exact($a,['id']);$id=RentalPolicy::id($a['id']);return [200,$this->tx($t,$owner,fn()=>$action==='profile-get'?$this->l->property($owner,$id):$this->l->stay($owner,$id))];}
  $table=match($action){'profile-list'=>'properties','stay-list'=>'stays','turnover-list'=>'turnovers'};
  FinanceLedger::exact($a,$table==='properties'?['after_id','limit']:['after_id','limit','rental_id']);$after=RentalPolicy::number($a['after_id'],0,9007199254740991);$limit=RentalPolicy::number($a['limit'],1,50);$rid=isset($a['rental_id'])?RentalPolicy::id($a['rental_id']):null;
  return $this->tx($t,$owner,function()use($owner,$table,$after,$limit,$rid){
   if($rid!==null)$this->l->property($owner,$rid);$p=$this->l->page($table,$owner,$after,$limit,$rid);$items=[];
   foreach($p['ids'] as $id){if($table==='properties')$items[]=$this->l->property($owner,$id);elseif($table==='stays')$items[]=$this->l->stay($owner,$id);else{$r=$this->l->row('turnovers',$owner,$id);$e=$this->l->event($owner,$id);$items[]=['id'=>$id,'rental_id'=>(int)$r['rental_id'],'stay_id'=>(int)$r['stay_id'],'checkout_at'=>RentalPolicy::dbstamp($r['checkout_at']),'deadline_at'=>RentalPolicy::dbstamp($r['deadline_at']),'current_plan'=>$this->l->planCurrent($owner,$r),'last_event'=>$e['kind']??null,'needs_readiness_check'=>true];}}
   return [200,['items'=>$items,'next_after_id'=>$p['next_after_id']]];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/admin/airbnb/(profile-create|profile-revise|profile-get|profile-list|stay-create|stay-revise|stay-cancel|stay-get|stay-list|turnover-preview|turnover-prepare|turnover-list|turnover-get|turnover-event|linen-check|dashboard)$~D',$path,$m))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')return [415,['error'=>'JSON required']];if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  try{
   $owner=$this->owner($authorization);$a=AutomationPolicy::object(json_decode($raw,false,16,JSON_THROW_ON_ERROR));$action=$m[1];
   $res=match($action){'profile-create','profile-revise'=>$this->profileWrite($action,$a,$owner,$authorization),'stay-create','stay-revise','stay-cancel'=>$this->stayWrite($action,$a,$owner,$authorization),'turnover-preview','turnover-prepare'=>$this->plan($action,$a,$owner,$authorization),'linen-check'=>$this->linenWrite($a,$owner,$authorization),'turnover-event'=>$this->eventWrite($a,$owner,$authorization),default=>$this->read($action,$a,$owner,$authorization)};
   if(in_array($res[0],[200,201],true))$res[1]+=['synthetic'=>true,'external_sync'=>false,'commercial_write_authorized'=>false];
   if(strlen(AutomationPolicy::json($res[1]))>800000)throw new RentalFault(503);return $res;
  }catch(RentalFault $e){return FinanceLedger::fail($e->status);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return FinanceLedger::fail(409);throw $e;}
 }
}
