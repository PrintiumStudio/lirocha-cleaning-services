<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/SalesStore.php';
require_once __DIR__.'/IntentClassifier.php';
require_once __DIR__.'/CrmBridge.php';
require_once __DIR__.'/FoundationBridge.php';
require_once __DIR__.'/ConversationBridge.php';
require_once __DIR__.'/EvidenceBridge.php';
require_once __DIR__.'/OperationsBridge.php';
require_once __DIR__.'/EvaluationPolicy.php';
use Synmeron\Helena\{Actor,Denied};
final class SalesEngine{
 private IntentClassifier $classifier;private ResponseComposer $composer;
 public function __construct(private readonly SalesStore $store,private readonly FoundationBridge $foundation,private readonly ConversationBridge $conversation,private readonly EvidenceBridge $evidence,private readonly OperationsBridge $operations){
  $this->classifier=new IntentClassifier();$this->composer=new ResponseComposer();
 }
 private function result(?string $i,string $l,string $c,array $v=[]):array{$r=$this->composer->make($i,$l,$c,$v);EvaluationPolicy::check($r);return $r;}
 private function slots(string $i,array $s,string $id,string $locale):array{
  switch($i){
   case 'sales.intake':$s=SL::exact($s,['need']);if(!is_array($s['need']))throw new Denied('sales_invalid');$s['need']=ScopePolicy::validate($s['need']);return $s;
   case 'sales.scope':$s=SL::exact($s,['expected_revision','need']);SL::n($s['expected_revision'],1,5);if(!is_array($s['need']))throw new Denied('sales_invalid');$s['need']=ScopePolicy::validate($s['need']);return $s;
   case 'sales.qualify':$s=SL::exact($s,['expected_revision']);SL::n($s['expected_revision'],1,5);return $s;
   case 'sales.estimate':return QuoteBridge::input($s);
   case 'sales.proposal':$s=SL::exact($s,['estimate_id','reviewer_id']);SL::id($s['estimate_id']);SL::n($s['reviewer_id'],1,9007199254740991);return $s;
   case 'sales.review':$s=SL::exact($s,['proposal_id','decision']);SL::id($s['proposal_id']);SL::one($s['decision'],['inspect','approve','reject','revoke']);return $s;
   case 'sales.followup':
    $mode=SL::one($s['mode']??null,['grant','suggest','due']);
    if($mode==='due')return SL::exact($s,['mode']);
    $s=SL::exact($s,$mode==='grant'?['mode','channel','purpose']:['mode','channel','purpose','proposal_id','due_at']);
    ConsentPolicy::channel($s['channel']);ConsentPolicy::purpose($s['purpose']);if($mode==='suggest'){SL::id($s['proposal_id']);SL::date($s['due_at']);}return $s;
   case 'sales.optout':$s=SL::exact($s,['channel']);SL::one($s['channel'],['all',...ConsentPolicy::CHANNELS]);return $s;
   case 'sales.status':return SL::exact($s,[]);
   case 'sales.conversion':$s=SL::exact($s,['proposal_id','outcome','evidence']);SL::id($s['proposal_id']);ConversionPolicy::check($s['outcome'],$s['evidence']);return $s;
   case 'sales.metrics':$s=SL::exact($s,['from','until','as_of']);foreach($s as $t)SL::date($t);return $s;
   case 'sales.handoff':
    if($s===[])return ['mode'=>'human','payload'=>[]];
    $s=SL::exact($s,['mode','payload']);$m=SL::one($s['mode'],['conversation','evidence','chemical','cleaning','booking','finance','crm','crm_aggregate','advance']);
    if(!is_array($s['payload']))throw new Denied('sales_invalid');$v=$s['payload'];
    if($m==='conversation')$v=ConversationBridge::input($v);
    elseif($m==='evidence'){$v=SL::exact($v,['topic']);SL::one($v['topic'],['manual','safety']);}
    elseif(in_array($m,['chemical','cleaning'],true))$v=OperationsBridge::typed($m,$v,$id,$locale);
    elseif($m==='booking')$v=SL::exact($v,[]);
    elseif($m==='crm')$v=CrmBridge::snapshot($v);
    elseif($m==='crm_aggregate')$v=CrmBridge::aggregate($v);
    elseif($m==='advance'){$v=SL::exact($v,['request_id']);SL::id($v['request_id']);}
    elseif($m==='finance')$v=SL::exact($v,['from','through','metrics','partial']);
    return ['mode'=>$m,'payload'=>$v];
   default:throw new Denied('sales_invalid');
  }
 }
 private function handoff(Actor $a,array $q,array $v,string $l):array{
  $m=$v['mode'];$x=$v['payload'];
  if($m==='human')return ['code'=>'review','data'=>[]];
  if($a->role==='staff'&&!in_array($m,['conversation','evidence'],true))throw new Denied('sales_forbidden');
  if($m==='conversation'){
   $r=$this->conversation->preview($a,$q['id'],$l,$x);$code=match($r['code']){'assistance_pending'=>'pending','review','insufficient','clarify','unsupported','replay_review'=>'review','blocked'=>'blocked','emergency_911'=>'emergency_911','emergency_poison'=>'emergency_poison',default=>'bridge'};
   return ['code'=>$code,'data'=>$r];
  }
  if($m==='advance'){
   if(!$this->store->pending($a,$q['opportunity'],$x['request_id']))throw new Denied('sales_assistance');
   $r=$this->conversation->advance($a,$x['request_id']);
   return ['code'=>$r['code']==='assistance_complete'?'bridge':'review','data'=>$r];
  }
  if($m==='evidence'){$r=$this->evidence->lookup($a,$x['topic'],$l);return ['code'=>$r?'bridge':'review','data'=>['references'=>$r]];}
  if(in_array($m,['chemical','cleaning'],true)){$r=$this->operations->preview($a,$m,$x);return ['code'=>$r['code'],'data'=>$r];}
  $r=match($m){'booking'=>OperationsBridge::booking($a),'finance'=>OperationsBridge::finance($a,$x),'crm','crm_aggregate'=>$x,default=>throw new Denied('sales_invalid')};
  return ['code'=>'bridge','data'=>$r];
 }
 public function respond(Actor $a,string $raw,?int $trustedAssignedOwner=null):array{
  $q=SL::request($raw);$cl=$this->classifier->classify($q['text'],$q['locale']);$i=$cl['intent'];$l=$cl['locale'];
  if(($safe=OperationsBridge::safety($q))!==null)return $this->result('sales.handoff',$l,$safe);
  if($i===null)return $this->result(null,$l,'unsupported');
  if($trustedAssignedOwner!==null){SL::n($trustedAssignedOwner,1,9007199254740991);if($i!=='sales.intake')throw new Denied('sales_invalid');}
  $v=$this->slots($i,$q['slots'],$q['id'],$l);
  // All stored slots are bounded typed values. No user text is hashed or persisted.
  // Finance is shape-checked before any durable admission; arbitrary metrics rejected.
  if($i==='sales.handoff'&&$v['mode']==='finance')OperationsBridge::finance($a,$v['payload']);
  $ad=$this->store->admit($a,$q,$i,$l,$v,$trustedAssignedOwner);$rev=$ad['revision'];
  if($ad['replay']){if($i!=='sales.optout')$this->foundation->check($a,$i,$rev);return $this->result($i,$l,'replay');}
  try{
   if($i!=='sales.optout'){
    $this->foundation->check($a,$i,$rev);
    // Charge AI admission only for intake, qualification and estimate. Deterministic owner
    // review, consent, status and state commands are not provider invocations.
    if(in_array($i,['sales.intake','sales.qualify','sales.estimate'],true))$this->foundation->admit($a,$q['id'],$i,$l,$rev);
    $this->foundation->check($a,$i,$rev);
   }
   $r=$i==='sales.handoff'?$this->handoff($a,$q,$v,$l):$this->store->execute($a,$q,$i,$v,$trustedAssignedOwner,$rev);
   if($i==='sales.handoff')$this->foundation->check($a,$i,$rev);
   $out=$this->result($i,$l,$r['code'],$r['data']);
  }catch(Denied $e){
   $uncertain=preg_match('/(?:storage|unavailable|unknown|duplicate_request)/',$e->reason)===1;
   $this->store->terminal($a,$q['id'],$uncertain?'unknown':'denied');throw $e;
  }catch(\Throwable){$this->store->terminal($a,$q['id'],'unknown');throw new Denied('sales_route_unknown');}
  $this->store->terminal($a,$q['id'],$out['code']==='pending'?'pending':'complete');return $out;
 }
}
