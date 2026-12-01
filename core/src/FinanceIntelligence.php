<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/FinanceLedger.php';
require_once __DIR__.'/FinanceAnalytics.php';
final class FinanceIntelligence {
 private FinanceLedger $l;
 private Auth $auth;
 public function __construct(private PDO $p){$this->l=new FinanceLedger($p);$this->auth=new Auth($p);}
 private function scope(int $owner):bool{$v=$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();return $v!==false&&(int)$v===$owner;}
 private function invoiceSource(int $owner,int $job,?int $property,?int $quote,int $amount):?array{
  $r=$this->l->q('SELECT j.id,j.client_id,j.estimate_id,j.status,e.total_cents,e.status AS estimate_status,a.team_id FROM core.jobs j LEFT JOIN core.estimates e ON e.id=j.estimate_id LEFT JOIN core.job_assignments a ON a.job_id=j.id WHERE j.id=?',[$job])->fetch();
  if(!$r||$r['status']!=='completed')return null;
  $client=(int)$r['client_id'];$team=$r['team_id']===null?null:(int)$r['team_id'];
  $quality=$this->l->q('SELECT id,property_id,property_revision,team_id FROM core.quality_inspections WHERE owner_id=? AND job_id=?',[$owner,$job])->fetch();
  if($quality&&$property!==null&&(int)$quality['property_id']!==$property)return null;
  if($quality&&$property===null)$property=(int)$quality['property_id'];
  if($property!==null){
   $this->l->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['home-dna:'.$property]);
   if(!$this->l->q('SELECT 1 FROM core.home_properties WHERE id=? AND owner_id=? AND client_id=?',[$property,$owner,$client])->fetchColumn())return null;
  }
  $snapshot=['source'=>'manual_synthetic','estimate_id'=>$r['estimate_id']===null?null:(int)$r['estimate_id'],'estimated_cost_cents'=>null,'estimated_profit_cents'=>null,'quality_inspection_id'=>$quality?(int)$quality['id']:null,'quality_property_revision'=>$quality?(int)$quality['property_revision']:null,'professional_event_count'=>0,'booking_proposal_count'=>0];
  if($quote!==null){
   if($property===null)return null;
   $q=$this->l->q("SELECT q.result,q.policy_version,q.property_revision,q.decision FROM core.smart_quotes q JOIN core.portal_publications p ON p.quote_id=q.id AND p.owner_id=q.owner_id WHERE q.id=? AND q.owner_id=? AND q.property_id=? AND p.client_id=? AND EXISTS(SELECT 1 FROM core.portal_requests x WHERE x.owner_id=q.owner_id AND x.client_id=p.client_id AND x.kind='quote_approval' AND x.target_id=q.id)",[$quote,$owner,$property,$client])->fetch();
   if(!$q||$q['decision']!=='eligible_for_review')return null;
   $v=json_decode($q['result'],true,16,JSON_THROW_ON_ERROR);if(($v['proposed_price_cents']??null)!==$amount)return null;
   $snapshot['source']='explicit_published_quote_with_customer_request';$snapshot['estimated_cost_cents']=$v['total_cost_cents'];$snapshot['estimated_profit_cents']=$v['profit_cents'];$snapshot['quote_policy_version']=(int)$q['policy_version'];$snapshot['quote_property_revision']=(int)$q['property_revision'];
   $snapshot['booking_proposal_count']=(int)$this->l->q("SELECT count(*) FROM core.booking_series b LEFT JOIN core.booking_cancellations c ON c.series_id=b.id WHERE b.owner_id=? AND b.quote_id=? AND c.series_id IS NULL",[$owner,$quote])->fetchColumn();
  }elseif($r['estimate_id']!==null){
   if($r['estimate_status']!=='accepted'||(int)$r['total_cents']!==$amount)return null;
   $snapshot['source']='accepted_legacy_estimate';
  }
  $snapshot['professional_event_count']=(int)$this->l->q('SELECT count(*) FROM core.professional_events WHERE owner_id=? AND job_id=?',[$owner,$job])->fetchColumn();
  return ['client'=>$client,'property'=>$property,'team'=>$team,'snapshot'=>$snapshot];
 }
 private function issue(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','kind','job_id','property_id','quote_id','category','amount_cents','issued_on','due_on']);
  $key=FinanceLedger::key($a['request_key']);$kind=$a['kind'];$category=$a['category'];
  if(!in_array($kind,['invoice','bill'],true)||!is_string($category)||($kind==='invoice'?$category!=='service':!in_array($category,FinanceLedger::EXPENSES,true)))throw new InvalidArgumentException();
  $job=$a['job_id']===null?null:FinanceLedger::id($a['job_id']);$property=$a['property_id']===null?null:FinanceLedger::id($a['property_id']);$quote=$a['quote_id']===null?null:FinanceLedger::id($a['quote_id']);$amount=FinanceLedger::cents($a['amount_cents']);$on=FinanceLedger::date($a['issued_on']);$due=FinanceLedger::date($a['due_on'],true);if($due<$on||$due>FinanceLedger::shift($on,366))throw new InvalidArgumentException();
  if($kind==='invoice'&&$job===null||$kind==='bill'&&($property!==null||$quote!==null))throw new InvalidArgumentException();
  $hash=FinanceLedger::hash('issue',$a);if($old=$this->l->replay($owner,$key,$hash))return $old;
  if($kind==='invoice'){
   if($this->l->q("SELECT 1 FROM core.finance_documents WHERE owner_id=? AND job_id=? AND kind='invoice'",[$owner,$job])->fetchColumn())return FinanceLedger::fail(409);
   $source=$this->invoiceSource($owner,$job,$property,$quote,$amount);if(!$source)return FinanceLedger::fail(409);
  }else{
   $source=['client'=>null,'property'=>null,'team'=>null,'snapshot'=>['source'=>'manual_synthetic_cost']];
   if($job!==null){
    $d=$this->l->q("SELECT * FROM core.finance_documents WHERE owner_id=? AND job_id=? AND kind='invoice'",[$owner,$job])->fetch();
    if(!$d||$this->l->voided($d))return FinanceLedger::fail(409);
    $source=['client'=>(int)$d['client_id'],'property'=>$d['property_id']===null?null:(int)$d['property_id'],'team'=>$d['team_id']===null?null:(int)$d['team_id'],'snapshot'=>['source'=>'manual_synthetic_job_cost','invoice_id'=>(int)$d['id']]];
   }
  }
  $id=(int)$this->l->q('INSERT INTO core.finance_documents(owner_id,kind,job_id,client_id,property_id,team_id,quote_id,category,amount_cents,issued_on,due_on,source_snapshot) VALUES (?,?,?,?,?,?,?,?,?,?,?,CAST(? AS jsonb)) RETURNING id',[$owner,$kind,$job,$source['client'],$source['property'],$source['team'],$quote,$category,$amount,$on,$due,json_encode($source['snapshot'],JSON_THROW_ON_ERROR)])->fetchColumn();
  return $this->l->post($owner,$id,$key,$hash,$kind,$kind==='invoice'?'receivable':$category,$kind==='invoice'?'revenue':'payable',$amount,$on);
 }
 private function settle(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','document_id','amount_cents','effective_on','cash_reference']);$key=FinanceLedger::key($a['request_key']);$id=FinanceLedger::id($a['document_id']);$amt=FinanceLedger::cents($a['amount_cents']);$on=FinanceLedger::date($a['effective_on']);$ref=FinanceLedger::ref($a['cash_reference']);$hash=FinanceLedger::hash('settle',$a);if($old=$this->l->replay($owner,$key,$hash))return $old;
  $d=$this->l->document($owner,$id);if(!$d)return FinanceLedger::fail(404);
  if($on<$this->l->lastDate($d)||$this->l->voided($d)||$amt>$this->l->outstanding($d))return FinanceLedger::fail(409);
  return $this->l->post($owner,$id,$key,$hash,$d['kind']==='invoice'?'receipt':'payment',$d['kind']==='invoice'?'cash':'payable',$d['kind']==='invoice'?'receivable':'cash',$amt,$on,$ref);
 }
 private function capital(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','amount_cents','effective_on','cash_reference']);$key=FinanceLedger::key($a['request_key']);$amt=FinanceLedger::cents($a['amount_cents']);$on=FinanceLedger::date($a['effective_on']);$ref=FinanceLedger::ref($a['cash_reference']);$hash=FinanceLedger::hash('capital',$a);if($old=$this->l->replay($owner,$key,$hash))return $old;
  return $this->l->post($owner,null,$key,$hash,'capital','cash','equity',$amt,$on,$ref);
 }
 private function reversal(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','entry_id','effective_on','cash_reference','reason','confirmed']);$key=FinanceLedger::key($a['request_key']);$id=FinanceLedger::id($a['entry_id']);$on=FinanceLedger::date($a['effective_on']);$reason=$a['reason'];if($a['confirmed']!==true||!in_array($reason,['duplicate','incorrect_amount','cancelled','refund','other'],true))throw new InvalidArgumentException();
  $ref=$a['cash_reference']===null?null:FinanceLedger::ref($a['cash_reference']);$hash=FinanceLedger::hash('reverse',$a);if($old=$this->l->replay($owner,$key,$hash))return $old;
  $e=$this->l->entry($owner,$id);if(!$e)return FinanceLedger::fail(404);
  if($e['kind']==='reversal'||$on<$e['effective_on']||($e['cash_reference']!==null)!==($ref!==null)||$this->l->q('SELECT 1 FROM core.finance_entries WHERE reversal_of=?',[$id])->fetchColumn())return FinanceLedger::fail(409);
  $doc=$e['document_id']===null?null:$this->l->document($owner,(int)$e['document_id']);
  if($doc){if($this->l->voided($doc)||$on<$this->l->lastDate($doc))return FinanceLedger::fail(409);
   if(in_array($e['kind'],['invoice','bill'],true)&&$this->l->outstanding($doc)!==(int)$doc['amount_cents'])return FinanceLedger::fail(409);
   if($e['kind']==='invoice'&&$this->l->q("SELECT 1 FROM core.finance_documents b WHERE b.owner_id=? AND b.job_id=? AND b.kind='bill' AND NOT EXISTS(SELECT 1 FROM core.finance_entries i JOIN core.finance_entries r ON r.reversal_of=i.id WHERE i.document_id=b.id AND i.kind='bill')",[$owner,$doc['job_id']])->fetchColumn())return FinanceLedger::fail(409);
  }
  return $this->l->post($owner,$doc?(int)$doc['id']:null,$key,$hash,'reversal',$e['credit'],$e['debit'],(int)$e['amount_cents'],$on,$ref,$id,$reason);
 }
 private function reconcile(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','entry_id','statement_reference','statement_on','signed_cents']);$key=FinanceLedger::key($a['request_key']);$id=FinanceLedger::id($a['entry_id']);$ref=FinanceLedger::ref($a['statement_reference']);$on=FinanceLedger::date($a['statement_on']);$amt=$a['signed_cents'];if(!is_int($amt)||$amt===0||abs($amt)>1000000000)throw new InvalidArgumentException();
  $hash=FinanceLedger::hash('reconcile',$a);if($old=$this->l->replay($owner,$key,$hash,true))return $old;
  $e=$this->l->entry($owner,$id);if(!$e)return FinanceLedger::fail(404);
  if($e['cash_reference']===null||$on<$e['effective_on']||$amt!==($e['debit']==='cash'?(int)$e['amount_cents']:-(int)$e['amount_cents']))return FinanceLedger::fail(409);
  $id=(int)$this->l->q('INSERT INTO core.finance_reconciliations(owner_id,entry_id,request_key,payload_hash,statement_reference,statement_on,signed_cents) VALUES (?,?,?,?,?,?,?) RETURNING id',[$owner,$id,$key,$hash,$ref,$on,$amt])->fetchColumn();return [201,['reconciliation_id'=>$id]];
 }
 private function list(int $owner,array $a):array{
  FinanceLedger::exact($a,['kind','after_id','limit']);$kind=$a['kind'];$after=$a['after_id'];$limit=$a['limit'];if(!in_array($kind,['invoice','bill','entries'],true)||!is_int($after)||$after<0||$after>9007199254740991||!is_int($limit)||$limit<1||$limit>50)throw new InvalidArgumentException();
  if($kind==='entries'){$rows=$this->l->q('SELECT e.*,r.id AS reconciliation_id FROM core.finance_entries e LEFT JOIN core.finance_reconciliations r ON r.entry_id=e.id WHERE e.owner_id=? AND e.id>? ORDER BY e.id LIMIT '.($limit+1),[$owner,$after])->fetchAll();$view=fn($e)=>$this->l->entryView($e)+['reconciled'=>$e['reconciliation_id']!==null];}
  else{$rows=$this->l->q('SELECT * FROM core.finance_documents WHERE owner_id=? AND kind=? AND id>? ORDER BY id LIMIT '.($limit+1),[$owner,$kind,$after])->fetchAll();$view=fn($e)=>$this->l->docView($e,FinanceLedger::today());}
  $more=count($rows)>$limit;if($more)array_pop($rows);$items=array_map($view,$rows);return [200,['items'=>$items,'has_more'=>$more,'next_after_id'=>$items?(int)end($items)['id']:$after,'synthetic'=>true,'currency'=>'USD']];
 }
 private function get(int $owner,array $a):array{
  FinanceLedger::exact($a,['document_id']);$id=FinanceLedger::id($a['document_id']);$d=$this->l->document($owner,$id);if(!$d)return FinanceLedger::fail(404);
  $rows=$this->l->q('SELECT * FROM core.finance_entries WHERE owner_id=? AND document_id=? ORDER BY id LIMIT 501',[$owner,$id])->fetchAll();if(count($rows)>500)return FinanceLedger::fail(503);
  return [200,$this->l->docView($d,FinanceLedger::today())+['entries'=>array_map(fn($e)=>$this->l->entryView($e),$rows),'synthetic'=>true]];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/admin/finance/(issue|settle|capital|reverse|reconcile|list|get|report|export)$~D',$path,$m))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);
  if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  $action=$m[1];return Database::transaction($this->p,function()use($authorization,$action,$a){
   $this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('finance-intelligence:v1',0))");$this->l->q('SELECT pg_advisory_xact_lock(881208)');$this->l->q('SELECT pg_advisory_xact_lock(881209)');
   $actor=$this->auth->actor($authorization);if(!$actor)return FinanceLedger::fail(401);$owner=(int)$actor['id'];if($actor['role']!=='owner'||!$this->scope($owner))return FinanceLedger::fail(403);
   $analytics=new FinanceAnalytics($this->l);
   $r=match($action){'issue'=>$this->issue($owner,$a),'settle'=>$this->settle($owner,$a),'capital'=>$this->capital($owner,$a),'reverse'=>$this->reversal($owner,$a),'reconcile'=>$this->reconcile($owner,$a),'list'=>$this->list($owner,$a),'get'=>$this->get($owner,$a),'report'=>$analytics->report($owner,$a),'export'=>$analytics->export($owner,$a)};
   if($r[0]===201||($action==='export'&&$r[0]===200))$this->auth->audit($owner,$action,'finance_ledger',$r[1]['entry_id']??$r[1]['reconciliation_id']??null,'success');
   if($r[0]===201||($r[0]===200&&in_array($action,['issue','settle','capital','reverse','reconcile'],true)))$r[1]+=['synthetic'=>true,'currency'=>'USD','payment_authorized'=>false];
   return $r;
  });
 }
}
