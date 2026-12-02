<?php
declare(strict_types=1);
namespace LiRocha\Core;
final class SupplyPlanning {
 public function __construct(private InventoryLedger $l){}
 private static function ceildiv(int $a,int $b):int{return intdiv($a+$b-1,$b);}
 public function report(int $owner,array $a):array{
  InventoryLedger::exact($a,[]);$today=InventoryLedger::today();$since=FinanceLedger::shift($today,-29);$soon=FinanceLedger::shift($today,30);
  $products=$this->l->q('SELECT * FROM core.inventory_products WHERE owner_id=? ORDER BY id LIMIT 201',[$owner])->fetchAll();
  $lots=$this->l->q('SELECT * FROM core.inventory_lots WHERE owner_id=? ORDER BY id LIMIT 1001',[$owner])->fetchAll();
  $moves=$this->l->q('SELECT * FROM core.inventory_moves WHERE owner_id=? ORDER BY id LIMIT 5001',[$owner])->fetchAll();
  $orders=$this->l->q('SELECT * FROM core.inventory_orders WHERE owner_id=? ORDER BY id LIMIT 501',[$owner])->fetchAll();
  $locations=$this->l->q('SELECT * FROM core.inventory_locations WHERE owner_id=? ORDER BY id LIMIT 101',[$owner])->fetchAll();
  if(count($products)>200||count($lots)>1000||count($moves)>5000||count($orders)>500||count($locations)>100)return InventoryLedger::fail(503);
  $pmap=array_column($products,null,'id');$lmap=array_column($lots,null,'id');$locmap=array_column($locations,null,'id');
  $balances=[];$byProduct=[];$jobCosts=[];$teamCosts=[];$propertyCosts=[];$quoteCosts=[];$qualityCosts=[];$periodCost=0;$waste=0;$receipts=0;$conditions=[];$byId=[];$daily=[];
  foreach($moves as $m){
   $id=(int)$m['id'];$lot=(int)$m['lot_id'];$pid=(int)$lmap[$lot]['product_id'];$qty=(int)$m['quantity'];$cost=(int)$m['cost_cents'];$kind=$m['kind'];$byId[$id]=$m;
   foreach(['from_id'=>-1,'to_id'=>1] as $field=>$sign)if($m[$field]!==null){$loc=(int)$m[$field];$k=$lot.':'.$loc;$balances[$k]??=['lot_id'=>$lot,'location_id'=>$loc,'quantity'=>0,'cost_cents'=>0];$balances[$k]['quantity']+=$sign*$qty;$balances[$k]['cost_cents']+=$sign*$cost;}
   if($kind==='condition')$conditions[$lot]=$m['condition'];
   $source=$kind==='reverse'?$byId[(int)$m['reversal_of']]:$m;$sign=$kind==='reverse'?-1:1;
   if($source['kind']==='consume'){
    foreach(['job_id'=>&$jobCosts,'team_id'=>&$teamCosts,'property_id'=>&$propertyCosts,'quote_id'=>&$quoteCosts,'quality_id'=>&$qualityCosts] as $field=>&$map)if($source[$field]!==null){$k=(int)$source[$field];$map[$k]=($map[$k]??0)+$sign*$cost;}unset($map);
    if($m['effective_on']>=$since){$periodCost+=$sign*$cost;$byProduct[$pid]['used']=($byProduct[$pid]['used']??0)+$sign*$qty;$daily[$m['effective_on']]=($daily[$m['effective_on']]??0)+$sign*$cost;}
   }
   if($m['effective_on']>=$since&&$source['kind']==='waste')$waste+=$sign*$cost;
   if($m['effective_on']>=$since&&$kind==='receive')$receipts+=$cost;
  }
  $stock=[];$value=0;$expiredValue=0;$alerts=[];$available=[];$stockRows=[];
  foreach($balances as $b){
   if($b['quantity']<0||$b['cost_cents']<0||($b['quantity']===0&&$b['cost_cents']!==0))throw new \RuntimeException('Inventory integrity invariant');
   if(!$b['quantity'])continue;
   $lot=$lmap[$b['lot_id']];$product=$pmap[$lot['product_id']];$loc=$locmap[$b['location_id']];$pid=(int)$product['id'];$expired=$lot['expires_on']!==null&&$lot['expires_on']<$today;
   $condition=$product['kind']==='equipment'?($conditions[$b['lot_id']]??'ready'):null;$usable=!$expired&&($condition===null||$condition==='ready');
   $value+=$b['cost_cents'];if($expired)$expiredValue+=$b['cost_cents'];
   $stock[$pid]=($stock[$pid]??0)+$b['quantity'];if($usable)$available[$pid]=($available[$pid]??0)+$b['quantity'];
   if($expired||($lot['expires_on']!==null&&$lot['expires_on']<=$soon))$alerts[]=['code'=>$expired?'expired_lot':'expiring_lot','lot_id'=>$b['lot_id'],'location_id'=>$b['location_id']];
   if($condition!==null&&$condition!=='ready')$alerts[]=['code'=>'equipment_attention','lot_id'=>$b['lot_id'],'location_id'=>$b['location_id']];
   $stockRows[]=$b+['product_id'=>$pid,'label'=>$product['label'],'unit'=>$product['unit'],'kind'=>$product['kind'],'location_label'=>$loc['label'],'lot_code'=>$lot['code'],'expires_on'=>$lot['expires_on'],'usable'=>$usable,'condition'=>$condition];
  }
  if(count($stockRows)>1000)return InventoryLedger::fail(503);
  $orderViews=[];$incoming=[];$linked=0;$linkedReceipt=0;$linkedBills=[];
  foreach($orders as $o){$v=$this->l->orderView($o);$orderViews[]=$v;$pid=$v['product_id'];
   if(in_array($v['status'],['approved','partial'],true)){
    if($v['expected_on']<$today)$alerts[]=['code'=>'overdue_purchase','order_id'=>$v['id']];
    else $incoming[$pid][]=['date'=>$v['expected_on'],'quantity'=>$v['remaining_qty']];
   }
   if($v['finance_document_id']!==null){$doc=$this->l->q('SELECT amount_cents FROM core.finance_documents WHERE id=? AND owner_id=?',[$v['finance_document_id'],$owner])->fetchColumn();
    $void=(bool)$this->l->q("SELECT EXISTS(SELECT 1 FROM core.finance_entries r JOIN core.finance_entries e ON r.reversal_of=e.id WHERE e.document_id=? AND e.kind='bill')",[$v['finance_document_id']])->fetchColumn();$amount=$void?0:(int)$doc;$linked+=$amount;$linkedReceipt+=$v['received_cents'];$linkedBills[]=['order_id'=>$v['id'],'finance_document_id'=>$v['finance_document_id'],'bill_cents'=>$amount,'received_cents'=>$v['received_cents'],'difference_cents'=>$amount-$v['received_cents'],'voided'=>$void];}
  }
  $scheduled=(int)$this->l->q("SELECT count(*) FROM core.jobs j JOIN core.schedules s ON s.job_id=j.id WHERE j.status IN ('scheduled','active') AND s.starts_at>=now() AND s.starts_at<now()+interval '30 days'")->fetchColumn();
  $tentative=(int)$this->l->q("SELECT count(*) FROM core.booking_slots s JOIN core.booking_series b ON b.id=s.series_id WHERE b.owner_id=? AND s.starts_at>=now() AND s.starts_at<now()+interval '30 days' AND NOT EXISTS(SELECT 1 FROM core.booking_cancellations c WHERE c.series_id=b.id) AND NOT EXISTS(SELECT 1 FROM core.booking_series n WHERE n.supersedes=b.id)",[$owner])->fetchColumn();
  $completed=(int)$this->l->q("SELECT count(*) FROM core.jobs j JOIN core.schedules s ON s.job_id=j.id WHERE j.status='completed' AND (s.ends_at AT TIME ZONE 'America/New_York')::date BETWEEN ? AND ?",[$since,$today])->fetchColumn();
  $recommend=[];$low=0;
  foreach($products as $p){$pid=(int)$p['id'];$used=max(0,$byProduct[$pid]['used']??0);$qty=$available[$pid]??0;$horizon=(int)$p['lead_days']+(int)$p['safety_days'];
   // Historical usage and confirmed schedule are alternative estimates, not additive.
   $historical=self::ceildiv($used*$horizon,30);$scheduledEstimate=$completed>0?self::ceildiv($used*$scheduled*$horizon,$completed*30):0;
   $demand=max($historical,$scheduledEstimate);$target=max((int)$p['min_qty'],min((int)$p['max_qty'],$demand));$onOrder=0;$cutoff=FinanceLedger::shift($today,$horizon);
   foreach($incoming[$pid]??[] as $i)if($i['date']<=$cutoff)$onOrder+=$i['quantity'];
   $suggest=max(0,$target-$qty-$onOrder);if($qty<(int)$p['min_qty']){$low++;$alerts[]=['code'=>'low_stock','product_id'=>$pid];}
   $recommend[]=['product_id'=>$pid,'label'=>$p['label'],'unit'=>$p['unit'],'stock_qty'=>$stock[$pid]??0,'available_qty'=>$qty,'used_30d_qty'=>$used,'incoming_qty'=>$onOrder,'target_qty'=>$target,'suggested_qty'=>$suggest,'daily_use_numerator'=>$used,'daily_use_days'=>30,'lead_days'=>(int)$p['lead_days'],'safety_days'=>(int)$p['safety_days'],'estimated_demand_qty'=>$demand,'minimum_qty'=>(int)$p['min_qty'],'maximum_qty'=>(int)$p['max_qty']];
  }
  $group=fn(array $a)=>array_map(fn($id,$c)=>['id'=>(int)$id,'consumed_cents'=>$c],array_keys($a),array_values($a));
  $compare=[];foreach($quoteCosts as $id=>$cost){$v=$this->l->q("SELECT result->>'materials_cents' FROM core.smart_quotes WHERE owner_id=? AND id=?",[$owner,$id])->fetchColumn();$estimate=$v===false||$v===null?null:(int)$v;$compare[]=['quote_id'=>(int)$id,'estimated_materials_cents'=>$estimate,'consumed_cents'=>$cost,'difference_cents'=>$estimate===null?null:$cost-$estimate];}
  $finance=(int)$this->l->q("SELECT COALESCE(SUM(CASE WHEN debit='materials' THEN amount_cents WHEN credit='materials' THEN -amount_cents ELSE 0 END),0) FROM core.finance_entries WHERE owner_id=? AND effective_on BETWEEN ? AND ?",[$owner,$since,$today])->fetchColumn();
  $pending=(int)$this->l->q("SELECT count(*) FROM core.inventory_requests r WHERE r.owner_id=? AND NOT EXISTS(SELECT 1 FROM core.inventory_request_events e WHERE e.request_id=r.id)",[$owner])->fetchColumn();
  $days=[];for($i=0;$i<30;$i++){$d=FinanceLedger::shift($since,$i);$days[]=['date'=>$d,'consumed_cents'=>$daily[$d]??0];}
  // Cap combined rows to keep gateway responses bounded.
  if(count($alerts)>1000||count($linkedBills)>500||count($compare)>500||count($jobCosts)+count($teamCosts)+count($propertyCosts)+count($qualityCosts)>1500)return InventoryLedger::fail(503);
  $out=['as_of'=>$today,'from'=>$since,'inventory_value_cents'=>$value,'expired_value_cents'=>$expiredValue,'consumption_30d_cents'=>$periodCost,'waste_30d_cents'=>$waste,'purchase_receipts_30d_cents'=>$receipts,'finance_materials_30d_cents'=>$finance,'finance_linked_bills_cents'=>$linked,'linked_receipts_cents'=>$linkedReceipt,'linked_bill_comparison'=>$linkedBills,'low_stock_count'=>$low,'pending_requests'=>$pending,'open_orders_count'=>count(array_filter($orderViews,fn($v)=>in_array($v['status'],['requested','approved','partial'],true))),'scheduled_services_30d'=>$scheduled,'tentative_slots_30d'=>$tentative,'completed_services_30d'=>$completed,'stock'=>$stockRows,'recommendations'=>$recommend,'orders'=>$orderViews,'alerts'=>$alerts,'consumption_by_job'=>$group($jobCosts),'consumption_by_team'=>$group($teamCosts),'consumption_by_property'=>$group($propertyCosts),'consumption_by_quality'=>$group($qualityCosts),'quote_comparison'=>$compare,'daily'=>$days,'valuation'=>'managerial_only_no_automatic_finance_posting'];
  if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>800000)return InventoryLedger::fail(503);
  return [200,$out];
 }
 public function export(int $owner,array $a):array{
  InventoryLedger::exact($a,[]);$rows=$this->l->q("SELECT id,lot_id,kind,from_id,to_id,quantity,cost_cents,effective_on,job_id,team_id,property_id,quote_id,quality_id,reversal_of FROM core.inventory_moves WHERE owner_id=? ORDER BY id LIMIT 1001",[$owner])->fetchAll();if(count($rows)>1000)return InventoryLedger::fail(503);
  $f=fopen('php://temp','w+');fputcsv($f,['id','lot_id','kind','from_id','to_id','quantity','cost_cents','effective_on','job_id','team_id','property_id','quote_id','quality_id','reversal_of','currency'],',','"','');foreach($rows as $r)fputcsv($f,array_merge(array_values($r),['USD']),',','"','');rewind($f);$csv=stream_get_contents($f);fclose($f);return [200,['csv'=>$csv,'sha256'=>hash('sha256',$csv),'entry_count'=>count($rows)]];
 }
}
