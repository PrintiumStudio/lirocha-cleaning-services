<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/MetricsEngine.php';
require_once __DIR__.'/ProposalPolicy.php';
require_once __DIR__.'/ReviewPolicy.php';
require_once __DIR__.'/FollowUpPolicy.php';
require_once __DIR__.'/ConversionPolicy.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class SalesStore{
 public function __construct(private readonly PDO $db){SL::policy();}
 public function q(string $sql,array $args=[]):\PDOStatement{$p=$this->db->prepare($sql);$p->execute($args);return $p;}
 public function tx(Actor $a,callable $f,bool $active=true):mixed{
  if($this->db->inTransaction())throw new Denied('sales_storage');
  try{$this->db->beginTransaction();$this->db->exec("SET LOCAL statement_timeout='5s'; SET LOCAL lock_timeout='3s'");$this->q('SELECT pg_advisory_xact_lock(771209)');$rev=SL::actor($this->db,$a,$active);$r=$f($rev);$this->db->commit();return $r;}
  catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof Denied)throw $e;throw new Denied('sales_storage');}
 }
 public function now():string{return $this->q("SELECT to_char(statement_timestamp() AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"')")->fetchColumn();}
 private function row(string $sql,array $args):array{
  $r=$this->q($sql,$args)->fetch(PDO::FETCH_ASSOC);if(!$r)throw new Denied('sales_not_found');return $r;
 }
 private function opportunity(string $id):array{return $this->row('SELECT *,expires_at>statement_timestamp() AS fresh FROM sales.sales_opportunities WHERE id=?',[$id]);}
 private function scope(Actor $a,array $o):bool{return $a->role==='owner'?(int)$o['owner_id']===$a->id:(int)$o['actor_id']===$a->id;}
 private function authorize(Actor $a,string $intent,?string $id,array $v):?array{
  if($intent==='sales.metrics'){if($a->role!=='owner'||$id!==null)throw new Denied('sales_forbidden');return null;}
  if($id===null)throw new Denied('sales_invalid');SL::id($id);
  if($intent==='sales.intake')return null;
  $o=$this->opportunity($id);
  if($intent==='sales.review'){
   if($a->role!=='owner')throw new Denied('sales_forbidden');
   $p=$this->row('SELECT * FROM sales.sales_proposals WHERE id=? AND opportunity_id=?',[$v['proposal_id'],$id]);
   if((int)$p['reviewer_id']!==$a->id||(int)$p['author_id']===$a->id)throw new Denied('sales_independent_review');
  }else{
   if(!$this->scope($a,$o))throw new Denied('sales_not_found');
   if($a->role==='staff'&&!in_array($intent,['sales.qualify','sales.scope','sales.status','sales.handoff','sales.optout'],true))throw new Denied('sales_forbidden');
  }
  if(!in_array($intent,['sales.status','sales.optout'],true)&&($o['fresh']!==true||in_array($o['state'],SL::TERMINAL,true)))throw new Denied('sales_closed');
  return $o;
 }
 private function semantic(Actor $a,?string $id,string $i,string $locale,array $v,?int $assignment):string{
  return SL::digest(['actor'=>$a->id,'role'=>$a->role,'opportunity'=>$id,'intent'=>$i,'locale'=>$locale,'slots'=>$v,'assignment'=>$assignment]);
 }
 public function admit(Actor $a,array $q,string $i,string $locale,array $v,?int $assignment):array{
  return $this->tx($a,function(int $rev)use($a,$q,$i,$locale,$v,$assignment){
   $id=$q['opportunity'];$this->authorize($a,$i,$id,$v);
   if($i==='sales.intake'&&$a->role==='staff'&&$assignment===null)throw new Denied('sales_assignment_required');
   if($i==='sales.intake'&&$a->role==='owner'&&$assignment!==null&&$assignment!==$a->id)throw new Denied('sales_forbidden');
   $hash=$this->semantic($a,$id,$i,$locale,$v,$assignment);
   $old=$this->q("SELECT actor_id,semantic_sha256,role FROM sales.sales_routes WHERE request_id=? AND event='admitted'",[$q['id']])->fetch(PDO::FETCH_ASSOC);
   if($old){if((int)$old['actor_id']!==$a->id||$old['role']!==$a->role||!hash_equals($old['semantic_sha256'],$hash))throw new Denied('sales_replay_conflict');return ['replay'=>true,'revision'=>$rev];}
   $domain=$i==='sales.handoff'?match($v['mode']){'conversation','advance'=>'conversation_turn','chemical'=>'chemical','cleaning'=>'cleaning',default=>'foundation'}:'foundation';
   $child=SL::child(($v['mode']??null)==='advance'?$v['payload']['request_id']:$q['id'],$domain);
   $this->q("INSERT INTO sales.sales_routes(request_id,opportunity_id,actor_id,role,intent,locale,semantic_sha256,event,child_id) VALUES (?,?,?,?,?,?,?,'admitted',?)",[$q['id'],$id,$a->id,$a->role,$i,$locale,$hash,$child]);
   return ['replay'=>false,'revision'=>$rev];
  },$i!=='sales.optout');
 }
 public function terminal(Actor $a,string $id,string $event):void{
  SL::one($event,['complete','pending','denied','unknown']);
  $this->tx($a,function()use($a,$id,$event){
   $r=$this->row("SELECT * FROM sales.sales_routes WHERE request_id=? AND actor_id=? AND role=? AND event='admitted'",[$id,$a->id,$a->role]);
   if(!$this->q("SELECT 1 FROM sales.sales_routes WHERE request_id=? AND event<>'admitted'",[$id])->fetchColumn())$this->writeTerminal($r,$event);
  },false);
 }
 private function writeTerminal(array $r,string $event):void{
  $this->q('INSERT INTO sales.sales_routes(request_id,opportunity_id,actor_id,role,intent,locale,semantic_sha256,event,child_id) VALUES (?,?,?,?,?,?,?,?,?)',[$r['request_id'],$r['opportunity_id'],$r['actor_id'],$r['role'],$r['intent'],$r['locale'],$r['semantic_sha256'],$event,$r['child_id']]);
 }
 public function pending(Actor $a,string $op,string $id):bool{
  return $this->tx($a,function()use($a,$op,$id){
   if($a->role!=='owner'||!$this->scope($a,$this->opportunity($op)))throw new Denied('sales_forbidden');
   return (bool)$this->q("SELECT 1 FROM sales.sales_routes WHERE request_id=? AND opportunity_id=? AND actor_id=? AND intent='sales.handoff' AND event='pending'",[$id,$op,$a->id])->fetchColumn();
  });
 }
 private function audit(string $id,string $e):void{$this->q('INSERT INTO sales.sales_audit(opportunity_id,event) VALUES (?,?)',[$id,$e]);}
 private function event(string $id,string $state):void{
  if((int)$this->q('SELECT count(*) FROM sales.sales_events WHERE opportunity_id=?',[$id])->fetchColumn()>=20)throw new Denied('sales_limit');
  $this->q('UPDATE sales.sales_opportunities SET state=? WHERE id=?',[$state,$id]);$this->q('INSERT INTO sales.sales_events(opportunity_id,state) VALUES (?,?)',[$id,$state]);$this->audit($id,$state);
 }
 private function need(array $o):array{
  $n=$this->row('SELECT payload,sha256 FROM sales.sales_needs WHERE opportunity_id=? AND revision=?',[$o['id'],$o['revision']]);
  $v=json_decode($n['payload'],true,18,JSON_THROW_ON_ERROR);
  if(!hash_equals($n['sha256'],SL::digest($v)))throw new Denied('sales_integrity');return ScopePolicy::validate($v);
 }
 private function appendNeed(string $id,int $rev,array $v):void{$this->q('INSERT INTO sales.sales_needs(opportunity_id,revision,payload,sha256) VALUES (?,?,?,?)',[$id,$rev,SL::json($v),SL::digest($v)]);}
 private function version(string $table,string $id):int{
  SL::one($table,['sales_estimates','sales_proposals']);$n=(int)$this->q('SELECT COALESCE(max(version),0) FROM sales.'.$table.' WHERE opportunity_id=?',[$id])->fetchColumn();
  if($n>=5)throw new Denied('sales_limit');return $n+1;
 }
 private function latestEstimate(array $o):array{
  $e=$this->row('SELECT *,expires_at>statement_timestamp() AS fresh FROM sales.sales_estimates WHERE opportunity_id=? ORDER BY version DESC LIMIT 1',[$o['id']]);
  if($e['fresh']!==true||(int)$e['property_revision']!==(int)$o['revision'])throw new Denied('sales_stale');
  $v=json_decode($e['payload'],true,20,JSON_THROW_ON_ERROR);if(!hash_equals($e['sha256'],SL::digest($v)))throw new Denied('sales_integrity');
  $e['verified']=QuoteBridge::verify($v,$this->need($o),(int)$o['revision']);return $e;
 }
 private function lastReview(string $id):?string{
  $r=$this->q('SELECT decision FROM sales.sales_reviews WHERE proposal_id=? ORDER BY seq DESC LIMIT 1',[$id])->fetchColumn();return $r===false?null:$r;
 }
 private function proposal(array $o,string $id,bool $approved):array{
  $p=$this->row('SELECT *,expires_at>statement_timestamp() AS fresh FROM sales.sales_proposals WHERE id=? AND opportunity_id=?',[$id,$o['id']]);
  $latest=$this->q('SELECT id FROM sales.sales_proposals WHERE opportunity_id=? ORDER BY version DESC LIMIT 1',[$o['id']])->fetchColumn();
  if($latest!==$id||$p['fresh']!==true||($approved&&($this->lastReview($id)!=='approve'||$o['state']!=='reviewed')))throw new Denied('sales_stale');
  $e=$this->latestEstimate($o);
  if($p['estimate_id']!==$e['id']||!hash_equals($p['estimate_sha256'],$e['sha256']))throw new Denied('sales_stale');
  $v=json_decode($p['payload'],true,16,JSON_THROW_ON_ERROR);
  if(!hash_equals($p['sha256'],SL::digest($v))||!hash_equals(SL::digest($v),SL::digest(ProposalPolicy::preview($e['verified'],$this->need($o),gmdate('Y-m-d\TH:i:s\Z',strtotime($p['expires_at']))))))throw new Denied('sales_integrity');
  $p['preview']=$v;return $p;
 }
 private function currentConsent(string $id,string $channel):?int{
  $r=$this->q('SELECT seq,decision FROM sales.sales_consents WHERE opportunity_id=? AND channel=? ORDER BY seq DESC LIMIT 1',[$id,$channel])->fetch(PDO::FETCH_ASSOC);
  return $r&&$r['decision']==='grant'?(int)$r['seq']:null;
 }
 private function consented(string $id,string $channel):bool{return $this->currentConsent($id,$channel)!==null;}
 private function consent(string $id,string $channel,bool $grant):void{
  $n=(int)$this->q('SELECT COALESCE(max(seq),0) FROM sales.sales_consents WHERE opportunity_id=? AND channel=?',[$id,$channel])->fetchColumn();
  if($this->consented($id,$channel)===$grant)return;
  if($grant&&$n>=19)throw new Denied('sales_limit');
  $this->q('INSERT INTO sales.sales_consents(opportunity_id,channel,seq,decision) VALUES (?,?,?,?)',[$id,$channel,$n+1,$grant?'grant':'revoke']);$this->audit($id,$grant?'consent':'optout');
 }
 public function execute(Actor $a,array $q,string $i,array $v,?int $assignment,int $expectedPolicy):array{
  return $this->tx($a,function(int $rev)use($a,$q,$i,$v,$assignment,$expectedPolicy){
   if($rev!==$expectedPolicy&&$i!=='sales.optout')throw new Denied('stale_policy');
   $id=$q['opportunity'];$o=$this->authorize($a,$i,$id,$v);$now=$this->now();
   $route=$this->row("SELECT * FROM sales.sales_routes WHERE request_id=? AND actor_id=? AND role=? AND event='admitted'",[$q['id'],$a->id,$a->role]);
   if($route['opportunity_id']!==$id||$route['intent']!==$i||!hash_equals($route['semantic_sha256'],$this->semantic($a,$id,$i,$route['locale'],$v,$assignment))||$this->q("SELECT 1 FROM sales.sales_routes WHERE request_id=? AND event<>'admitted'",[$q['id']])->fetchColumn())throw new Denied('sales_replay_conflict');
   $run=function()use($a,$q,$i,$v,$assignment,$id,$o,$now){
   switch($i){
    case 'sales.intake':
     if($this->q('SELECT 1 FROM sales.sales_opportunities WHERE id=?',[$id])->fetchColumn())throw new Denied('sales_conflict');
     $owner=$a->role==='owner'?$a->id:($assignment??throw new Denied('sales_assignment_required'));SL::n($owner,1,9007199254740991);
     if($a->role==='owner'&&$assignment!==null&&$assignment!==$a->id)throw new Denied('sales_forbidden');
     $w="state NOT IN('simulated_won','simulated_lost') AND expires_at>statement_timestamp()";
     if((int)$this->q("SELECT count(*) FROM sales.sales_opportunities WHERE $w")->fetchColumn()>=100||(int)$this->q("SELECT count(*) FROM sales.sales_opportunities WHERE $w AND actor_id=?",[$a->id])->fetchColumn()>=20)throw new Denied('sales_limit');
     $this->q("INSERT INTO sales.sales_opportunities(id,actor_id,owner_id,expires_at) VALUES (?,?,?,date_trunc('second',statement_timestamp())+interval '30 days')",[$id,$a->id,$owner]);$this->appendNeed($id,1,$v['need']);$this->event($id,'draft');return ['code'=>'draft','data'=>['id'=>$id,'revision'=>1]];
    case 'sales.scope':
     if((int)$o['revision']!==$v['expected_revision']||$v['expected_revision']>=5)throw new Denied('sales_stale');
     // Staff may edit only own draft/qualified scope; no rewriting an owner-reviewed quote.
     if($a->role==='staff'&&!in_array($o['state'],['draft','qualified'],true))throw new Denied('sales_forbidden');
     $n=$v['expected_revision']+1;$this->appendNeed($id,$n,$v['need']);$this->q('UPDATE sales.sales_opportunities SET revision=? WHERE id=?',[$n,$id]);$this->event($id,'draft');return ['code'=>'draft','data'=>['revision'=>$n]];
    case 'sales.qualify':
     if(!in_array($o['state'],['draft','qualified'],true))throw new Denied('sales_state');
     if((int)$o['revision']!==$v['expected_revision'])throw new Denied('sales_stale');
     $r=QualificationPolicy::assess($this->need($o));
     $this->q('INSERT INTO sales.sales_qualification(opportunity_id,revision,decision,payload) VALUES (?,?,?,?) ON CONFLICT(opportunity_id,revision) DO NOTHING',[$id,$o['revision'],$r['decision'],SL::json($r)]);
     $state=$r['decision']==='qualified'?'qualified':'draft';if($state!==$o['state'])$this->event($id,$state);return ['code'=>$state==='qualified'?'qualified':'clarify','data'=>$r];
    case 'sales.estimate':
     if(!in_array($o['state'],['qualified','estimate_ready','proposal_review','reviewed'],true))throw new Denied('sales_not_qualified');
     $r=QuoteBridge::calculate($this->need($o),(int)$o['revision'],$v);
     $n=$this->version('sales_estimates',$id);$eid=$q['id'];
     $this->q("INSERT INTO sales.sales_estimates(id,opportunity_id,version,property_revision,policy_version,decision,payload,sha256,expires_at) VALUES (?,?,?,?,?,?,?,?,date_trunc('second',statement_timestamp())+interval '24 hours')",[$eid,$id,$n,$o['revision'],1,$r['result']['decision'],SL::json($r),SL::digest($r)]);
     $state=$r['result']['decision']==='eligible_for_review'?'estimate_ready':'qualified';$this->event($id,$state);return ['code'=>$state==='estimate_ready'?'estimate_ready':'requires_revision','data'=>['id'=>$eid,'version'=>$n]+$r['result']];
    case 'sales.proposal':
     if($o['state']!=='estimate_ready'||$v['reviewer_id']===$a->id)throw new Denied('sales_independent_review');
     $e=$this->latestEstimate($o);if($e['id']!==$v['estimate_id'])throw new Denied('sales_stale');
     $n=$this->version('sales_proposals',$id);$pid=$q['id'];$expires=gmdate('Y-m-d\TH:i:s\Z',strtotime($e['expires_at']));
     $r=ProposalPolicy::preview($e['verified'],$this->need($o),$expires);
     $this->q('INSERT INTO sales.sales_proposals(id,opportunity_id,version,estimate_id,estimate_sha256,author_id,reviewer_id,payload,sha256,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[$pid,$id,$n,$e['id'],$e['sha256'],$a->id,$v['reviewer_id'],SL::json($r),SL::digest($r),$expires]);
     $this->event($id,'proposal_review');return ['code'=>'proposal_review','data'=>['id'=>$pid,'version'=>$n]+$r];
    case 'sales.review':
     $p=$this->row('SELECT * FROM sales.sales_proposals WHERE id=? AND opportunity_id=?',[$v['proposal_id'],$id]);$last=$this->lastReview($p['id']);
     if($v['decision']==='inspect'){
      if(!in_array($o['state'],['proposal_review','reviewed'],true))throw new Denied('sales_state');
      $checked=$this->proposal($o,$p['id'],false);return ['code'=>'proposal_review','data'=>['id'=>$p['id'],'version'=>(int)$p['version']]+$checked['preview']];
     }
     ReviewPolicy::check($a,$p,$last,$v['decision']);
     if($v['decision']!=='revoke'){
      if($o['state']!=='proposal_review')throw new Denied('sales_state');$this->proposal($o,$p['id'],false);
     }
     $seq=$last===null?1:2;$this->q('INSERT INTO sales.sales_reviews(proposal_id,seq,reviewer_id,decision) VALUES (?,?,?,?)',[$p['id'],$seq,$a->id,$v['decision']]);
     $latest=$this->q('SELECT id FROM sales.sales_proposals WHERE opportunity_id=? ORDER BY version DESC LIMIT 1',[$id])->fetchColumn();
     if($v['decision']==='approve')$this->event($id,'reviewed');
     elseif($latest===$p['id']&&in_array($o['state'],['proposal_review','reviewed'],true))$this->event($id,'estimate_ready');
     else $this->audit($id,'review_revoked');
     return ['code'=>$v['decision']==='approve'?'reviewed':'rejected','data'=>['proposal_id'=>$p['id'],'decision'=>$v['decision'],'agreement_authorized'=>false]];
    case 'sales.followup':
     if($v['mode']==='grant'){$this->consent($id,$v['channel'],true);return ['code'=>'consent','data'=>['channel'=>$v['channel'],'purpose'=>'quote_followup']];}
     if($v['mode']==='suggest'){
      $this->proposal($o,$v['proposal_id'],true);$consentSeq=$this->currentConsent($id,$v['channel']);if($consentSeq===null)throw new Denied('sales_no_consent');
      $prev=$this->q("SELECT to_char(due_at AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') FROM sales.sales_followups WHERE opportunity_id=?",[$id])->fetchAll(PDO::FETCH_COLUMN);
      $r=FollowUpPolicy::suggest($now,$v['due_at'],$prev);
      $this->q('INSERT INTO sales.sales_followups(id,opportunity_id,proposal_id,channel,consent_seq,due_at) VALUES (?,?,?,?,?,?)',[$q['id'],$id,$v['proposal_id'],$v['channel'],$consentSeq,$v['due_at']]);$this->audit($id,'followup');
      return ['code'=>'followup','data'=>$r];
     }
     $items=[];
     foreach($this->q("SELECT id,proposal_id,channel,consent_seq,to_char(due_at AT TIME ZONE 'UTC','YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS due_at FROM sales.sales_followups WHERE opportunity_id=? ORDER BY due_at,id",[$id])->fetchAll(PDO::FETCH_ASSOC) as $r){
      try{$this->proposal($o,$r['proposal_id'],true);$current=true;}catch(Denied){$current=false;}
      if(FollowUpPolicy::visible($now,$r['due_at'],$this->currentConsent($id,$r['channel'])===(int)$r['consent_seq'],$current)){unset($r['consent_seq']);$items[]=$r+['dispatch_authorized'=>false];}
     }return ['code'=>'followup','data'=>['items'=>$items,'dispatch_authorized'=>false]];
    case 'sales.optout':
     foreach($v['channel']==='all'?ConsentPolicy::CHANNELS:[$v['channel']] as $c)$this->consent($id,$c,false);
     return ['code'=>'optout','data'=>['channel'=>$v['channel']]];
    case 'sales.status':
     return ['code'=>'status','data'=>['id'=>$id,'state'=>$o['state'],'revision'=>(int)$o['revision'],'fresh'=>$o['fresh']===true,'crm_write_authorized'=>false]];
    case 'sales.conversion':
     $p=$this->proposal($o,$v['proposal_id'],true);$state=ConversionPolicy::check($v['outcome'],$v['evidence']);
     $value=$v['outcome']==='won'?$p['preview']['price_cents']:0;
     $this->q('INSERT INTO sales.sales_outcomes(opportunity_id,proposal_id,outcome,value_cents,evidence) VALUES (?,?,?,?,?)',[$id,$p['id'],$v['outcome'],$value,$v['evidence']]);$this->event($id,$state);
     return ['code'=>'outcome','data'=>['state'=>$state,'simulated_value_cents'=>$value,'actual_sale'=>false]];
    case 'sales.metrics':return ['code'=>'metrics','data'=>MetricsEngine::report($this,$a,$v,$now)];
    default:throw new Denied('sales_invalid');
   }
   };
   $out=$run();$this->writeTerminal($route,'complete');return $out;
  },$i!=='sales.optout');
 }
}
