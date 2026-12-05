<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/CommandStore.php';require_once __DIR__.'/IntentClassifier.php';require_once __DIR__.'/FoundationBridge.php';require_once __DIR__.'/ConversationBridge.php';require_once __DIR__.'/EvidenceBridge.php';require_once __DIR__.'/SafetyBridge.php';require_once __DIR__.'/ResponseComposer.php';
use Synmeron\Helena\{Actor,Denied};
final class CommandEngine{
 private IntentClassifier $classifier;
 function __construct(private readonly CommandStore $s,private readonly FoundationBridge $f,private readonly ConversationBridge $c,private readonly EvidenceBridge $e,private readonly SafetyBridge $safe){$this->classifier=new IntentClassifier();}
 private function result(?string $i,string $l,string $c,array $d=[]):array{return ResponseComposer::make($i,$l,$c,$d);}
 private function typed(Actor $a,array $q,string $i,string $l,string $now):array{
  $v=$q['slots'];$m=$v['mode']??null;$id=$q['id'];$domain=match($i){'command.sales'=>'sales','command.operations'=>'booking','command.finance'=>'finance','command.quality'=>'quality','command.inventory'=>'inventory','command.academy'=>'academy','command.enterprise'=>'enterprise',default=>null};
  if($i==='command.overview'||$domain!==null){if($m==='capture'){$v=SnapshotPolicy::input($v,$now);if($domain!==null&&$v['domains']!==[$domain])throw new Denied('command_invalid');return $v;}if($m==='show'||($i==='command.overview'&&$m==='briefing'))return CM::exact($v,['mode']);if($i==='command.overview'&&$m==='configure_policy')return ['mode'=>$m,'policy'=>RiskPolicy::input(CM::exact($v,['mode','policy'])['policy'])];if($i==='command.overview'&&$m==='publish_fixture'){$v=CM::exact($v,['mode','fixture']);CoreFixtureBridge::input($a,$v['fixture'],$now);return $v;}}
  if($i==='command.alerts'){if(in_array($m,['list','assess'],true))return CM::exact($v,['mode']);if(in_array($m,['recommend','acknowledge','dismiss'],true)){$v=CM::exact($v,$m==='recommend'?['mode','ordinal','reviewer','sha256']:['mode','ordinal']);CM::n($v['ordinal'],1,20);if($m==='recommend'){CM::n($v['reviewer'],1,9007199254740991);CM::sha($v['sha256']);}return $v;}}
  if($i==='command.scenario'){CM::one($m,['compare','save']);$v=CM::exact($v,['mode','sha256','scenario']);CM::sha($v['sha256']);$v['scenario']=ScenarioEngine::input($v['scenario']);return $v;}
  if($i==='command.review'){CM::one($m,['inspect','approve','reject','revoke']);$v=CM::exact($v,['mode','recommendation','sha256']);CM::id($v['recommendation']);CM::sha($v['sha256']);return $v;}
  if($i==='command.handoff'){if($m==='human')return CM::exact($v,['mode']);if($m==='knowledge'){$v=CM::exact($v,['mode','topic']);CM::one($v['topic'],['manual','safety']);return $v;}if($m==='conversation')return ['mode'=>$m,'payload'=>ConversationBridge::input(CM::exact($v,['mode','payload'])['payload'])];if($m==='advance'){$v=CM::exact($v,['mode','prior']);CM::id($v['prior']);return $v;}if(in_array($m,['chemical','cleaning'],true))return ['mode'=>$m,'payload'=>SafetyBridge::typed($m,CM::exact($v,['mode','payload'])['payload'],$id,$l)];}
  throw new Denied('command_invalid');
 }
 function respond(Actor $a,string $raw):array{
  $q=CM::request($raw);$cl=$this->classifier->classify($q['text'],$q['locale']);$i=$cl['intent'];$l=$cl['locale'];if(($safe=SafetyBridge::check($q))!==null)return $this->result('command.handoff',$l,$safe==='review'?'handoff':$safe);
  if($i===null){$this->s->tx($a,fn()=>true);return $this->result(null,$l,'unsupported');}
  $generic=$i==='command.handoff';if(!$generic||($q['slots']['mode']??null)!=='human')CM::owner($a);
  $v=$this->typed($a,$q,$i,$l,$this->s->now());$m=$v['mode'];$sid=$q['snapshot'];$id=$q['id'];$protect=in_array($m,['dismiss','revoke'],true);
  if(in_array($m,['show','briefing','list','assess','recommend','acknowledge','dismiss','compare','save'],true))CM::id($sid);elseif($sid!==null)throw new Denied('command_invalid');
  $ad=$this->s->admit($a,$q,$i,$l,$v,!$protect);if($ad['replay']){if(!$protect)$this->f->check($a,$ad['revision'],$generic);return $this->result($i,$l,'replay');}$rev=$ad['revision'];
  try{if(!$protect)$this->f->check($a,$rev,$generic);if(in_array($m,['capture','assess','briefing','compare','save','human'],true))$this->f->admit($a,$id,$l,$rev,$generic);
   if($generic){if($m==='advance'&&!$this->s->tx($a,fn()=>$this->s->pending($a,$v['prior'])))throw new Denied('command_assistance');
    $d=match($m){'human'=>[],'knowledge'=>['references'=>$this->e->lookup($a,$v['topic'],$l)],'conversation'=>$this->c->preview($a,$id,$l,$v['payload']),'advance'=>$this->c->advance($a,$v['prior']),'chemical','cleaning'=>$this->safe->preview($a,$m,$v['payload'])};$code=match($d['code']??null){'assistance_pending'=>'pending','blocked'=>'blocked','emergency_911'=>'emergency_911','emergency_poison'=>'emergency_poison',default=>'handoff'};$this->f->check($a,$rev,true);$r=$this->result($i,$l,$code,$d);$this->s->tx($a,fn()=>$this->s->terminal($a,$id,$code==='pending'?'pending':'complete'));return $r;}
   return $this->s->tx($a,function(int $current,string $now)use($a,$i,$l,$v,$m,$sid,$id,$protect,$rev){if(!$protect){if($current!==$rev)throw new Denied('stale_policy');$this->f->check($a,$rev);}$domain=match($i){'command.sales'=>'sales','command.operations'=>'booking','command.finance'=>'finance','command.quality'=>'quality','command.inventory'=>'inventory','command.academy'=>'academy','command.enterprise'=>'enterprise',default=>null};
    $d=match($m){'configure_policy'=>$this->s->configure($a,$v['policy'],$now),'publish_fixture'=>$this->s->publish($a,$v['fixture'],$now),'capture'=>$this->s->capture($a,$id,$v,$now),'show'=>$this->s->show($a,$sid,$now,$domain),'briefing'=>$this->s->briefing($a,$sid,$l,$now),'list','assess'=>$this->s->listAlerts($a,$sid,$now),'recommend'=>$this->s->recommend($a,$id,$sid,$v,$now),'acknowledge','dismiss'=>$this->s->lifecycle($a,$sid,$v),'compare','save'=>$this->s->scenario($a,$id,$sid,$v,$now),'inspect','approve','reject','revoke'=>$this->s->review($a,$v,$now)};
    $c=match($m){'configure_policy','publish_fixture'=>'configured','capture'=>'captured','show','briefing'=>'overview','list','assess','recommend','acknowledge','dismiss'=>'alerts','compare','save'=>'scenario',default=>'review'};$r=$this->result($i,$l,$c,$d);$this->s->terminal($a,$id,'complete');return $r;},!$protect);
  }catch(Denied $e){try{$this->s->tx($a,fn()=>$this->s->terminal($a,$id,preg_match('/storage|unknown|unavailable|duplicate_request/',$e->reason)?'unknown':'denied'),false);}catch(\Throwable){}throw $e;}catch(\Throwable){try{$this->s->tx($a,fn()=>$this->s->terminal($a,$id,'unknown'),false);}catch(\Throwable){}throw new Denied('command_unknown');}
 }
}
