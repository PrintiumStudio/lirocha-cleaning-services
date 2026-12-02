<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use RuntimeException;
final class RentalFault extends RuntimeException {public function __construct(public readonly int $status){parent::__construct('Rental request unavailable');}}
final class RentalLedger {
 public const TABLES=['properties','property_versions','stays','stay_versions','turnovers','turnover_events','linen_checks'];
 private const COLUMNS=[
  'properties'=>['owner_id','property_id','request_key','payload_hash'],
  'property_versions'=>['owner_id','rental_id','version','home_revision','checkin_minute','checkout_minute','cleaning_minutes','buffer_minutes','linen_required','request_key','payload_hash'],
  'stays'=>['owner_id','rental_id','channel','request_key','payload_hash'],
  'stay_versions'=>['owner_id','rental_id','stay_id','version','status','arrival_at','departure_at','request_key','payload_hash'],
  'turnovers'=>['owner_id','rental_id','stay_id','property_version_id','stay_version_id','next_stay_id','next_version_id','manual_deadline','checkout_at','deadline_at','cleaning_minutes','quote_id','planning','planning_hash','supersedes','request_key','payload_hash'],
  'turnover_events'=>['owner_id','turnover_id','kind','job_id','inspection_id','evidence_hash','request_key','payload_hash'],
  'linen_checks'=>['owner_id','turnover_id','counts','request_key','payload_hash']
 ];
 public function __construct(private PDO $p){}
 public function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 public function lock():void{$this->q("SELECT pg_advisory_xact_lock(hashtextextended('rental-intelligence:v1',0))");}
 public function insert(string $table,array $a):int{
  FinanceLedger::exact($a,self::COLUMNS[$table]??throw new RuntimeException());$cols=array_keys($a);
  return (int)$this->q('INSERT INTO core.rental_'.$table.'('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).') RETURNING id',array_values($a))->fetchColumn();
 }
 public function row(string $table,int $owner,int $id):array{
  if(!in_array($table,self::TABLES,true))throw new RuntimeException();$r=$this->q("SELECT * FROM core.rental_$table WHERE owner_id=? AND id=?",[$owner,$id])->fetch();if(!$r)throw new RentalFault(404);return $r;
 }
 public function replay(string $table,int $owner,array $key):?array{
  if(!in_array($table,self::TABLES,true))throw new RuntimeException();$r=$this->q("SELECT * FROM core.rental_$table WHERE owner_id=? AND request_key=?",[$owner,$key['request_key']])->fetch();
  if(!$r)return null;if(!hash_equals(trim($r['payload_hash']),$key['payload_hash']))throw new RentalFault(409);return $r;
 }
 public function property(int $owner,int $id):array{
  $p=$this->row('properties',$owner,$id);$v=$this->q('SELECT * FROM core.rental_property_versions WHERE owner_id=? AND rental_id=? ORDER BY version DESC LIMIT 1',[$owner,$id])->fetch();if(!$v)throw new RentalFault(409);
  $home=$this->q('SELECT max(revision) FROM core.home_revisions WHERE property_id=?',[(int)$p['property_id']])->fetchColumn();
  $out=['id'=>$id,'property_id'=>(int)$p['property_id'],'version_id'=>(int)$v['id'],'current_home_revision'=>(int)$home,'home_current'=>(int)$home===(int)$v['home_revision']];
  foreach(['version','home_revision','checkin_minute','checkout_minute','cleaning_minutes','buffer_minutes'] as $k)$out[$k]=(int)$v[$k];
  $out['linen_required']=json_decode($v['linen_required'],true,8,JSON_THROW_ON_ERROR);return $out;
 }
 public function stay(int $owner,int $id):array{
  $r=$this->row('stays',$owner,$id);$v=$this->q('SELECT * FROM core.rental_stay_versions WHERE owner_id=? AND stay_id=? ORDER BY version DESC LIMIT 1',[$owner,$id])->fetch();if(!$v)throw new RentalFault(409);
  return ['id'=>$id,'rental_id'=>(int)$r['rental_id'],'channel'=>$r['channel'],'version_id'=>(int)$v['id'],'version'=>(int)$v['version'],'status'=>$v['status'],'arrival_at'=>RentalPolicy::dbstamp($v['arrival_at']),'departure_at'=>RentalPolicy::dbstamp($v['departure_at']),'arrival_local'=>RentalPolicy::wall($v['arrival_at']),'departure_local'=>RentalPolicy::wall($v['departure_at']),'external_confirmation_verified'=>false];
 }
 public function next(int $owner,array $s):?array{
  $r=$this->q("SELECT latest.stay_id FROM core.rental_stays rs CROSS JOIN LATERAL (SELECT * FROM core.rental_stay_versions WHERE stay_id=rs.id ORDER BY version DESC LIMIT 1) latest WHERE rs.owner_id=? AND rs.rental_id=? AND rs.id<>? AND latest.status='confirmed' AND latest.arrival_at>=CAST(? AS timestamptz) ORDER BY latest.arrival_at,latest.id LIMIT 1",[$owner,$s['rental_id'],$s['id'],$s['departure_at']])->fetchColumn();
  return $r===false?null:$this->stay($owner,(int)$r);
 }
 public function latestTurnover(int $owner,int $stay):?int{
  $id=$this->q('SELECT id FROM core.rental_turnovers WHERE owner_id=? AND stay_id=? ORDER BY id DESC LIMIT 1',[$owner,$stay])->fetchColumn();return $id===false?null:(int)$id;
 }
 public function event(int $owner,int $id,?string $kind=null):?array{
  $sql='SELECT * FROM core.rental_turnover_events WHERE owner_id=? AND turnover_id=?';$a=[$owner,$id];if($kind!==null){$sql.=' AND kind=?';$a[]=$kind;}return $this->q($sql.' ORDER BY id DESC LIMIT 1',$a)->fetch()?:null;
 }
 public function linen(int $owner,int $id):?array{return $this->q('SELECT * FROM core.rental_linen_checks WHERE owner_id=? AND turnover_id=? ORDER BY id DESC LIMIT 1',[$owner,$id])->fetch()?:null;}
 public function page(string $table,int $owner,int $after,int $limit,?int $rental=null):array{
  if(!in_array($table,['properties','stays','turnovers'],true))throw new RuntimeException();$sql="SELECT id FROM core.rental_$table WHERE owner_id=? AND id>?";$a=[$owner,$after];if($table!=='properties'&&$rental!==null){$sql.=' AND rental_id=?';$a[]=$rental;}
  $ids=$this->q($sql.' ORDER BY id LIMIT '.($limit+1),$a)->fetchAll(PDO::FETCH_COLUMN);$more=count($ids)>$limit;if($more)array_pop($ids);
  return ['ids'=>array_map('intval',$ids),'next_after_id'=>$more?(int)end($ids):null];
 }
 public function quote(int $owner,int $id,array $p):array{
  $q=$this->q("SELECT * FROM core.smart_quotes WHERE owner_id=? AND id=?",[$owner,$id])->fetch();if(!$q)throw new RentalFault(404);
  $in=json_decode($q['inputs'],true,16,JSON_THROW_ON_ERROR);$v=json_decode($q['result'],true,16,JSON_THROW_ON_ERROR);
  $latest=(int)$this->q('SELECT max(version) FROM core.profit_policies WHERE owner_id=?',[$owner])->fetchColumn();
  if((int)$q['property_id']!==$p['property_id']||(int)$q['property_revision']!==$p['home_revision']||(int)$q['policy_version']!==$latest||$q['decision']!=='eligible_for_review'||$in['frequency']!=='onetime'||(int)$q['base_pricing_id']!==(int)$this->q("SELECT id FROM core.pricing_versions WHERE version=1 AND status='published'")->fetchColumn())throw new RentalFault(409);
  return ['id'=>$id,'policy_version'=>$latest,'duration_minutes'=>RentalPolicy::number($v['onsite_minutes'],15,720),'price_cents'=>$v['proposed_price_cents'],'cost_cents'=>$v['total_cost_cents']??null,'profit_cents'=>$v['profit_cents'],'margin_bps'=>$v['margin_bps'],'currency'=>'USD','source_hash'=>RentalPolicy::hash([$in,$v])];
 }
 public function planCurrent(int $owner,array $t):bool{
  try{
   $p=$this->property($owner,(int)$t['rental_id']);$s=$this->stay($owner,(int)$t['stay_id']);$n=$this->next($owner,$s);
   if(!$p['home_current']||$p['version_id']!==(int)$t['property_version_id']||$s['status']!=='confirmed'||$s['version_id']!==(int)$t['stay_version_id']||($n['version_id']??null)!==($t['next_version_id']===null?null:(int)$t['next_version_id'])||$this->latestTurnover($owner,$s['id'])!==(int)$t['id'])return false;
   if($t['quote_id']!==null)$this->quote($owner,(int)$t['quote_id'],$p);
   return ($this->event($owner,(int)$t['id'])['kind']??null)!=='cancel';
  }catch(RentalFault){return false;}
 }
 public function service(int $owner,array $t,int $job,int $inspection):?array{
  $r=$this->q("SELECT j.id AS job_id,j.status,j.client_id,i.id AS inspection_id,i.property_id,i.property_revision,i.team_id,i.assignment_id,i.assignment_updated_at,i.schedule_id,i.starts_at,i.ends_at FROM core.quality_inspections i JOIN core.jobs j ON j.id=i.job_id JOIN core.schedules sc ON sc.id=i.schedule_id AND sc.job_id=j.id JOIN core.job_assignments a ON a.id=i.assignment_id AND a.job_id=j.id JOIN core.team_members tm ON tm.id=a.team_id AND tm.active JOIN core.rental_properties rp ON rp.id=? AND rp.property_id=i.property_id AND rp.owner_id=i.owner_id JOIN core.rental_property_versions pv ON pv.id=? AND pv.home_revision=i.property_revision JOIN core.home_properties hp ON hp.id=rp.property_id AND hp.client_id=j.client_id WHERE i.id=? AND i.owner_id=? AND j.id=? AND i.client_id=j.client_id AND j.status IN ('scheduled','active','completed') AND i.team_id=a.team_id AND i.assignment_updated_at=a.updated_at AND i.starts_at=sc.starts_at AND i.ends_at=sc.ends_at AND sc.starts_at>=CAST(? AS timestamptz) AND sc.ends_at<=CAST(? AS timestamptz) AND sc.ends_at-sc.starts_at>=make_interval(mins=>CAST(? AS integer))",[(int)$t['rental_id'],(int)$t['property_version_id'],$inspection,$owner,$job,$t['checkout_at'],$t['deadline_at'],(int)$t['cleaning_minutes']])->fetch();
  if(!$r)return null;
  $r['quality_revision']=(int)$this->q("SELECT coalesce(max(id),0) FROM core.quality_events WHERE inspection_id=? AND kind IN ('assess','verify','finalize','reopen','claim')",[$inspection])->fetchColumn();
  return $r;
 }
}
