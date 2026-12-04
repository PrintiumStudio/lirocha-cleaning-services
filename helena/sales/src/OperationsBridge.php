<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../conversation/src/SafetyRouter.php';
require_once __DIR__.'/../../conversation/src/SlotPolicy.php';
require_once __DIR__.'/../../chemical/src/DecisionEngine.php';
require_once __DIR__.'/../../cleaning/src/DecisionEngine.php';
require_once __DIR__.'/../../src/SkillBridge.php';
require_once '/app/src/FinanceLedger.php';
use Synmeron\Helena\{Actor,SkillBridge,Denied};
use Synmeron\Helena\Conversation\{SafetyRouter,SlotPolicy};
use Synmeron\Helena\Chemical\DecisionEngine as ChemicalEngine;
use Synmeron\Helena\Cleaning\DecisionEngine as CleaningEngine;
use LiRocha\Core\FinanceLedger;
final class OperationsBridge{
 public function __construct(private readonly ChemicalEngine $chemical,private readonly CleaningEngine $cleaning){}
 public static function safety(array $q):?string{
  $s=$q['slots'];$v=[];
  if(($s['mode']??null)==='chemical'&&is_array($s['payload']??null))$v['chemical']=$s['payload'];
  if(($s['mode']??null)==='cleaning'&&is_array($s['payload']??null))$v['cleaning']=$s['payload'];
  return SafetyRouter::check(['text'=>$q['text'],'slots'=>$v]);
 }
 public static function typed(string $kind,array $v,string $id,string $locale):array{
  // Reuse strict prior payload validator, then replace domain ID with dedicated sales namespace.
  $k=$kind==='chemical'?'chemical':'cleaning';$i=$kind==='chemical'?'chemical.safety':'cleaning.sop';
  $r=SlotPolicy::parse($i,[$k=>$v],$id,$locale);
  if(!$r['valid'])throw new Denied('sales_invalid');$q=$r['data'][$k];$q['id']=SL::child($id,$kind);return $q;
 }
 public function preview(Actor $a,string $kind,array $q):array{
  $r=$kind==='chemical'?$this->chemical->evaluate($a,SL::json($q)):$this->cleaning->preview($a,SL::json($q));
  if(($r['action_authorized']??null)!==false||($r['synthetic']??null)!==true)throw new Denied('sales_operations');
  $code=match($r['status']){'emergency'=>($r['contact']==='911'?'emergency_911':'emergency_poison'),'blocked'=>'blocked','fixture_validated','fixture_preview'=>'bridge',default=>'review'};
  return ['code'=>$code,'module'=>$kind==='chemical'?'HAI-04':'HAI-05','status'=>$r['status'],'action_authorized'=>false];
 }
 public static function booking(Actor $a):array{return SkillBridge::describe('smart-booking',$a)+['availability_confirmed'=>false,'booking_authorized'=>false];}
 public static function finance(Actor $a,array $v):array{
  $contract=SkillBridge::describe('finance-analyst',$a);$v=SL::exact($v,['from','through','metrics','partial']);
  try{FinanceLedger::date($v['from']);FinanceLedger::date($v['through']);}catch(\Throwable){throw new Denied('sales_invalid');}
  if($v['from']>$v['through']||$v['partial']!==false||!is_array($v['metrics']))throw new Denied('sales_invalid');
  $m=SL::exact($v['metrics'],['revenue_cents','expenses_cents','profit_cents','margin_bps','overdue_receivable_cents','overdue_payable_cents']);
  foreach($m as $k=>$n){if($k==='margin_bps'&&$n===null)continue;SL::n($n,in_array($k,['profit_cents','margin_bps'],true)?-2000000000:0,2000000000);}
  if($m['profit_cents']!==$m['revenue_cents']-$m['expenses_cents'])throw new Denied('sales_invalid');
  // No exposure of supplied amounts as actual financials; contract validation only.
  return $contract+['synthetic'=>true,'accounting_certified'=>false,'forecast_authorized'=>false,'shape_valid'=>true];
 }
}
