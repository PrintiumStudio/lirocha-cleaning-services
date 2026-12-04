<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/SessionStore.php';
require_once __DIR__.'/DialoguePolicy.php';
require_once __DIR__.'/IntentClassifier.php';
require_once __DIR__.'/SafetyRouter.php';
require_once __DIR__.'/FoundationBridge.php';
require_once __DIR__.'/OrchestrationBridge.php';
require_once __DIR__.'/KnowledgeBridge.php';
require_once __DIR__.'/ChemicalBridge.php';
require_once __DIR__.'/CleaningBridge.php';
require_once __DIR__.'/EvaluationPolicy.php';
use Synmeron\Helena\{Actor,Denied};
final class ConversationEngine{
 private IntentClassifier $classifier;private ResponseComposer $composer;
 public function __construct(private readonly SessionStore $store,private readonly FoundationBridge $foundation,private readonly OrchestrationBridge $assist,private readonly KnowledgeBridge $knowledge,private readonly ResearchBridge $research,private readonly ChemicalBridge $chemical,private readonly CleaningBridge $cleaning){
  $this->classifier=new IntentClassifier();$this->composer=new ResponseComposer();
 }
 private function result(string $i,string $l,string $c,array $data=[],array $refs=[]):array{
  $r=$this->composer->make($i,$l,$c,$data,$refs);EvaluationPolicy::verify($r);return $r;
 }
 private function route(Actor $a,array $q,string $module,?string $child,callable $run,?callable $event=null):mixed{
  // Durable start committed before crossing module boundaries; never blind retry an unknown.
  $this->store->route($a,$q['session'],$q['id'],$module,'admitted',$child);
  try{$r=$run();}
  catch(Denied $e){$uncertain=preg_match('/(?:storage|unavailable|unknown|duplicate_request)/',$e->reason)===1;$this->store->route($a,$q['session'],$q['id'],$module,$uncertain?'unknown':'denied',$child);throw $e;}
  catch(\Throwable){$this->store->route($a,$q['session'],$q['id'],$module,'unknown',$child);throw new Denied('conversation_route_unknown');}
  $this->store->route($a,$q['session'],$q['id'],$module,$event?$event($r):'complete',$child);return $r;
 }
 public function respond(Actor $a,string $raw):array{
  $q=VC::request($raw);$cl=$this->classifier->classify($q['text'],$q['locale']);
  if(($s=SafetyRouter::check($q))!==null)return $this->result('chemical.safety',$cl['locale'],$s);
  $fallback=$this->store->locale($a,$q['session']);$cl=$this->classifier->classify($q['text'],$q['locale'],$fallback);
  $slots=SlotPolicy::parse($cl['intent'],$q['slots'],$q['id'],$cl['locale']);if(!$cl['recognized'])$slots=['valid'=>false,'data'=>[]];
  $ad=$this->store->admit($a,$q,$cl,$slots);$i=$ad['intent'];$l=$ad['locale'];$rev=$ad['revision'];
  if($ad['replay']){
   // No cached safety or grounded answer. Previous route may have been partially committed.
   // A new turn is required to revalidate any current evidence and permissions.
   $this->foundation->check($a,$i,$rev);return $this->result($i,$l,'replay_review');
  }
  $d=$ad['decision'];$code=$d['code'];$data=[];$refs=[];$context=null;
  try{
   $this->route($a,$q,'foundation',VC::child($q['id'],'foundation'),fn()=>$this->foundation->admit($a,$q['id'],$i,$l,$rev));
   if($code===null){
    if($q['assist']){
     $state=$this->route($a,$q,'assistance',VC::child($q['id'],'assistance'),fn()=>$this->assist->enqueue($a,$q['id'],$i,$l),fn($x)=>$x);
     if($state!=='complete')$code=$state==='pending'?'assistance_pending':'review';
    }
    if($code===null){
     $v=$d['data'];
     switch($i){
      case 'greeting':$code='greeting';break;
      case 'help':$code='help';break;
      case 'handoff.request':$code='review';break;
      case 'knowledge.lookup':
       $refs=$this->route($a,$q,'knowledge',null,fn()=>$this->knowledge->lookup($a,$v['topic'],$l));$code=$refs?'references':'insufficient';break;
      case 'research.request':
       $this->route($a,$q,'research',VC::child($q['id'],'research'),fn()=>$this->research->enqueue($a,$q['id'],$v['template'],$l),fn($x)=>$x);$code='research_pending';break;
      case 'chemical.safety':
       $r=$this->route($a,$q,'chemical',VC::child($q['id'],'chemical'),fn()=>$this->chemical->evaluate($a,$v['chemical']));$code=$r['code'];$data=$r['data'];break;
      case 'cleaning.sop':case 'cleaning.equipment':
       $r=$this->route($a,$q,'cleaning',VC::child($q['id'],'cleaning'),fn()=>$this->cleaning->preview($a,$v['cleaning'],$i==='cleaning.equipment'));$code=$r['code'];$data=$r['data'];break;
      case 'cleaning.productivity':case 'academy.training':case 'quality.inspect':
       $r=$this->route($a,$q,'cleaning',null,fn()=>match($i){'cleaning.productivity'=>CleaningBridge::productivity($v['productivity']),'academy.training'=>CleaningBridge::training($v['academy']),'quality.inspect'=>CleaningBridge::inspect($v['inspection'])});$code=$r['code'];$data=$r['data'];break;
      default:$code='clarify';
     }
     $context=$d['context'];
    }
   }
   // Fresh foundation permission and session revision immediately before returning.
   $this->foundation->check($a,$i,$rev);
  }catch(Denied){$code='review';$data=[];$refs=[];$context=null;}
  $r=$this->result($i,$l,$code??'review',$data,$refs);
  $this->store->finish($a,$q['session'],$q['id'],$r,$context);return $r;
 }
 public function advanceAssistance(Actor $a,string $sid,string $id):array{
  VC::id($sid);VC::id($id);$t=$this->store->pending($a,$sid,$id);
  $this->foundation->check($a,$t['intent'],$t['revision']);
  $state=$this->route($a,['session'=>$sid,'id'=>$id],'assistance_tick',VC::child($id,'assistance'),fn()=>$this->assist->tick($a,$id),fn($x)=>$x);
  $this->foundation->check($a,$t['intent'],$t['revision']);
  return $this->result($t['intent'],$t['locale'],$state==='complete'?'assistance_complete':($state==='pending'?'assistance_pending':'review'));
 }
}
