<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../chemical/src/Contracts.php';
require_once __DIR__.'/../../cleaning/src/Contracts.php';
require_once __DIR__.'/../../cleaning/src/InspectionPolicy.php';
use Synmeron\Helena\Denied;
use Synmeron\Helena\Chemical\CC;
use Synmeron\Helena\Cleaning\{SC,InspectionPolicy};
final class SlotPolicy{
 public const ACADEMY=['fundamentals','chemical_safety','residential','deep_cleaning','equipment','quality','customer','operations','turnover','leadership'];
 public static function parse(string $intent,array $s,string $id,string $locale):array{
  $key=match($intent){'knowledge.lookup'=>'topic','research.request'=>'template','chemical.safety'=>'chemical','cleaning.sop','cleaning.equipment'=>'cleaning','cleaning.productivity'=>'productivity','academy.training'=>'academy','quality.inspect'=>'inspection',default=>null};
  if($key===null)return ['valid'=>$s===[],'data'=>[]];
  if(array_keys($s)!==[$key])return ['valid'=>false,'data'=>[]];
  $v=$s[$key];
  try{
   if($key==='topic'||$key==='template')$v=VC::one($v,['manual','safety']);
   elseif($key==='academy')$v=VC::one($v,self::ACADEMY);
   else{
    if(!is_array($v))throw new Denied('conversation_invalid');
    if($key==='chemical'){
     if(array_key_exists('id',$v)||array_key_exists('locale',$v)||array_key_exists('assist',$v))throw new Denied('conversation_invalid');
     $v=CC::request(VC::json(['id'=>VC::child($id,'chemical'),'locale'=>$locale,'assist'=>false]+$v));
    }elseif($key==='cleaning'){
     if(array_key_exists('id',$v)||array_key_exists('locale',$v))throw new Denied('conversation_invalid');
     $v=SC::request(VC::json(['id'=>VC::child($id,'cleaning'),'locale'=>$locale]+$v));
    }elseif($key==='productivity'){
     $v=VC::ordered($v,['area_sqft','rate_sqft_per_hour','workers','extra_minutes']);
     VC::n($v['area_sqft'],1,100000);VC::n($v['rate_sqft_per_hour'],1,10000);VC::n($v['workers'],1,20);VC::n($v['extra_minutes'],1,1440);
    }elseif($key==='inspection'){
     $v=VC::ordered($v,array_keys(InspectionPolicy::CRITERIA));InspectionPolicy::assess($v);
    }
   }
   return ['valid'=>true,'data'=>[$key=>$v]];
  }catch(\Throwable){return ['valid'=>false,'data'=>[]];}
 }
 public static function context(string $intent,array $s):?array{
  // Only harmless explicit topic/course codes; never carry safety, equipment or permission assertions.
  return match($intent){
   'knowledge.lookup'=>isset($s['topic'])?['intent'=>$intent,'topic'=>$s['topic']]:null,
   'academy.training'=>isset($s['academy'])?['intent'=>$intent,'topic'=>$s['academy']]:null,default=>null};
 }
}
