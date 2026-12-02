<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/FinanceLedger.php';
require_once __DIR__.'/InventoryLedger.php';
require_once __DIR__.'/SupplyPlanning.php';

final class InventoryIntelligence {
 private InventoryLedger $l;
 private Auth $auth;
 public function __construct(private PDO $p){$this->l=new InventoryLedger($p);$this->auth=new Auth($p);}
 private function scope(int $owner):bool{return (int)$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()===$owner;}
 private function professional(string $authorization):?array{
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return null;
  $r=$this->l->q("SELECT a.id,a.owner_id,a.team_id FROM core.professional_sessions s JOIN core.professional_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id JOIN core.team_members t ON t.id=a.team_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND t.active AND NOT EXISTS(SELECT 1 FROM core.professional_revocations x WHERE x.account_id=a.id)",[hash('sha256','professional-session:'.$m[1])])->fetch();return $r?:null;
 }
 private function must(string $table,int $owner,int $id):array{$r=$this->l->row($table,$owner,$id);if(!$r)throw new InventoryConflict();return $r;}
 private function key(string $action,array $a):array{return [FinanceLedger::key($a['request_key']??null),FinanceLedger::hash($action,$a)];}
 private function result(int $id):array{return [201,['id'=>$id]];}
 private function catalog(int $owner,string $action,array $a):array{
  [$key,$hash]=$this->key($action,$a);$table=match($action){'product'=>'products','location'=>'locations','supplier'=>'suppliers'};
  if($old=$this->l->replay($table,$owner,$key,$hash))return $old;
  if($action==='product'){
   InventoryLedger::exact($a,['request_key','sku','label','kind','category','unit','hazard','contains_bleach','sds_ref','min_qty','max_qty','lead_days','safety_days']);
   $kind=InventoryLedger::choice($a['kind'],['consumable','equipment']);$cat=InventoryLedger::choice($a['category'],['chemical','ppe','cloth','paper','equipment','other']);
   $unit=InventoryLedger::choice($a['unit'],['ml','g','each']);$hazard=InventoryLedger::choice($a['hazard'],['none','irritant','corrosive','flammable','other']);
   if(!is_bool($a['contains_bleach']))throw new InvalidArgumentException();
   $sds=$a['sds_ref']===null?null:InventoryLedger::code($a['sds_ref'],'/^SYN-[A-Z0-9][A-Z0-9-]{0,63}$/D');
   $min=InventoryLedger::number($a['min_qty'],0);$max=InventoryLedger::number($a['max_qty']);
   if(($kind==='equipment')!==($cat==='equipment')||($kind==='equipment'&&$unit!=='each')||$min>$max||($cat==='chemical'?$sds===null:($sds!==null||$hazard!=='none'||$a['contains_bleach'])))throw new InvalidArgumentException();
   $data=['sku'=>InventoryLedger::code($a['sku'],'/^[A-Z0-9][A-Z0-9-]{0,31}$/D'),'label'=>InventoryLedger::label($a['label']),'kind'=>$kind,'category'=>$cat,'unit'=>$unit,'hazard'=>$hazard,'contains_bleach'=>$a['contains_bleach'],'sds_ref'=>$sds,'min_qty'=>$min,'max_qty'=>$max,'lead_days'=>InventoryLedger::number($a['lead_days'],1,90),'safety_days'=>InventoryLedger::number($a['safety_days'],0,30)];
  }elseif($action==='location'){
   InventoryLedger::exact($a,['request_key','label','kind','team_id','property_id']);$kind=InventoryLedger::choice($a['kind'],['central','vehicle','team','property']);$team=InventoryLedger::opt($a['team_id']);$property=InventoryLedger::opt($a['property_id']);
   if(in_array($kind,['team','vehicle'],true)!==($team!==null)||($kind==='property')!==($property!==null))throw new InvalidArgumentException();
   $data=['label'=>InventoryLedger::label($a['label']),'kind'=>$kind,'team_id'=>$team,'property_id'=>$property];
  }else{
   InventoryLedger::exact($a,['request_key','code','label','lead_days']);
   $data=['code'=>InventoryLedger::code($a['code'],'/^SYN-[A-Z0-9][A-Z0-9-]{0,27}$/D'),'label'=>InventoryLedger::label($a['label']),'lead_days'=>InventoryLedger::number($a['lead_days'],1,90)];
  }
  return $this->result($this->l->insert($table,$data+['owner_id'=>$owner,'request_key'=>$key,'payload_hash'=>$hash]));
 }
 private function order(int $owner,array $a):array{
  InventoryLedger::exact($a,['request_key','supplier_id','product_id','location_id','quantity','total_cents','expected_on','finance_document_id']);
  [$key,$hash]=$this->key('order',$a);if($r=$this->l->replay('orders',$owner,$key,$hash))return $r;
  $supplier=InventoryLedger::id($a['supplier_id']);$product=InventoryLedger::id($a['product_id']);$loc=InventoryLedger::id($a['location_id']);
  $this->must('suppliers',$owner,$supplier);$this->must('products',$owner,$product);$this->must('locations',$owner,$loc);
  $qty=InventoryLedger::number($a['quantity']);$cost=FinanceLedger::cents($a['total_cents']);$date=InventoryLedger::date($a['expected_on'],true);if($date<InventoryLedger::today())throw new InvalidArgumentException();
  return $this->result($this->l->insert('orders',['owner_id'=>$owner,'supplier_id'=>$supplier,'product_id'=>$product,'location_id'=>$loc,'quantity'=>$qty,'total_cents'=>$cost,'expected_on'=>$date,'finance_document_id'=>InventoryLedger::opt($a['finance_document_id']),'request_key'=>$key,'payload_hash'=>$hash]));
 }
 private function orderEvent(int $owner,array $a):array{
  InventoryLedger::exact($a,['request_key','order_id','kind','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  [$key,$hash]=$this->key('order-event',$a);if($r=$this->l->replay('order_events',$owner,$key,$hash))return $r;
  $o=$this->l->orderView($this->must('orders',$owner,InventoryLedger::id($a['order_id'])));$kind=InventoryLedger::choice($a['kind'],['approve','cancel']);
  if($kind==='approve'?$o['status']!=='requested':!in_array($o['status'],['requested','approved','partial'],true))throw new InventoryConflict();
  return $this->result($this->l->insert('order_events',['owner_id'=>$owner,'order_id'=>$o['id'],'kind'=>$kind,'request_key'=>$key,'payload_hash'=>$hash]));
 }
 private function receive(int $owner,string $action,array $a):array{
  $fields=['request_key','code','expires_on','quantity'];
  InventoryLedger::exact($a,array_merge($fields,$action==='receive'?['order_id']:['product_id','location_id','cost_cents','confirmed']));
  [$key,$hash]=$this->key($action,$a);if($r=$this->l->replay('moves',$owner,$key,$hash))return $r;
  $qty=InventoryLedger::number($a['quantity']);$today=InventoryLedger::today();$expires=$a['expires_on']===null?null:InventoryLedger::date($a['expires_on'],true);
  if($expires!==null&&$expires<$today)throw new InventoryConflict();
  $order=null;
  if($action==='receive'){
   $o=$this->l->orderView($this->must('orders',$owner,InventoryLedger::id($a['order_id'])));
   if(!in_array($o['status'],['approved','partial'],true)||$qty>$o['remaining_qty'])throw new InventoryConflict();
   $order=$o['id'];$pid=$o['product_id'];$loc=$o['location_id'];$cost=intdiv($o['total_cents']*($o['received_qty']+$qty),$o['quantity'])-$o['received_cents'];
  }else{
   if($a['confirmed']!==true)throw new InvalidArgumentException();$pid=InventoryLedger::id($a['product_id']);$loc=InventoryLedger::id($a['location_id']);$cost=InventoryLedger::number($a['cost_cents'],0,1000000000);
  }
  $p=$this->must('products',$owner,$pid);$this->must('locations',$owner,$loc);
  if(($p['kind']==='equipment'&&($qty!==1||$expires!==null))||($p['category']==='chemical'&&$expires===null))throw new InvalidArgumentException();
  $lot=$this->l->insert('lots',['owner_id'=>$owner,'product_id'=>$pid,'code'=>FinanceLedger::ref($a['code']),'expires_on'=>$expires,'initial_qty'=>$qty,'initial_cents'=>$cost,'received_on'=>$today,'order_id'=>$order]);
  return $this->result($this->l->post($owner,$key,$hash,['lot_id'=>$lot,'kind'=>$action,'to_id'=>$loc,'quantity'=>$qty,'cost_cents'=>$cost]));
 }
 private function move(int $owner,array $a):array{
  InventoryLedger::exact($a,['request_key','kind','lot_id','from_id','to_id','quantity','job_id','property_id','quote_id','quality_id','reason','condition','confirmed']);
  if($a['confirmed']!==true)throw new InvalidArgumentException();[$key,$hash]=$this->key('move',$a);if($r=$this->l->replay('moves',$owner,$key,$hash))return $r;
  $kind=InventoryLedger::choice($a['kind'],['transfer','consume','waste','condition']);$lot=InventoryLedger::id($a['lot_id']);$from=InventoryLedger::id($a['from_id']);$to=InventoryLedger::opt($a['to_id']);$qty=InventoryLedger::number($a['quantity'],$kind==='condition'?0:1);$job=InventoryLedger::opt($a['job_id']);$property=InventoryLedger::opt($a['property_id']);$quote=InventoryLedger::opt($a['quote_id']);$quality=InventoryLedger::opt($a['quality_id']);
  $this->must('lots',$owner,$lot);$this->must('locations',$owner,$from);if($to!==null)$this->must('locations',$owner,$to);
  if(($kind==='transfer')!==($to!==null)||$from===$to||($kind==='consume')!==($job!==null)||($job===null&&($property!==null||$quote!==null||$quality!==null)))throw new InvalidArgumentException();
  $reason=$a['reason'];$condition=$a['condition'];
  if($kind==='waste')InventoryLedger::choice($reason,['count_adjustment','damaged','expired','lost','other']);
  elseif($kind==='consume'&&$reason!==null)InventoryLedger::choice($reason,['rework']);
  elseif($reason!==null)throw new InvalidArgumentException();
  if($kind==='condition'){InventoryLedger::choice($condition,['ready','maintenance','damaged']);if($qty!==0)throw new InvalidArgumentException();}
  elseif($condition!==null)throw new InvalidArgumentException();
  $ctx=$job===null?[]:$this->l->context($owner,$job,$property,$quote,$quality);
  $cost=$kind==='condition'?0:$this->l->allocate($owner,$lot,$from,$qty);
  return $this->result($this->l->post($owner,$key,$hash,['lot_id'=>$lot,'kind'=>$kind,'from_id'=>$from,'to_id'=>$to,'quantity'=>$qty,'cost_cents'=>$cost,'reason'=>$reason,'condition'=>$condition]+$ctx));
 }
 private function reverse(int $owner,array $a):array{
  InventoryLedger::exact($a,['request_key','move_id','reason','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  [$key,$hash]=$this->key('reverse',$a);if($r=$this->l->replay('moves',$owner,$key,$hash))return $r;
  $old=$this->must('moves',$owner,InventoryLedger::id($a['move_id']));$reason=InventoryLedger::choice($a['reason'],['incorrect','duplicate','other']);
  if(!in_array($old['kind'],['transfer','consume','waste'],true))throw new InventoryConflict();
  $ctx=[];foreach(['job_id','team_id','property_id','property_revision','quote_id','quality_id'] as $k)$ctx[$k]=$old[$k];
  return $this->result($this->l->post($owner,$key,$hash,['lot_id'=>$old['lot_id'],'kind'=>'reverse','from_id'=>$old['to_id'],'to_id'=>$old['from_id'],'quantity'=>$old['quantity'],'cost_cents'=>$old['cost_cents'],'reversal_of'=>$old['id'],'reason'=>$reason]+$ctx));
 }
 private function professionalList(int $owner,int $team,array $a):array{
  InventoryLedger::exact($a,['job_id','assignment_version']);$j=$this->currentJob($team,$a);$job=(int)$j['id'];
  $rows=$this->l->q("SELECT p.id AS product_id,p.label,p.unit,p.kind,p.hazard,p.sds_ref,l.id AS lot_id,l.code,l.expires_on,loc.id AS location_id,loc.label AS location_label,SUM(CASE WHEN m.to_id=loc.id THEN m.quantity ELSE -m.quantity END) AS quantity FROM core.inventory_locations loc JOIN core.inventory_moves m ON (m.from_id=loc.id OR m.to_id=loc.id) JOIN core.inventory_lots l ON l.id=m.lot_id JOIN core.inventory_products p ON p.id=l.product_id WHERE loc.owner_id=? AND loc.team_id=? GROUP BY p.id,l.id,loc.id HAVING SUM(CASE WHEN m.to_id=loc.id THEN m.quantity ELSE -m.quantity END)>0 ORDER BY l.expires_on NULLS LAST,l.id,loc.id LIMIT 101",[$owner,$team])->fetchAll();
  if(count($rows)>100)return InventoryLedger::fail(503);
  $catalog=$this->l->q("SELECT id,label,unit,kind,hazard,sds_ref FROM core.inventory_products WHERE owner_id=? ORDER BY id LIMIT 101",[$owner])->fetchAll();$locations=$this->l->q("SELECT id,label FROM core.inventory_locations WHERE owner_id=? AND team_id=? ORDER BY id LIMIT 51",[$owner,$team])->fetchAll();
  if(count($catalog)>100||count($locations)>50)return InventoryLedger::fail(503);
  $requests=$this->l->q('SELECT * FROM core.inventory_requests WHERE owner_id=? AND team_id=? AND job_id=? AND assignment_id=? AND assignment_updated_at=? AND schedule_id=? AND starts_at=? AND ends_at=? ORDER BY id DESC LIMIT 51',[$owner,$team,$job,$j['assignment_id'],$j['assignment_updated_at'],$j['schedule_id'],$j['starts_at'],$j['ends_at']])->fetchAll();if(count($requests)>50)return InventoryLedger::fail(503);
  return [200,['stock'=>array_map([InventoryLedger::class,'publicRow'],$rows),'products'=>array_map([InventoryLedger::class,'publicRow'],$catalog),'locations'=>array_map([InventoryLedger::class,'publicRow'],$locations),'requests'=>array_map(fn($r)=>$this->l->requestView($r),$requests)]];
 }
 private function currentJob(int $team,array $a):array{
  $job=InventoryLedger::id($a['job_id']);$r=$this->l->assignment($job);$version=$a['assignment_version'];
  if(!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version))throw new InvalidArgumentException();
  if(!$r||(int)$r['team_id']!==$team||!in_array($r['status'],['scheduled','active'],true)||!hash_equals(InventoryLedger::fingerprint($r),$version)||time()<strtotime($r['starts_at'])-3600||time()>strtotime($r['ends_at'])+3600)throw new InventoryConflict();
  return $r;
 }
 private function request(int $owner,int $team,int $account,array $a):array{
  InventoryLedger::exact($a,['request_key','job_id','assignment_version','kind','product_id','location_id','lot_id','quantity']);$j=$this->currentJob($team,$a);
  [$key,$hash]=$this->key('request',$a);if($r=$this->l->replay('requests',$owner,$key,$hash,$account))return $r;
  $kind=InventoryLedger::choice($a['kind'],['supply','consume']);$pid=InventoryLedger::id($a['product_id']);$loc=InventoryLedger::id($a['location_id']);$lot=InventoryLedger::opt($a['lot_id']);$qty=InventoryLedger::number($a['quantity']);
  $p=$this->must('products',$owner,$pid);$location=$this->must('locations',$owner,$loc);
  if((int)$location['team_id']!==$team||($kind==='consume')!==($lot!==null))throw new InventoryConflict();
  if($lot!==null){$l=$this->must('lots',$owner,$lot);if((int)$l['product_id']!==$pid||$p['kind']==='equipment'||($l['expires_on']!==null&&$l['expires_on']<InventoryLedger::today())||$this->l->balance($owner,$lot,$loc)['quantity']<$qty)throw new InventoryConflict();}
  return $this->result($this->l->insert('requests',['owner_id'=>$owner,'account_id'=>$account,'team_id'=>$team,'job_id'=>$j['id'],'assignment_id'=>$j['assignment_id'],'assignment_updated_at'=>$j['assignment_updated_at'],'schedule_id'=>$j['schedule_id'],'starts_at'=>$j['starts_at'],'ends_at'=>$j['ends_at'],'kind'=>$kind,'product_id'=>$pid,'location_id'=>$loc,'lot_id'=>$lot,'quantity'=>$qty,'request_key'=>$key,'payload_hash'=>$hash]));
 }
 private function review(int $owner,array $a):array{
  InventoryLedger::exact($a,['request_key','request_id','kind','property_id','quote_id','quality_id','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  [$key,$hash]=$this->key('review',$a);if($r=$this->l->replay('request_events',$owner,$key,$hash))return $r;
  $req=$this->must('requests',$owner,InventoryLedger::id($a['request_id']));$kind=InventoryLedger::choice($a['kind'],['approve','reject']);
  if($this->l->requestView($req)['status']!=='pending')throw new InventoryConflict();
  $property=InventoryLedger::opt($a['property_id']);$quote=InventoryLedger::opt($a['quote_id']);$quality=InventoryLedger::opt($a['quality_id']);
  if($kind==='approve'){
   $j=$this->l->assignment((int)$req['job_id']);
   if(!$j||(int)$j['team_id']!==(int)$req['team_id']||!hash_equals(InventoryLedger::fingerprint($j),InventoryLedger::fingerprint(['id'=>$req['job_id']]+$req))||$this->l->q('SELECT 1 FROM core.professional_revocations WHERE account_id=?',[$req['account_id']])->fetchColumn())throw new InventoryConflict();
   if($req['kind']==='consume'){
    $ctx=$this->l->context($owner,(int)$req['job_id'],$property,$quote,$quality,(int)$req['team_id']);$qty=(int)$req['quantity'];$cost=$this->l->allocate($owner,(int)$req['lot_id'],(int)$req['location_id'],$qty);
    $this->l->post($owner,$key,$hash,['lot_id'=>$req['lot_id'],'kind'=>'consume','from_id'=>$req['location_id'],'quantity'=>$qty,'cost_cents'=>$cost,'request_id'=>$req['id']]+$ctx);
   }elseif($property!==null||$quote!==null||$quality!==null)throw new InvalidArgumentException();
  }elseif($property!==null||$quote!==null||$quality!==null)throw new InvalidArgumentException();
  return $this->result($this->l->insert('request_events',['owner_id'=>$owner,'request_id'=>$req['id'],'kind'=>$kind,'request_key'=>$key,'payload_hash'=>$hash]));
 }
 private function listing(int $owner,array $a):array{
  InventoryLedger::exact($a,['kind','after_id','limit']);$table=InventoryLedger::choice($a['kind'],InventoryLedger::TABLES);$after=InventoryLedger::number($a['after_id'],0,9007199254740991);$limit=InventoryLedger::number($a['limit'],1,50);
  $rows=$this->l->q("SELECT * FROM core.inventory_$table WHERE owner_id=? AND id>? ORDER BY id LIMIT ".($limit+1),[$owner,$after])->fetchAll();$more=count($rows)>$limit;if($more)array_pop($rows);
  $items=array_map(fn($r)=>match($table){'orders'=>$this->l->orderView($r),'requests'=>$this->l->requestView($r),default=>InventoryLedger::publicRow($r)},$rows);
  return [200,['items'=>$items,'has_more'=>$more,'next_after_id'=>$items?(int)end($items)['id']:$after]];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin|professional-portal)/inventory/([a-z-]+)$~D',$path,$m))return InventoryLedger::fail(404);$admin=$m[1]==='admin';$action=$m[2];
  if(!in_array($action,$admin?['product','location','supplier','order','order-event','opening','receive','move','reverse','review','list','report','export']:['list','request'],true))return InventoryLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return InventoryLedger::fail(400);if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  if(getenv('CORE_LAB')!=='1')return InventoryLedger::fail(503);
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
  try{return Database::transaction($this->p,function()use($admin,$action,$a,$authorization){
   $this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('inventory-supply:v1',0))");$this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('finance-intelligence:v1',0))");$this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('professional-portal:v1',0))");$this->l->q('SELECT pg_advisory_xact_lock(881208)');$this->l->q('SELECT pg_advisory_xact_lock(881209)');
   if(!$admin){$actor=$this->professional($authorization);if(!$actor||!$this->scope((int)$actor['owner_id']))return InventoryLedger::fail(401);$owner=(int)$actor['owner_id'];$team=(int)$actor['team_id'];$r=$action==='list'?$this->professionalList($owner,$team,$a):$this->request($owner,$team,(int)$actor['id'],$a);}
   else{$actor=$this->auth->actor($authorization);if(!$actor)return InventoryLedger::fail(401);$owner=(int)$actor['id'];if($actor['role']!=='owner'||!$this->scope($owner))return InventoryLedger::fail(403);
    $plan=new SupplyPlanning($this->l);
    $r=match($action){'product','location','supplier'=>$this->catalog($owner,$action,$a),'order'=>$this->order($owner,$a),'order-event'=>$this->orderEvent($owner,$a),'opening','receive'=>$this->receive($owner,$action,$a),'move'=>$this->move($owner,$a),'reverse'=>$this->reverse($owner,$a),'review'=>$this->review($owner,$a),'list'=>$this->listing($owner,$a),'report'=>$plan->report($owner,$a),'export'=>$plan->export($owner,$a)};
   }
   if($r[0]===201)$this->auth->audit($owner,$action,'inventory_ledger',$r[1]['id'],'success');
   if(in_array($r[0],[200,201],true))$r[1]+=['synthetic'=>true,'currency'=>'USD','purchase_authorized'=>false,'finance_posted'=>false];
   return $r;
  });}catch(InventoryConflict){return InventoryLedger::fail(409);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return InventoryLedger::fail(409);throw $e;}
 }
}
