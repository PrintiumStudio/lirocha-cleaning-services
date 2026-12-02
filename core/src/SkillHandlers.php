<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use RuntimeException;
final class AutomationSource extends RuntimeException {public function __construct(public readonly int $status){parent::__construct('Source unavailable');}}
final class SkillHandlers {
 public function __construct(private PDO $p){}
 private function call(string $class,string $path,array $params,string $authorization):array{
  // The class and path can only originate from the fixed match below.
  $raw=AutomationPolicy::json((object)$params);
  if(strlen($raw)>12000)throw new InvalidArgumentException();
  [$status,$result]=(new $class($this->p))->handle('POST',$path,[],$authorization,'application/json',$raw);
  if($status!==200||!is_array($result))throw new AutomationSource(in_array($status,[400,401,403,404,409,503],true)?$status:503);
  return $result;
 }
 private static function integers(array $a,array $keys):array{
  $out=[];foreach($keys as $k){$v=$a[$k]??null;if($v!==null&&!is_int($v))throw new AutomationSource(503);$out[$k]=$v;}return $out;
 }
 private static function bps(mixed $v):?int{if($v===null)return null;if(!is_numeric($v)||!is_finite((float)$v))throw new AutomationSource(503);return (int)round((float)$v*100);}
 private static function result(array $metrics,bool $partial=false,array $extra=[]):array{return ['metrics'=>$metrics,'partial'=>$partial]+$extra;}
 public function run(string $skill,array $a,string $authorization):array{
  if($this->p->inTransaction())throw new RuntimeException('Source must run outside automation transaction');
  $out=match($skill){
   'smart-quote'=>$this->quote($a,$authorization),
   'smart-logistics'=>$this->logistics($a,$authorization),
   'smart-booking'=>$this->booking($a,$authorization),
   'home-dna'=>$this->home($a,$authorization),
   'quality-inspector'=>$this->quality($a,$authorization),
   'finance-analyst'=>$this->finance($a,$authorization),
   'inventory-manager'=>$this->inventory($a,$authorization),
   'academy-coach'=>$this->academy($a,$authorization),
   'customer-experience'=>$this->customer($a,$authorization),
   'business-intelligence'=>$this->business($a,$authorization),
   default=>throw new InvalidArgumentException()
  };
  if(strlen(AutomationPolicy::json($out))>8192)throw new AutomationSource(503);
  return $out;
 }
 private function quote(array $a,string $t):array{
  $r=$this->call(SmartQuote::class,'/v1/admin/smart-quote/calculate',$a,$t);$v=$r['result'];
  return self::result(self::integers($v,['proposed_price_cents','recommended_price_cents','total_cost_cents','profit_cents','margin_bps','target_bps','person_minutes']),false,['currency'=>'USD','property_revision'=>(int)$r['property_revision'],'policy_version'=>(int)$r['policy_version'],'decision'=>InventoryLedger::choice($v['decision'],['eligible_for_review','requires_revision']),'booking_authorized'=>false]);
 }
 private function logistics(array $a,string $t):array{
  FinanceLedger::exact($a,['job_id','start_date','days','context_revision','planning']);
  $r=$this->call(AdminLogistics::class,'/v1/admin/logistics/recommend',$a,$t);$options=$r['recommendations']??[];
  $best=$options[0]??[];return self::result(['recommendation_count'=>count($options),'excluded_days'=>count($r['excluded_days']??[]),'best_extra_travel_minutes'=>$best['extra_travel_minutes']??null,'best_extra_tenths_mile'=>$best['extra_tenths_mile']??null],false,['context_revision'=>$r['context_revision'],'option_hash'=>AutomationPolicy::hash($options),'mode'=>InventoryLedger::choice($r['mode'],['manual_travel_inputs','local_osrm_estimate']),'traffic_live'=>false,'booking_authorized'=>false]);
 }
 private function booking(array $a,string $t):array{
  $r=$this->call(SmartBooking::class,'/v1/admin/smart-booking/preview',$a,$t);$options=$r['options'];$rejected=$r['rejected'];
  return self::result(['option_count'=>count($options),'rejected_count'=>count($rejected),'price_cents'=>(int)$r['price_cents'],'margin_bps'=>(int)$r['margin_bps']],false,['property_revision'=>(int)$r['property_revision'],'policy_version'=>(int)$r['policy_version'],'area_revision'=>(int)$r['area_revision'],'option_hash'=>AutomationPolicy::hash([$options,$rejected]),'currency'=>'USD','booking_authorized'=>false]);
 }
 private function home(array $a,string $t):array{
  $r=$this->call(HomeDNA::class,'/v1/admin/home-dna/get',$a,$t);return self::result(['revision'=>(int)$r['revision'],'room_count'=>count($r['profile']['rooms'])],false,['redacted'=>true]);
 }
 private function quality(array $a,string $t):array{
  $r=$this->call(QualityIntelligence::class,'/v1/admin/quality/metrics',$a,$t);
  return self::result(self::integers($r,['inspections','finalized','rework_count','open_corrections','overdue_corrections'])+['rework_bps'=>self::bps($r['rework_percent']),'average_score_bps'=>self::bps($r['average_score'])],(bool)$r['partial'],['days'=>(int)$r['days']]);
 }
 private function finance(array $a,string $t):array{
  $r=$this->call(FinanceIntelligence::class,'/v1/admin/finance/report',$a,$t);
  return self::result(self::integers($r['pnl'],['revenue_cents','expenses_cents','profit_cents','margin_bps'])+self::integers($r,['overdue_receivable_cents','overdue_payable_cents']),false,['from'=>$r['from'],'through'=>$r['through'],'currency'=>'USD','accounting_certified'=>false]);
 }
 private function inventory(array $a,string $t):array{
  $r=$this->call(InventoryIntelligence::class,'/v1/admin/inventory/report',$a,$t);
  return self::result(self::integers($r,['low_stock_count','pending_requests','open_orders_count','inventory_value_cents','expired_value_cents']),false,['as_of'=>$r['as_of'],'currency'=>'USD']);
 }
 private function academy(array $a,string $t):array{
  $r=$this->call(AcademyIntelligence::class,'/v1/admin/academy/report',$a,$t);
  return self::result(self::integers($r['metrics'],['courses','valid_certificates','expiring_certificates','practical_pending'])+['recommendation_count'=>count($r['recommendations'])],false,['as_of'=>FinanceLedger::today(),'employment_decisions_authorized'=>false]);
 }
 private function customer(array $a,string $t):array{
  $r=$this->call(CustomerPortal::class,'/v1/admin/customer-portal/requests',$a,$t);$items=$r['items'];$counts=['property'=>0,'quote_approval'=>0,'booking'=>0,'cancellation'=>0];$keys=[];
  foreach($items as $v){$k=InventoryLedger::choice($v['kind'],array_keys($counts));$counts[$k]++;$keys[]=[(int)$v['id'],$k];}
  return self::result(['request_count'=>count($items)]+$counts,count($items)===$a['limit'],['page_only'=>true,'page_hash'=>AutomationPolicy::hash($keys),'outbound_authorized'=>false]);
 }
 private function business(array $a,string $t):array{
  FinanceLedger::exact($a,['from','through','days']);$q=$this->quality(['days'=>$a['days']],$t);$f=$this->finance(['from'=>$a['from'],'through'=>$a['through']],$t);$i=$this->inventory([],$t);$c=$this->academy([],$t);
  return self::result(['quality'=>$q['metrics'],'finance'=>$f['metrics'],'inventory'=>$i['metrics'],'academy'=>$c['metrics']],$q['partial']||$f['partial']||$i['partial']||$c['partial'],['from'=>$f['from'],'through'=>$f['through'],'days'=>$q['days'],'as_of'=>$i['as_of'],'currency'=>'USD','non_atomic_sources'=>true]);
 }
}
