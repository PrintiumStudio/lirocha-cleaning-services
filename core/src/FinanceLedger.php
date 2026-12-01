<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use DateTimeImmutable;
use DateTimeZone;
final class FinanceLedger {
 public const EXPENSES=['labor','materials','travel','overhead','rework','fees','other'];
 public const ACCOUNTS=['cash','receivable','payable','equity','revenue','labor','materials','travel','overhead','rework','fees','other'];
 public function __construct(private PDO $p){}
 public function q(string $sql,array $args=[]):\PDOStatement{$s=$this->p->prepare($sql);$s->execute($args);return $s;}
 public static function exact(array $a,array $keys):void{if(array_diff(array_keys($a),$keys)||array_diff($keys,array_keys($a)))throw new InvalidArgumentException();}
 public static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>9007199254740991)throw new InvalidArgumentException();return $v;}
 public static function cents(mixed $v):int{if(!is_int($v)||$v<1||$v>1000000000)throw new InvalidArgumentException();return $v;}
 public static function key(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v))throw new InvalidArgumentException();return $v;}
 public static function ref(mixed $v):string{if(!is_string($v)||!preg_match('/^SYN-[A-Z0-9][A-Z0-9-]{0,43}$/D',$v))throw new InvalidArgumentException();return $v;}
 public static function today():string{return (new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->format('Y-m-d');}
 public static function date(mixed $v,bool $future=false):string{
  if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new InvalidArgumentException();
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('America/New_York'));
  if(!$d||$d->format('Y-m-d')!==$v||$v<'2020-01-01'||$v>($future?self::shift(self::today(),366):self::today()))throw new InvalidArgumentException();return $v;
 }
 public static function shift(string $d,int $days):string{return (new DateTimeImmutable($d,new DateTimeZone('America/New_York')))->modify(($days>=0?'+':'').$days.' days')->format('Y-m-d');}
 public static function hash(string $action,array $a):string{ksort($a);return hash('sha256',json_encode([$action,$a],JSON_THROW_ON_ERROR));}
 public static function fail(int $c):array{return [$c,['error'=>match($c){401=>'Authentication required',403=>'Forbidden',404=>'Not found',409=>'Conflict',503=>'Report limit exceeded',default=>'Invalid request'}]];}
 public function entry(int $owner,int $id):?array{$r=$this->q('SELECT * FROM core.finance_entries WHERE owner_id=? AND id=?',[$owner,$id])->fetch();return $r?:null;}
 public function document(int $owner,int $id):?array{$r=$this->q('SELECT * FROM core.finance_documents WHERE owner_id=? AND id=?',[$owner,$id])->fetch();return $r?:null;}
 public function replay(int $owner,string $key,string $hash,bool $match=false):?array{
  $table=$match?'finance_reconciliations':'finance_entries';
  $r=$this->q("SELECT * FROM core.$table WHERE owner_id=? AND request_key=?",[$owner,$key])->fetch();
  if(!$r)return null;if(!hash_equals(trim($r['payload_hash']),$hash))return self::fail(409);
  return [200,$match?['reconciliation_id'=>(int)$r['id']]:['entry_id'=>(int)$r['id'],'document_id'=>$r['document_id']===null?null:(int)$r['document_id']]];
 }
 public function post(int $owner,?int $doc,string $key,string $hash,string $kind,string $debit,string $credit,int $amount,string $date,?string $ref=null,?int $reverse=null,?string $reason=null):array{
  $id=(int)$this->q('INSERT INTO core.finance_entries(owner_id,document_id,request_key,payload_hash,kind,debit,credit,amount_cents,effective_on,cash_reference,reversal_of,reason) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id',[$owner,$doc,$key,$hash,$kind,$debit,$credit,$amount,$date,$ref,$reverse,$reason])->fetchColumn();
  return [201,['entry_id'=>$id,'document_id'=>$doc]];
 }
 public function outstanding(array $doc,?string $asOf=null):int{
  $account=$doc['kind']==='invoice'?'receivable':'payable';$sql='SELECT COALESCE(SUM(CASE WHEN debit=? THEN amount_cents WHEN credit=? THEN -amount_cents ELSE 0 END),0) FROM core.finance_entries WHERE owner_id=? AND document_id=?';$args=[$account,$account,$doc['owner_id'],$doc['id']];
  if($asOf!==null){$sql.=' AND effective_on<=?';$args[]=$asOf;}
  $v=(int)$this->q($sql,$args)->fetchColumn();return $doc['kind']==='invoice'?$v:-$v;
 }
 public function voided(array $doc,?string $asOf=null):bool{
  $sql="SELECT 1 FROM core.finance_entries r JOIN core.finance_entries e ON e.id=r.reversal_of WHERE e.document_id=? AND e.owner_id=? AND e.kind IN ('invoice','bill')";$args=[$doc['id'],$doc['owner_id']];if($asOf!==null){$sql.=' AND r.effective_on<=?';$args[]=$asOf;}return $this->q($sql,$args)->fetchColumn()!==false;
 }
 public function lastDate(array $doc):string{return (string)$this->q('SELECT max(effective_on) FROM core.finance_entries WHERE document_id=? AND owner_id=?',[$doc['id'],$doc['owner_id']])->fetchColumn();}
 public function docView(array $d,string $today):array{
  $due=$this->outstanding($d,$today);$void=$this->voided($d,$today);
  $v=[];foreach(['id','job_id','client_id','property_id','team_id','quote_id','amount_cents'] as $k)$v[$k]=$d[$k]===null?null:(int)$d[$k];
  foreach(['kind','category','issued_on','due_on','currency'] as $k)$v[$k]=$d[$k];
  return $v+['outstanding_cents'=>$due,'status'=>$void?'void':($due===0?'settled':($due<(int)$d['amount_cents']?'partial':'open')),'overdue'=>$due>0&&$d['due_on']<$today,'source'=>json_decode($d['source_snapshot'],true,16,JSON_THROW_ON_ERROR)];
 }
 public function entryView(array $e):array{
  $v=[];foreach(['id','document_id','amount_cents','reversal_of'] as $k)$v[$k]=$e[$k]===null?null:(int)$e[$k];
  foreach(['kind','debit','credit','effective_on','cash_reference','reason'] as $k)$v[$k]=$e[$k];return $v;
 }
}
