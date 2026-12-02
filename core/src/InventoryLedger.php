<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class InventoryLedger {
 public const TABLES=['products','locations','suppliers','orders','order_events','lots','requests','request_events','moves'];
 public function __construct(private PDO $p){}
 public function q(string $sql,array $a=[]):\PDOStatement{$s=$this->p->prepare($sql);$s->execute($a);return $s;}
 public static function exact(array $a,array $keys):void{FinanceLedger::exact($a,$keys);}
 public static function id(mixed $v):int{return FinanceLedger::id($v);}
 public static function opt(mixed $v):?int{return $v===null?null:self::id($v);}
 public static function number(mixed $v,int $min=1,int $max=100000000):int{if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;}
 public static function choice(mixed $v,array $allowed):string{if(!is_string($v)||!in_array($v,$allowed,true))throw new InvalidArgumentException();return $v;}
 public static function label(mixed $v):string{if(!is_string($v)||strlen($v)>80||trim($v)===''||preg_match('/[\x00-\x1f\x7f]/',$v))throw new InvalidArgumentException();return trim($v);}
 public static function code(mixed $v,string $pattern):string{if(!is_string($v)||!preg_match($pattern,$v))throw new InvalidArgumentException();return $v;}
 public static function date(mixed $v,bool $future=false):string{return FinanceLedger::date($v,$future);}
 public static function today():string{return FinanceLedger::today();}
 public static function fail(int $n):array{return FinanceLedger::fail($n);}
 public function row(string $table,int $owner,int $id):?array{if(!in_array($table,self::TABLES,true))throw new InvalidArgumentException();$r=$this->q("SELECT * FROM core.inventory_$table WHERE owner_id=? AND id=?",[$owner,$id])->fetch();return $r?:null;}
 public function replay(string $table,int $owner,string $key,string $hash,?int $account=null):?array{
  if(!in_array($table,self::TABLES,true)||$table==='lots')throw new InvalidArgumentException();
  $sql="SELECT id,payload_hash FROM core.inventory_$table WHERE owner_id=? AND request_key=?";$args=[$owner,$key];if($account!==null){$sql.=' AND account_id=?';$args[]=$account;}
  $r=$this->q($sql,$args)->fetch();if(!$r)return null;
  return hash_equals(trim($r['payload_hash']),$hash)?[200,['id'=>(int)$r['id']]]:self::fail(409);
 }
 public function insert(string $table,array $a):int{
  if(!in_array($table,self::TABLES,true))throw new InvalidArgumentException();
  foreach(array_keys($a) as $k)if(!preg_match('/^[a-z_]+$/D',$k))throw new InvalidArgumentException();
  $args=array_map(fn($x)=>is_bool($x)?($x?'true':'false'):$x,array_values($a));
  return (int)$this->q("INSERT INTO core.inventory_$table(".implode(',',array_keys($a)).') VALUES ('.implode(',',array_fill(0,count($a),'?')).') RETURNING id',$args)->fetchColumn();
 }
 public function balance(int $owner,int $lot,int $loc):array{
  $r=$this->q('SELECT COALESCE(SUM(CASE WHEN to_id=? THEN quantity ELSE -quantity END),0) AS qty,COALESCE(SUM(CASE WHEN to_id=? THEN cost_cents ELSE -cost_cents END),0) AS cents FROM core.inventory_moves WHERE owner_id=? AND lot_id=? AND (from_id=? OR to_id=?)',[$loc,$loc,$owner,$lot,$loc,$loc])->fetch();return ['quantity'=>(int)$r['qty'],'cost_cents'=>(int)$r['cents']];
 }
 public function allocate(int $owner,int $lot,int $loc,int $qty):int{
  $b=$this->balance($owner,$lot,$loc);if($b['quantity']<$qty||$b['quantity']===0)throw new InventoryConflict();
  return intdiv($b['cost_cents']*$qty,$b['quantity']);
 }
 public function orderView(array $o):array{
  $r=$this->q("SELECT COALESCE(SUM(m.quantity),0) AS qty,COALESCE(SUM(m.cost_cents),0) AS cents FROM core.inventory_lots l JOIN core.inventory_moves m ON m.lot_id=l.id AND m.kind='receive' WHERE l.order_id=?",[$o['id']])->fetch();
  $events=$this->q('SELECT kind FROM core.inventory_order_events WHERE order_id=?',[$o['id']])->fetchAll(PDO::FETCH_COLUMN);$qty=(int)$r['qty'];$status=in_array('cancel',$events,true)?'cancelled':($qty===(int)$o['quantity']?'received':($qty>0?'partial':(in_array('approve',$events,true)?'approved':'requested')));
  return self::publicRow($o)+['received_qty'=>$qty,'received_cents'=>(int)$r['cents'],'remaining_qty'=>(int)$o['quantity']-$qty,'status'=>$status];
 }
 public static function publicRow(array $r):array{
  unset($r['owner_id'],$r['request_key'],$r['payload_hash'],$r['account_id'],$r['assignment_updated_at'],$r['assignment_id'],$r['schedule_id'],$r['starts_at'],$r['ends_at']);
  foreach($r as $k=>$v)if($v!==null&&($k==='id'||str_ends_with($k,'_id')||str_ends_with($k,'_qty')||str_ends_with($k,'_cents')||str_ends_with($k,'_days')||$k==='quantity'||$k==='property_revision'||$k==='reversal_of'))$r[$k]=(int)$v;
  return $r;
 }
 public function assignment(int $job):?array{
  $r=$this->q("SELECT j.id,j.client_id,j.status,a.id AS assignment_id,a.team_id,a.updated_at AS assignment_updated_at,s.id AS schedule_id,s.starts_at,s.ends_at FROM core.jobs j JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id JOIN core.schedules s ON s.job_id=j.id WHERE j.id=? AND t.active AND j.status IN ('scheduled','active','completed')",[$job])->fetch();return $r?:null;
 }
 public static function fingerprint(array $r):string{return hash('sha256',json_encode([(int)$r['id'],(int)$r['assignment_id'],$r['assignment_updated_at'],(int)$r['schedule_id'],$r['starts_at'],$r['ends_at']],JSON_THROW_ON_ERROR));}
 public function context(int $owner,int $job,?int $property,?int $quote,?int $quality,?int $expectedTeam=null):array{
  $r=$this->assignment($job);if(!$r||($expectedTeam!==null&&(int)$r['team_id']!==$expectedTeam))throw new InventoryConflict();
  if($quality!==null){$q=$this->q('SELECT property_id,property_revision,team_id FROM core.quality_inspections WHERE id=? AND owner_id=? AND job_id=?',[$quality,$owner,$job])->fetch();if(!$q||(int)$q['team_id']!==(int)$r['team_id']||($property!==null&&$property!==(int)$q['property_id']))throw new InventoryConflict();$property=(int)$q['property_id'];}
  $rev=null;
  if($property!==null){$this->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['home-dna:'.$property]);$rev=$this->q('SELECT max(r.revision) FROM core.home_properties p JOIN core.home_revisions r ON r.property_id=p.id WHERE p.id=? AND p.owner_id=? AND p.client_id=?',[$property,$owner,$r['client_id']])->fetchColumn();if($rev===null||$rev===false)throw new InventoryConflict();$rev=(int)$rev;}
  if($quote!==null&&!$this->q('SELECT 1 FROM core.smart_quotes WHERE id=? AND owner_id=? AND property_id=? AND property_revision=?',[$quote,$owner,$property,$rev])->fetchColumn())throw new InventoryConflict();
  return ['job_id'=>$job,'team_id'=>(int)$r['team_id'],'property_id'=>$property,'property_revision'=>$rev,'quote_id'=>$quote,'quality_id'=>$quality];
 }
 public function requestView(array $r):array{$s=$this->q('SELECT kind FROM core.inventory_request_events WHERE request_id=?',[$r['id']])->fetchColumn();return self::publicRow($r)+['status'=>$s===false?'pending':($s==='approve'?'approved':'rejected')];}
 public function post(int $owner,string $key,string $hash,array $a):int{
  $base=['owner_id'=>$owner,'request_key'=>$key,'payload_hash'=>$hash,'lot_id'=>null,'kind'=>null,'from_id'=>null,'to_id'=>null,'quantity'=>0,'cost_cents'=>0,'effective_on'=>self::today(),'job_id'=>null,'team_id'=>null,'property_id'=>null,'property_revision'=>null,'quote_id'=>null,'quality_id'=>null,'request_id'=>null,'reversal_of'=>null,'reason'=>null,'condition'=>null];
  return $this->insert('moves',array_replace($base,$a));
 }
}
final class InventoryConflict extends \RuntimeException {}
