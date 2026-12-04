<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/BookingStore.php';
require_once __DIR__.'/IntentClassifier.php';
require_once __DIR__.'/SafetyBridge.php';
require_once __DIR__.'/FoundationBridge.php';
require_once __DIR__.'/ConversationBridge.php';
require_once __DIR__.'/ResponseComposer.php';
require_once '/app/src/SmartETA.php';
use Synmeron\Helena\{Actor,Denied};
final class BookingEngine{
 private IntentClassifier $classifier;private ResponseComposer $composer;
 public function __construct(private readonly BookingStore $store,private readonly FoundationBridge $foundation,private readonly ConversationBridge $conversation,private readonly SafetyBridge $safety){$this->classifier=new IntentClassifier();$this->composer=new ResponseComposer();}
 private static function digest(mixed $v):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{64}$/D',$v))throw new Denied('booking_invalid');return $v;}
 private static function candidate(mixed $v):array{$v=BK::exact(BK::obj($v),['resource','route']);BK::id($v['resource']);$v['route']=RouteBridge::input(BK::obj($v['route']));return $v;}
 private function slots(string $i,array $s,string $id,string $l):array{
  switch($i){
   case 'booking.request':$s=BK::exact($s,['opportunity','proposal','property','spec']);foreach(['opportunity','proposal','property'] as $k)BK::id($s[$k]);$s['spec']=RecurrencePolicy::spec(BK::obj($s['spec']));return $s;
   case 'booking.coverage':case 'booking.availability':
    $mode=BK::one($s['mode']??null,$i==='booking.coverage'?['coverage']:['resource','capacity','calendar']);
    if($mode==='resource'){$s=BK::exact($s,['mode','resource','code']);BK::id($s['resource']);if(!is_string($s['code'])||!preg_match('/^FIXTURE-[0-9]{1,6}$/D',$s['code']))throw new Denied('booking_invalid');return $s;}
    $s=BK::exact($s,['mode','resource','expected','config']);if($s['resource']!==null||$mode!=='coverage')BK::id($s['resource']);BK::n($s['expected'],0,4);
    $s['config']=match($mode){'coverage'=>CoverageBridge::policy(BK::obj($s['config'])),'capacity'=>CapacityPolicy::validate(BK::obj($s['config'])),'calendar'=>CalendarPolicy::validate(BK::obj($s['config']))};return $s;
   case 'booking.preview':case 'booking.recurring':case 'booking.reschedule':
    $mode=BK::one($s['mode']??null,['preview','save']);$keys=$mode==='preview'?['mode','candidates']:['mode','candidate','sha256','reviewer'];
    if($i==='booking.reschedule')$keys=array_merge($keys,['proposal','spec']);$s=BK::exact($s,$keys);
    if($i==='booking.reschedule'){BK::id($s['proposal']);$s['spec']=RecurrencePolicy::spec(BK::obj($s['spec']));}
    if($mode==='save'){$s['candidate']=self::candidate($s['candidate']);self::digest($s['sha256']);BK::n($s['reviewer'],1,9007199254740991);}
    else{$s['candidates']=array_map(self::candidate(...),BK::list($s['candidates'],1,8));if(count(array_unique(array_column($s['candidates'],'resource')))!==count($s['candidates']))throw new Denied('booking_invalid');}return $s;
   case 'booking.review':$s=BK::exact($s,['proposal','decision','sha256']);BK::id($s['proposal']);BK::one($s['decision'],['inspect','approve','reject','revoke']);self::digest($s['sha256']);return $s;
   case 'booking.cancel':$s=BK::exact($s,['proposal']);BK::id($s['proposal']);return $s;
   case 'booking.status':
    $m=BK::one($s['mode']??null,['status','metrics']);
    if($m==='metrics'){$s=BK::exact($s,['mode','window']);$s['window']=MetricsEngine::input(BK::obj($s['window']));}else{$s=BK::exact($s,['mode','proposal']);BK::id($s['proposal']);}return $s;
   case 'booking.dispatch':$s=BK::exact($s,['proposal','insertion']);BK::id($s['proposal']);if($s['insertion']!==null)$s['insertion']=RouteBridge::insertionInput(BK::obj($s['insertion']));return $s;
   case 'booking.turnover':$s=BK::exact($s,['expected','input']);BK::n($s['expected'],0,4);$s['input']=TurnoverBridge::input(BK::obj($s['input']));return $s;
   case 'booking.handoff':
    if($s===[])return ['mode'=>'human','payload'=>[]];
    $s=BK::exact($s,['mode','payload']);$m=BK::one($s['mode'],['conversation','evidence','chemical','cleaning','advance']);$v=BK::obj($s['payload']);
    if($m==='conversation')$v=ConversationBridge::input($v);
    elseif($m==='evidence'){$v=BK::exact($v,['topic']);BK::one($v['topic'],['manual','safety']);}
    elseif($m==='advance'){$v=BK::exact($v,['id']);BK::id($v['id']);}
    else $v=SafetyBridge::typed($m,$v,$id,$l);
    return ['mode'=>$m,'payload'=>$v];
  }throw new Denied('booking_invalid');
 }
 private function handoff(Actor $a,array $q,array $v,string $l):array{
  $m=$v['mode'];$x=$v['payload'];
  if($m==='human')return ['code'=>'review','data'=>[]];
  if($a->role==='staff')throw new Denied('booking_forbidden');
  if($m==='conversation'||$m==='advance'){
   if($m==='advance'&&!$this->store->pending($a,$q['request'],$x['id']))throw new Denied('booking_assistance');
   $r=$m==='conversation'?$this->conversation->preview($a,$q['id'],$l,$x):$this->conversation->advance($a,$x['id']);
   return ['code'=>match($r['code']){'assistance_pending'=>'pending','review','insufficient','clarify','unsupported','replay_review'=>'review','blocked'=>'blocked','emergency_911'=>'emergency_911','emergency_poison'=>'emergency_poison',default=>'bridge'},'data'=>$r];
  }
  if($m==='evidence'){$refs=$this->conversation->evidence($a,$x['topic'],$l);return ['code'=>$refs?'bridge':'review','data'=>['references'=>$refs]];}
  $r=$this->safety->preview($a,$m,$x);return ['code'=>$r['code'],'data'=>$r];
 }
 public function respond(Actor $a,string $raw,?int $trustedStaff=null):array{
  $q=BK::request($raw);$c=$this->classifier->classify($q['text'],$q['locale']);$i=$c['intent'];$l=$c['locale'];
  if(($safe=SafetyBridge::check($q))!==null)return $this->composer->make('booking.handoff',$l,$safe);
  if($i===null)return $this->composer->make(null,$l,'unsupported');
  $v=$this->slots($i,$q['slots'],$q['id'],$l);
  if($trustedStaff!==null){BK::n($trustedStaff,1,9007199254740991);if($i!=='booking.availability'||$v['mode']!=='resource')throw new Denied('booking_invalid');}
  $protective=$i==='booking.cancel'||($i==='booking.review'&&$v['decision']==='revoke');
  $ad=$this->store->admit($a,$q,$i,$l,$v,$trustedStaff,$protective);$rev=$ad['revision'];
  if($ad['replay']){if(!$protective)$this->foundation->check($a,$i,$rev);return $this->composer->make($i,$l,'replay');}
  try{
   if(!$protective){$this->foundation->check($a,$i,$rev);
    if((in_array($i,['booking.preview','booking.recurring'],true)&&$v['mode']==='preview')||$i==='booking.dispatch')$this->foundation->admit($a,$q['id'],$i,$l,$rev);
    $this->foundation->check($a,$i,$rev);
   }
   $r=$i==='booking.handoff'?$this->handoff($a,$q,$v,$l):$this->store->execute($a,$q,$i,$l,$v,$trustedStaff,$rev,$protective);
   if($i==='booking.handoff')$this->foundation->check($a,$i,$rev);
   $out=$this->composer->make($i,$l,$r['code'],$r['data']);
  }catch(Denied $e){$this->store->terminal($a,$q['id'],preg_match('/(?:storage|unknown|unavailable|duplicate_request)/',$e->reason)?'unknown':'denied');throw $e;}
  catch(\Throwable){$this->store->terminal($a,$q['id'],'unknown');throw new Denied('booking_route_unknown');}
  $this->store->terminal($a,$q['id'],$out['code']==='pending'?'pending':'complete');return $out;
 }
}
