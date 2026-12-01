<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class FinanceAnalytics {
 public function __construct(private FinanceLedger $l){}
 private static function sum(array &$b,array $e):void{$v=(int)$e['amount_cents'];$b[$e['debit']]+=$v;$b[$e['credit']]-=$v;}
 private static function pnl(array $b):array{
  $expenses=[];foreach(FinanceLedger::EXPENSES as $c)$expenses[$c]=$b[$c];$revenue=-$b['revenue'];$cost=array_sum($expenses);$profit=$revenue-$cost;
  return ['revenue_cents'=>$revenue,'expenses_cents'=>$cost,'expense_categories'=>$expenses,'profit_cents'=>$profit,'margin_bps'=>$revenue>0?(int)round(10000*$profit/$revenue):null];
 }
 private static function blank():array{return array_fill_keys(FinanceLedger::ACCOUNTS,0);}
 public function report(int $owner,array $a):array{
  FinanceLedger::exact($a,['from','through']);$from=FinanceLedger::date($a['from']);$to=FinanceLedger::date($a['through']);if($from>$to||$from<FinanceLedger::shift($to,-365))throw new InvalidArgumentException();
  $entries=$this->l->q('SELECT e.*,d.job_id,d.client_id,d.property_id,d.team_id FROM core.finance_entries e LEFT JOIN core.finance_documents d ON d.id=e.document_id AND d.owner_id=e.owner_id WHERE e.owner_id=? AND e.effective_on<=? ORDER BY e.effective_on,e.id LIMIT 5001',[$owner,$to])->fetchAll();
  if(count($entries)>5000)return FinanceLedger::fail(503);
  $all=self::blank();$period=self::blank();$opening=0;$in=0;$out=0;$capital=0;$by=['job'=>[],'client'=>[],'property'=>[],'team'=>[]];$daily=[];$reconCount=0;$unmatched=0;$unmatchedSigned=0;
  $matches=$this->l->q('SELECT entry_id FROM core.finance_reconciliations WHERE owner_id=? AND statement_on<=?',[$owner,$to])->fetchAll(\PDO::FETCH_COLUMN);$matched=array_fill_keys($matches,true);
  foreach($entries as $e){self::sum($all,$e);$cash=$e['debit']==='cash'?(int)$e['amount_cents']:($e['credit']==='cash'?-(int)$e['amount_cents']:0);
   if($cash!==0){if(isset($matched[$e['id']]))$reconCount++;else{$unmatched++;$unmatchedSigned+=$cash;}}
   if($e['effective_on']<$from){$opening+=$cash;continue;}
   self::sum($period,$e);if($cash>0)$in+=$cash;else $out-=$cash;
   if($e['debit']==='equity'||$e['credit']==='equity')$capital+=$cash;
   $day=$e['effective_on'];$daily[$day]??=['date'=>$day,'inflow_cents'=>0,'outflow_cents'=>0];if($cash>0)$daily[$day]['inflow_cents']+=$cash;else $daily[$day]['outflow_cents']-=$cash;
   foreach($by as $dimension=>&$groups){$id=$e[$dimension.'_id'];if($id===null)continue;$groups[$id]??=self::blank();self::sum($groups[$id],$e);}unset($groups);
  }
  $profit=self::pnl($period);$cash=$all['cash'];$grouped=[];
  foreach($by as $dim=>$groups){$rows=[];foreach($groups as $id=>$b){$p=self::pnl($b);if($p['revenue_cents']===0&&$p['expenses_cents']===0)continue;$rows[]=['id'=>(int)$id]+$p;}usort($rows,static fn($a,$b)=>$a['id']<=>$b['id']);$grouped[$dim]=$rows;}
  $docs=$this->l->q('SELECT * FROM core.finance_documents WHERE owner_id=? AND issued_on<=? ORDER BY id LIMIT 1001',[$owner,$to])->fetchAll();if(count($docs)>1000)return FinanceLedger::fail(503);
  $receivable=0;$payable=0;$overdueR=0;$overdueP=0;$forecast=[];foreach([30,60,90] as $n)$forecast[$n]=['days'=>$n,'through'=>FinanceLedger::shift($to,$n),'expected_receipts_cents'=>0,'expected_payments_cents'=>0];
  $estimated=[];$unallocated=0;
  foreach($docs as $d){
   $amount=$this->l->outstanding($d,$to);if($amount<0)throw new \RuntimeException('Negative document balance');
   if($d['kind']==='invoice'){$receivable+=$amount;if($d['due_on']<$to)$overdueR+=$amount;}else{$payable+=$amount;if($d['due_on']<$to)$overdueP+=$amount;}
   if($amount>0)foreach($forecast as &$f){if($d['due_on']<=$f['through'])$f[$d['kind']==='invoice'?'expected_receipts_cents':'expected_payments_cents']+=$amount;}unset($f);
   if($d['kind']==='invoice'&&$d['issued_on']>=$from&&!$this->l->voided($d,$to)){
    $s=json_decode($d['source_snapshot'],true,16,JSON_THROW_ON_ERROR);
    $estimated[]=['job_id'=>(int)$d['job_id'],'invoice_cents'=>(int)$d['amount_cents'],'estimated_cost_cents'=>$s['estimated_cost_cents']??null,'estimated_profit_cents'=>$s['estimated_profit_cents']??null,'actual_cost_cents'=>null];
   }
  }
  foreach($estimated as &$v){foreach($grouped['job'] as $g)if($g['id']===$v['job_id']){$v['actual_cost_cents']=$g['expenses_cents'];break;}}unset($v);
  foreach($forecast as &$f)$f['projected_cash_cents']=$cash+$f['expected_receipts_cents']-$f['expected_payments_cents'];unset($f);
  $alerts=[];if($cash<0)$alerts[]=['code'=>'negative_cash','cents'=>$cash];if($overdueR>0)$alerts[]=['code'=>'overdue_receivable','cents'=>$overdueR];if($overdueP>0)$alerts[]=['code'=>'overdue_payable','cents'=>$overdueP];foreach($grouped['job'] as $g)if($g['margin_bps']!==null&&$g['margin_bps']<2500)$alerts[]=['code'=>$g['profit_cents']<0?'negative_job_margin':'low_job_margin','job_id'=>$g['id'],'margin_bps'=>$g['margin_bps']];
  $bookings=(int)$this->l->q("SELECT count(*) FROM core.booking_slots s JOIN core.booking_series b ON b.id=s.series_id LEFT JOIN core.booking_cancellations c ON c.series_id=b.id WHERE b.owner_id=? AND c.series_id IS NULL AND s.starts_at>CAST(? AS date) AND s.starts_at<CAST(? AS date)+interval '1 day'",[$owner,$to,FinanceLedger::shift($to,90)])->fetchColumn();
  $actual=['cash_cents'=>$cash,'receivable_cents'=>$receivable,'payable_cents'=>$payable,'equity_cents'=>-$all['equity'],'retained_profit_cents'=>self::pnl($all)['profit_cents']];
  if(array_sum($all)!==0||$receivable!==$all['receivable']||$payable!==-$all['payable']||$cash!==$opening+$in-$out||$cash+$receivable!==$payable+$actual['equity_cents']+$actual['retained_profit_cents'])throw new \RuntimeException('Ledger invariant violated');
  return [200,['currency'=>'USD','synthetic'=>true,'from'=>$from,'through'=>$to,'balance'=>$actual,'trial_balance_cents'=>$all,'pnl'=>$profit,'cash_flow'=>['opening_cents'=>$opening,'inflow_cents'=>$in,'outflow_cents'=>$out,'net_cents'=>$in-$out,'financing_net_cents'=>$capital,'operating_net_cents'=>$in-$out-$capital,'closing_cents'=>$cash,'daily'=>array_values($daily)],'overdue_receivable_cents'=>$overdueR,'overdue_payable_cents'=>$overdueP,'forecast'=>array_values($forecast),'tentative_booking_slots_90d'=>$bookings,'profitability'=>$grouped,'quote_comparison'=>$estimated,'reconciliation'=>['matched_count'=>$reconCount,'unmatched_count'=>$unmatched,'unmatched_signed_cents'=>$unmatchedSigned],'alerts'=>$alerts,'accounting_certified'=>false]];
 }
 public function export(int $owner,array $a):array{
  FinanceLedger::exact($a,['from','through']);$from=FinanceLedger::date($a['from']);$to=FinanceLedger::date($a['through']);if($from>$to||$from<FinanceLedger::shift($to,-365))throw new InvalidArgumentException();
  $rows=$this->l->q('SELECT id,document_id,effective_on,kind,debit,credit,amount_cents,cash_reference,reversal_of FROM core.finance_entries WHERE owner_id=? AND effective_on BETWEEN ? AND ? ORDER BY effective_on,id LIMIT 1001',[$owner,$from,$to])->fetchAll();if(count($rows)>1000)return FinanceLedger::fail(503);
  $csv="entry_id,document_id,date,kind,account,debit_cents,credit_cents,currency,reversal_of\n";
  foreach($rows as $e){foreach(['debit','credit'] as $side)$csv.=implode(',',[$e['id'],$e['document_id']??'',$e['effective_on'],$e['kind'],$e[$side],$side==='debit'?$e['amount_cents']:0,$side==='credit'?$e['amount_cents']:0,'USD',$e['reversal_of']??''])."\n";}
  return [200,['currency'=>'USD','synthetic'=>true,'entry_count'=>count($rows),'csv'=>$csv,'sha256'=>hash('sha256',$csv)]];
 }
}
