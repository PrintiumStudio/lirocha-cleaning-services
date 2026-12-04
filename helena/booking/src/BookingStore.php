<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/SalesBridge.php';
require_once __DIR__.'/BookingPlannerBridge.php';
require_once __DIR__.'/CoverageBridge.php';
require_once __DIR__.'/CalendarPolicy.php';
require_once __DIR__.'/ConflictPolicy.php';
require_once __DIR__.'/RankingPolicy.php';
require_once __DIR__.'/ProposalPolicy.php';
require_once __DIR__.'/ReviewPolicy.php';
require_once __DIR__.'/LifecyclePolicy.php';
require_once __DIR__.'/TurnoverBridge.php';
require_once __DIR__.'/MetricsEngine.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class BookingStore{
 private SalesBridge $sales;
 public function __construct(private readonly PDO $db){BK::policy();$this->sales=new SalesBridge($db);}
 public function q(string $s,array $a=[]):\PDOStatement{$p=$this->db->prepare($s);$p->execute($a);return $p;}
 private function row(string $s,array $a):array{$r=$this->q($s,$a)->fetch(PDO::FETCH_ASSOC);if(!$r)throw new Denied('booking_not_found');return $r;}
 public function tx(Actor $a,callable $fn,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('booking_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771209)');$this->q('SELECT pg_advisory_xact_lock(771210)');$rev=BK::actor($this->db,$a,$active);$r=$fn($rev);$this->db->commit();return $r;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('booking_storage');}
 }
 public function now():string{return $this->q("SELECT to_char(clock_timestamp() AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"')")->fetchColumn();}
 private function req(string $id):array{return $this->row('SELECT * FROM booking.booking_requests WHERE id=?',[$id]);}
 private function prop(string $id):array{return $this->row('SELECT p.*,r.owner_id,r.property_key FROM booking.booking_proposals p JOIN booking.booking_requests r ON r.id=p.request_id WHERE p.id=?',[$id]);}
 private function resource(int $owner,string $id):array{return $this->row('SELECT * FROM booking.booking_resources WHERE id=? AND owner_id=?',[$id,$owner]);}
 private function audit(int $owner,?string $rid,string $event):void{$this->q('INSERT INTO booking.booking_audit(owner_id,request_id,event) VALUES (?,?,?)',[$owner,$rid,$event]);}
 private function authorize(Actor $a,array $q,string $i,array $v):void{
  if($i==='booking.review'){BK::owner($a);$p=$this->prop($v['proposal']);if($q['request']!==$p['request_id'])throw new Denied('booking_not_found');ReviewPolicy::check($a,$p,$v['decision']);return;}
  if($i==='booking.handoff'){if($q['request']!==null){$r=$this->req($q['request']);if((int)$r['owner_id']!==$a->id&&$a->role==='owner')throw new Denied('booking_not_found');if($a->role==='staff')$this->staff($a,$q['request']);}return;}
  if($i==='booking.status'&&$a->role==='staff'){if($q['request']===null||$v['mode']!=='status')throw new Denied('booking_forbidden');$this->staff($a,$q['request']);return;}
  BK::owner($a);
  if(in_array($i,['booking.coverage','booking.availability','booking.turnover'],true)||($i==='booking.status'&&$v['mode']==='metrics')){if($q['request']!==null)throw new Denied('booking_invalid');return;}
  if($q['request']===null)throw new Denied('booking_invalid');
  if($i!=='booking.request'&&(int)$this->req($q['request'])['owner_id']!==$a->id)throw new Denied('booking_not_found');
 }
 private function staff(Actor $a,string $id):void{
  if(!$this->q("SELECT 1 FROM booking.booking_proposals p JOIN booking.booking_resources r ON r.id=p.resource_id WHERE p.request_id=? AND r.staff_id=? AND p.state IN ('proposed','reviewed') AND p.expires_at>clock_timestamp()",[$id,$a->id])->fetchColumn())throw new Denied('booking_not_found');
 }
 private function semantic(Actor $a,array $q,string $i,string $l,array $v,?int $staff):string{return BK::digest([$a->id,$a->role,$q['request'],$i,$l,$v,$staff]);}
 public function admit(Actor $a,array $q,string $i,string $l,array $v,?int $staff,bool $protective):array{
  return $this->tx($a,function(int $rev)use($a,$q,$i,$l,$v,$staff){
   // Check exact replay before state-dependent authorization, but never return stored data.
   $hash=$this->semantic($a,$q,$i,$l,$v,$staff);$old=$this->q("SELECT * FROM booking.booking_routes WHERE id=? AND event='admitted'",[$q['id']])->fetch(PDO::FETCH_ASSOC);
   if($old){if((int)$old['actor_id']!==$a->id||$old['role']!==$a->role||!hash_equals($old['sha256'],$hash))throw new Denied('booking_replay_conflict');return ['replay'=>true,'revision'=>$rev];}
   $this->authorize($a,$q,$i,$v);
   $child=BK::child($q['id'],'foundation');
   if($i==='booking.handoff'){$m=$v['mode'];if($m==='conversation')$child=BK::child($q['id'],'conversation');elseif($m==='advance')$child=BK::child($v['payload']['id'],'conversation');elseif(in_array($m,['chemical','cleaning'],true))$child=$v['payload']['id'];}
   $this->q("INSERT INTO booking.booking_routes(id,request_id,actor_id,role,intent,locale,sha256,event,child_id) VALUES (?,?,?,?,?,?,?,'admitted',?)",[$q['id'],$q['request'],$a->id,$a->role,$i,$l,$hash,$child]);return ['replay'=>false,'revision'=>$rev];
  },!$protective);
 }
 private function terminalRow(array $r,string $event):void{$this->q('INSERT INTO booking.booking_routes(id,request_id,actor_id,role,intent,locale,sha256,event,child_id) VALUES (?,?,?,?,?,?,?,?,?)',[$r['id'],$r['request_id'],$r['actor_id'],$r['role'],$r['intent'],$r['locale'],$r['sha256'],$event,$r['child_id']]);}
 public function terminal(Actor $a,string $id,string $event):void{
  BK::one($event,['complete','pending','denied','unknown']);$this->tx($a,function()use($a,$id,$event){$r=$this->row("SELECT * FROM booking.booking_routes WHERE id=? AND actor_id=? AND role=? AND event='admitted'",[$id,$a->id,$a->role]);if(!$this->q("SELECT 1 FROM booking.booking_routes WHERE id=? AND event<>'admitted'",[$id])->fetchColumn())$this->terminalRow($r,$event);},false);
 }
 public function pending(Actor $a,?string $req,string $id):bool{
  BK::owner($a);return $this->tx($a,fn()=> (bool)$this->q("SELECT 1 FROM booking.booking_routes WHERE id=? AND request_id IS NOT DISTINCT FROM CAST(? AS uuid) AND actor_id=? AND intent='booking.handoff' AND event='pending'",[$id,$req,$a->id])->fetchColumn());
 }
 private function version(string $table,string $where,array $args,int $expected):int{
  BK::one($table,['booking_capacity','booking_coverage','booking_calendar','booking_turnovers']);
  $n=(int)$this->q("SELECT COALESCE(max(version),0) FROM booking.$table WHERE $where",$args)->fetchColumn();if($n!==$expected||$n>=5)throw new Denied('booking_version');return $n+1;
 }
 private function saved(array $row):array{$v=BK::decode($row['payload']);if(!hash_equals($row['sha256'],BK::digest($v)))throw new Denied('booking_integrity');return $v;}
 private function evidenceExpiry(array $r,string $now):int{$e=strtotime($r['expires_at']);if($e<=strtotime($now))throw new Denied('booking_evidence');return $e;}
 private function proof(array $r,string $now):array{
  if(strtotime($r['expires_at'])<=strtotime($now))throw new Denied('booking_expired');
  $p=$this->sales->proof((int)$r['owner_id'],$r['opportunity_id'],$r['sales_proposal_id'],$now);if(!hash_equals($r['sales_sha256'],$p['proof_sha256']))throw new Denied('booking_sales_stale');return $p;
 }
 private function configure(Actor $a,array $v,?int $staff,string $now):array{
  $owner=$a->id;$mode=$v['mode'];
  if($mode==='resource'){
   if((int)$this->q('SELECT count(*) FROM booking.booking_resources WHERE owner_id=?',[$owner])->fetchColumn()>=20)throw new Denied('booking_limit');
   $this->q('INSERT INTO booking.booking_resources(id,owner_id,resource_code,staff_id) VALUES (?,?,?,?)',[$v['resource'],$owner,$v['code'],$staff]);$this->audit($owner,null,'resource');return ['code'=>'configured','data'=>['resource'=>$v['resource']]];
  }
  if($mode==='capacity'){
   $this->resource($owner,$v['resource']);$n=$this->version('booking_capacity','resource_id=?',[$v['resource']],$v['expected']);$this->q("INSERT INTO booking.booking_capacity(resource_id,version,payload,sha256,expires_at) VALUES (?,?,?,?,CAST(? AS timestamptz)+interval '24 hours')",[$v['resource'],$n,BK::json($v['config']),BK::digest($v['config']),$now]);$this->audit($owner,null,'capacity');
  }elseif($mode==='coverage'){
   if($v['resource']!==null)$this->resource($owner,$v['resource']);
   $n=$this->version('booking_coverage','owner_id=? AND resource_id IS NOT DISTINCT FROM CAST(? AS uuid)',[$owner,$v['resource']],$v['expected']);
   $this->q("INSERT INTO booking.booking_coverage(owner_id,resource_id,version,payload,sha256,expires_at) VALUES (?,?,?,?,?,CAST(? AS timestamptz)+interval '24 hours')",[$owner,$v['resource'],$n,BK::json($v['config']),BK::digest($v['config']),$now]);$this->audit($owner,null,'coverage');
  }else{
   $this->resource($owner,$v['resource']);$cal=$v['config'];CalendarPolicy::evidenceTime($cal,$now);
   $n=$this->version('booking_calendar','resource_id=? AND local_date=?',[$v['resource'],$cal['date']],$v['expected']);
   $this->q("INSERT INTO booking.booking_calendar(resource_id,local_date,version,payload,sha256,expires_at) VALUES (?,?,?,?,?,CAST(? AS timestamptz)+interval '15 minutes')",[$v['resource'],$cal['date'],$n,BK::json($cal),BK::digest($cal),$cal['as_of']]);$this->audit($owner,null,'calendar');
  }
  return ['code'=>'configured','data'=>['version'=>$n]];
 }
 private function event(array $p,string $state,bool $initial=false):void{
  if(!$initial)LifecyclePolicy::next($p['state'],$state);
  if((int)$this->q('SELECT count(*) FROM booking.booking_events WHERE request_id=?',[$p['request_id']])->fetchColumn()>=20)throw new Denied('booking_limit');
  $n=(int)$this->q('SELECT COALESCE(max(seq),0)+1 FROM booking.booking_events WHERE proposal_id=?',[$p['id']])->fetchColumn();
  if(!$initial)$this->q('UPDATE booking.booking_proposals SET state=? WHERE id=?',[$state,$p['id']]);
  $this->q('INSERT INTO booking.booking_events(request_id,proposal_id,seq,state) VALUES (?,?,?,?)',[$p['request_id'],$p['id'],$n,$state]);
  $this->audit((int)$p['owner_id'],$p['request_id'],$state);
 }
 private function candidate(array $req,array $proof,array $spec,array $candidate,string $now,?string $exclude):array{
  $owner=(int)$req['owner_id'];$resource=$candidate['resource'];$this->resource($owner,$resource);
  $cap=$this->row('SELECT * FROM booking.booking_capacity WHERE resource_id=? ORDER BY version DESC LIMIT 1',[$resource]);$capacity=CapacityPolicy::validate($this->saved($cap));
  $co=$this->row('SELECT * FROM booking.booking_coverage WHERE owner_id=? AND resource_id IS NULL ORDER BY version DESC LIMIT 1',[$owner]);
  $team=$this->row('SELECT * FROM booking.booking_coverage WHERE owner_id=? AND resource_id=? ORDER BY version DESC LIMIT 1',[$owner,$resource]);
  $expires=min(strtotime($proof['expires_at']),strtotime($req['expires_at']),$this->evidenceExpiry($cap,$now),$this->evidenceExpiry($co,$now),$this->evidenceExpiry($team,$now));
  $route=RouteBridge::units($candidate['route']);CoverageBridge::both($this->saved($co),$this->saved($team),$proof['city'],$route);
  $built=BookingPlannerBridge::slots($spec,$proof,$capacity,$route,$now);$slots=$built['slots'];$refs=[];$affinity=0;
  foreach($slots as $slot){
   $cal=$this->row('SELECT * FROM booking.booking_calendar WHERE resource_id=? AND local_date=? ORDER BY version DESC LIMIT 1',[$resource,$slot['date']]);$cv=$this->saved($cal);$expires=min($expires,CalendarPolicy::fresh($cv,$now),$this->evidenceExpiry($cal,$now));
   if($cv['date']!==$slot['date']||CalendarPolicy::blocked($cv,$slot))throw new Denied('booking_conflict');
   $refs[]=['date'=>$slot['date'],'version'=>(int)$cal['version'],'sha256'=>$cal['sha256']];
   // Shared busy intervals are conservative, even when another owner's evidence expires.
   foreach($this->q('SELECT DISTINCT ON (resource_id) resource_id,payload,sha256 FROM booking.booking_calendar WHERE local_date=? ORDER BY resource_id,version DESC',[$slot['date']])->fetchAll(PDO::FETCH_ASSOC) as $shared){
    $sc=$this->saved($shared);if(!$sc['complete']||CalendarPolicy::blocked($sc,$slot,true))throw new Denied('booking_conflict');
   }
   $args=[$exclude,$resource,$req['property_key'],$slot['occupied_until'],$slot['occupied_from']];
   if($this->q("SELECT 1 FROM booking.booking_slots s JOIN booking.booking_proposals p ON p.id=s.proposal_id JOIN booking.booking_requests r ON r.id=p.request_id WHERE p.id IS DISTINCT FROM CAST(? AS uuid) AND p.state IN ('proposed','reviewed') AND p.expires_at>clock_timestamp() AND (p.resource_id=? OR r.property_key=?) AND s.occupied_from<CAST(? AS timestamptz) AND s.occupied_until>CAST(? AS timestamptz) LIMIT 1",$args)->fetchColumn())throw new Denied('booking_conflict');
   $affinity+=(int)$this->q("SELECT count(*) FROM booking.booking_slots s JOIN booking.booking_proposals p ON p.id=s.proposal_id WHERE p.id IS DISTINCT FROM CAST(? AS uuid) AND p.resource_id=? AND p.city=? AND s.local_date=? AND p.state IN ('proposed','reviewed') AND p.expires_at>clock_timestamp()",[$exclude,$resource,$proof['city'],$slot['date']])->fetchColumn();
  }
  if($expires<=strtotime($now))throw new Denied('booking_expired');
  $plan=['resource'=>$resource,'spec'=>$spec,'city'=>$proof['city'],'sales_sha256'=>$proof['proof_sha256'],'capacity_version'=>(int)$cap['version'],'capacity_sha256'=>$cap['sha256'],'company_version'=>(int)$co['version'],'company_sha256'=>$co['sha256'],'team_version'=>(int)$team['version'],'team_sha256'=>$team['sha256'],'calendars'=>$refs,'route_input'=>$candidate['route'],'route'=>$route,'finance'=>$built['finance'],'slots'=>$slots,'expires_at'=>BK::stamp('@'.$expires)];
  return ['resource'=>$resource,'affinity'=>$affinity,'sha256'=>ProposalPolicy::digest($plan),'plan'=>$plan];
 }
 private function current(array $req,array $p,string $now):array{
  if(!LifecyclePolicy::current($p,$now))throw new Denied('booking_expired');
  $snapshot=$this->saved($p);$proof=$this->proof($req,$now);
  $fresh=$this->candidate($req,$proof,$snapshot['spec'],['resource'=>$p['resource_id'],'route'=>$snapshot['route_input']],$now,$p['id']);
  if(!hash_equals($p['sha256'],$fresh['sha256']))throw new Denied('booking_stale');
  $persisted=$this->q('SELECT ordinal,local_date,starts_at,ends_at,occupied_from,occupied_until FROM booking.booking_slots WHERE proposal_id=? ORDER BY ordinal',[$p['id']])->fetchAll(PDO::FETCH_ASSOC);
  if(count($persisted)!==count($snapshot['slots']))throw new Denied('booking_integrity');
  foreach($persisted as $i=>$row){
   $slot=$snapshot['slots'][$i];if((int)$row['ordinal']!==$slot['ordinal']||$row['local_date']!==$slot['date'])throw new Denied('booking_integrity');
   foreach(['starts_at','ends_at','occupied_from','occupied_until'] as $k)if(strtotime($row[$k])!==strtotime($slot[$k]))throw new Denied('booking_integrity');
  }return $snapshot;
 }
 private function options(array $req,array $spec,array $candidates,string $now,?string $exclude=null):array{
  $proof=$this->proof($req,$now);$good=[];$bad=[];
  foreach($candidates as $c){try{$good[]=$this->candidate($req,$proof,$spec,$c,$now,$exclude);}catch(Denied $e){$bad[]=['resource'=>$c['resource'],'reason'=>$e->reason];}}
  return ['options'=>RankingPolicy::rank($good),'rejected'=>$bad];
 }
 private function save(array $req,array $spec,array $v,string $id,string $now,?array $old=null):array{
  $exclude=$old['id']??null;$proof=$this->proof($req,$now);
  if($this->q("SELECT 1 FROM booking.booking_proposals p JOIN booking.booking_requests r ON r.id=p.request_id WHERE r.opportunity_id=? AND p.id IS DISTINCT FROM CAST(? AS uuid) AND p.state IN ('proposed','reviewed') AND p.expires_at>clock_timestamp()",[$req['opportunity_id'],$exclude])->fetchColumn())throw new Denied('booking_conflict');
  if($v['reviewer']===(int)$req['owner_id']||($old!==null&&(int)$old['reviewer_id']!==$v['reviewer']))throw new Denied('booking_reviewer');
  $o=$this->candidate($req,$proof,$spec,$v['candidate'],$now,$exclude);if(!hash_equals($v['sha256'],$o['sha256']))throw new Denied('booking_stale');
  $n=(int)$this->q('SELECT COALESCE(max(version),0)+1 FROM booking.booking_proposals WHERE request_id=?',[$req['id']])->fetchColumn();if($n>5)throw new Denied('booking_limit');
  $plan=$o['plan'];$this->q('INSERT INTO booking.booking_proposals(id,request_id,version,resource_id,city,reviewer_id,payload,sha256,expires_at,supersedes) VALUES (?,?,?,?,?,?,?,?,?,?)',[$id,$req['id'],$n,$o['resource'],$plan['city'],$v['reviewer'],BK::json($plan),$o['sha256'],$plan['expires_at'],$exclude]);
  foreach($plan['slots'] as $s)$this->q('INSERT INTO booking.booking_slots(proposal_id,ordinal,local_date,starts_at,ends_at,occupied_from,occupied_until) VALUES (?,?,?,?,?,?,?)',[$id,$s['ordinal'],$s['date'],$s['starts_at'],$s['ends_at'],$s['occupied_from'],$s['occupied_until']]);
  $this->event(['id'=>$id,'request_id'=>$req['id'],'owner_id'=>$req['owner_id']],'proposed',true);if($old!==null)$this->event($old,'superseded');
  return ['code'=>'proposed','data'=>['proposal'=>$id,'version'=>$n,'sha256'=>$o['sha256']]+ProposalPolicy::redacted($plan)];
 }
 public function execute(Actor $a,array $q,string $i,string $l,array $v,?int $staff,int $expected,bool $protective):array{
  return $this->tx($a,function(int $rev)use($a,$q,$i,$l,$v,$staff,$expected,$protective){
   if(!$protective&&$rev!==$expected)throw new Denied('stale_policy');$this->authorize($a,$q,$i,$v);
   $r=$this->row("SELECT * FROM booking.booking_routes WHERE id=? AND actor_id=? AND role=? AND event='admitted'",[$q['id'],$a->id,$a->role]);
   if(!hash_equals($r['sha256'],$this->semantic($a,$q,$i,$l,$v,$staff))||$this->q("SELECT 1 FROM booking.booking_routes WHERE id=? AND event<>'admitted'",[$q['id']])->fetchColumn())throw new Denied('booking_replay_conflict');
   $out=$this->command($a,$q,$i,$v,$staff,$this->now());$this->terminalRow($r,'complete');return $out;
  },!$protective);
 }
 private function command(Actor $a,array $q,string $i,array $v,?int $staff,string $now):array{
  $rid=$q['request'];$owner=$a->id;
  if(in_array($i,['booking.coverage','booking.availability'],true))return $this->configure($a,$v,$staff,$now);
  if($i==='booking.turnover'){
   $n=$this->version('booking_turnovers','owner_id=? AND property_key=?',[$owner,$v['input']['property']],$v['expected']);$result=TurnoverBridge::assess($v['input']);$payload=['input'=>$v['input'],'result'=>$result];
   $this->q('INSERT INTO booking.booking_turnovers(id,owner_id,property_key,version,payload,sha256) VALUES (?,?,?,?,?,?)',[$q['id'],$owner,$v['input']['property'],$n,BK::json($payload),BK::digest($payload)]);$this->audit($owner,null,'turnover');return ['code'=>'turnover','data'=>$result+['version'=>$n]];
  }
  if($i==='booking.status'&&$v['mode']==='metrics')return ['code'=>'metrics','data'=>MetricsEngine::report($this,$a,$v['window'],$now)];
  if($i==='booking.request'){
   $proof=$this->sales->proof($owner,$v['opportunity'],$v['proposal'],$now);RecurrencePolicy::dates($v['spec'],$proof['frequency'],$now);
   if((int)$this->q('SELECT count(*) FROM booking.booking_requests WHERE expires_at>clock_timestamp()')->fetchColumn()>=100||(int)$this->q('SELECT count(*) FROM booking.booking_requests WHERE owner_id=? AND expires_at>clock_timestamp()',[$owner])->fetchColumn()>=20)throw new Denied('booking_limit');
   if($this->q('SELECT 1 FROM booking.booking_requests WHERE opportunity_id=? OR id=?',[$v['opportunity'],$rid])->fetchColumn())throw new Denied('booking_conflict');
   $this->q('INSERT INTO booking.booking_requests(id,owner_id,actor_id,opportunity_id,sales_proposal_id,property_key,sales_sha256,spec,expires_at) VALUES (?,?,?,?,?,?,?,?,?)',[$rid,$owner,$owner,$v['opportunity'],$v['proposal'],$v['property'],$proof['proof_sha256'],BK::json($v['spec']),$proof['expires_at']]);$this->audit($owner,$rid,'request');
   return ['code'=>'request','data'=>['request'=>$rid,'expires_at'=>$proof['expires_at']]];
  }
  $req=$this->req($rid);$spec=BK::decode($req['spec']);
  if(in_array($i,['booking.preview','booking.recurring'],true)){
   if($i==='booking.recurring'&&$spec['count']<2)throw new Denied('booking_date');
   if($v['mode']==='save')return $this->save($req,$spec,$v,$q['id'],$now);
   return ['code'=>'options','data'=>$this->optionView($this->options($req,$spec,$v['candidates'],$now))];
  }
  if($i==='booking.reschedule'){
   $old=$this->prop($v['proposal']);if($old['request_id']!==$rid||!LifecyclePolicy::current($old,$now))throw new Denied('booking_state');
   if($v['mode']==='preview')return ['code'=>'options','data'=>$this->optionView($this->options($req,$v['spec'],$v['candidates'],$now,$old['id']))];
   return $this->save($req,$v['spec'],$v,$q['id'],$now,$old);
  }
  if($i==='booking.review'){
   $p=$this->prop($v['proposal']);ReviewPolicy::check($a,$p,$v['decision']);
   if(!hash_equals($p['sha256'],$v['sha256']))throw new Denied('booking_stale');
   if($v['decision']==='inspect')return ['code'=>'proposed','data'=>['proposal'=>$p['id'],'sha256'=>$p['sha256']]+ProposalPolicy::redacted($this->current($req,$p,$now))];
   if($v['decision']==='approve')$this->current($req,$p,$now);
   $state=match($v['decision']){'approve'=>'reviewed','reject'=>'rejected','revoke'=>'revoked'};
   $this->q('INSERT INTO booking.booking_reviews(proposal_id,seq,reviewer_id,decision,sha256) VALUES (?,?,?,?,?)',[$p['id'],$state==='revoked'?2:1,$owner,$v['decision'],$p['sha256']]);$this->event($p,$state);
   return ['code'=>$state==='reviewed'?'reviewed':'rejected','data'=>['proposal'=>$p['id'],'state'=>$state]];
  }
  if($i==='booking.cancel'){
   $p=$this->prop($v['proposal']);if($p['request_id']!==$rid)throw new Denied('booking_not_found');
   if($p['state']!=='cancelled')$this->event($p,'cancelled');return ['code'=>'cancelled','data'=>['proposal'=>$p['id']]];
  }
  if($i==='booking.status'||$i==='booking.dispatch'){
   $p=$this->prop($v['proposal']);if($p['request_id']!==$rid)throw new Denied('booking_not_found');if($a->role==='staff'){$res=$this->resource((int)$req['owner_id'],$p['resource_id']);if((int)$res['staff_id']!==$a->id)throw new Denied('booking_not_found');}
   $state=$p['state'];$fresh=false;$plan=null;
   if(in_array($state,LifecyclePolicy::ACTIVE,true)){if(!LifecyclePolicy::current($p,$now))$state='expired';else try{$plan=$this->current($req,$p,$now);$fresh=true;}catch(Denied){$fresh=false;}}
   if($i==='booking.status')return ['code'=>'status','data'=>['proposal'=>$p['id'],'state'=>$state,'current'=>$fresh]];
   if(!$fresh||$state!=='reviewed')return ['code'=>'review','data'=>[]];
   return ['code'=>'dispatch','data'=>['checklist'=>['verify_actual_calendar','verify_actual_crew','review_safety','obtain_separate_dispatch_approval'],'eta'=>\LiRocha\Core\SmartETA::unavailable(),'insertion'=>$v['insertion']===null?null:$this->dispatchInsertion($req,$plan,$v['insertion'],$now)]];
  }
  throw new Denied('booking_invalid');
 }
 private function dispatchInsertion(array $req,array $plan,array $input,string $now):array{
  // Optional insertion is a separate hypothetical preview, never a reservation or alternate saved plan.
  $v=RouteBridge::insertionInput($input);$proof=$this->proof($req,$now);$c=$v['context']['candidate'];
  if($c['duration_minutes']!==$plan['finance']['onsite_minutes']||$c['price_cents']!==$proof['price_cents'])throw new Denied('booking_stale');
  $cap=CapacityPolicy::validate($this->saved($this->row('SELECT * FROM booking.booking_capacity WHERE resource_id=? ORDER BY version DESC LIMIT 1',[$plan['resource']])));
  $i=$v['input'];foreach(['work_start'=>'work_start','work_end'=>'work_end','lunch_start'=>'break_start','lunch_end'=>'break_end','buffer_minutes'=>'buffer_minutes'] as $a=>$b)if($i[$a]!==$cap[$b])throw new Denied('booking_stale');
  if($i['cost_cents_per_mile']!==\Synmeron\Helena\Sales\SL::policy()['synthetic_price_policy']['mile_cents'])throw new Denied('booking_finance');
  $dates=array_column($plan['slots'],'date');
  foreach($v['context']['days'] as $day){
   if(!in_array($day['date'],$dates,true)||$day['blocked'])throw new Denied('booking_calendar');
   $row=$this->row('SELECT * FROM booking.booking_calendar WHERE resource_id=? AND local_date=? ORDER BY version DESC LIMIT 1',[$plan['resource'],$day['date']]);$cal=$this->saved($row);CalendarPolicy::fresh($cal,$now);
   $expected=[];foreach($cal['intervals'] as $interval){if($interval['kind']!=='busy')throw new Denied('booking_calendar');$expected[]=[$interval['start'],$interval['end']];}
   $supplied=array_map(fn($j)=>[$j['start'],$j['end']],$day['visits']);if($supplied!==$expected)throw new Denied('booking_calendar');
   // Existing simulated proposals on this resource are not represented by arbitrary job IDs.
   // Do not produce an insertion result if the context cannot account for them.
   if($this->q("SELECT 1 FROM booking.booking_slots s JOIN booking.booking_proposals p ON p.id=s.proposal_id WHERE p.resource_id=? AND s.local_date=? AND p.state IN ('proposed','reviewed') AND p.expires_at>clock_timestamp() AND p.request_id<>? LIMIT 1",[$plan['resource'],$day['date'],$req['id']])->fetchColumn())throw new Denied('booking_calendar');
  }
  $r=RouteBridge::insertion($v);return $r+['requires_separate_planning_review'=>true,'current_proposal_unchanged'=>true,'availability_confirmed'=>false];
 }
 private function optionView(array $r):array{
  // Return only bounded summaries; reviewer may inspect complete selected slots after save.
  return ['options'=>array_map(fn($o)=>['resource'=>$o['resource'],'sha256'=>$o['sha256'],'same_locality_visits'=>$o['affinity'],'visits'=>count($o['plan']['slots']),'first_start'=>$o['plan']['slots'][0]['starts_at'],'expires_at'=>$o['plan']['expires_at'],'travel_minutes'=>$o['plan']['finance']['travel_minutes']],$r['options']),'rejected'=>$r['rejected']];
 }
}
