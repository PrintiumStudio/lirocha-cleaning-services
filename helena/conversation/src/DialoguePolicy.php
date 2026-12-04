<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/SlotPolicy.php';
final class DialoguePolicy{
 public static function resolve(array $classified,array $slots,?array $context):array{
  $i=$classified['intent'];
  if(!$classified['recognized'])return ['intent'=>'conversation.clarify','code'=>'unsupported','data'=>[],'context'=>null];
  if($i==='conversation.clarify'&&$slots['valid']&&$context!==null){
   if($context['intent']==='knowledge.lookup'&&in_array($context['topic'],['manual','safety'],true))return ['intent'=>'knowledge.lookup','code'=>null,'data'=>['topic'=>$context['topic']],'context'=>null];
   if($context['intent']==='academy.training'&&in_array($context['topic'],SlotPolicy::ACADEMY,true))return ['intent'=>'academy.training','code'=>null,'data'=>['academy'=>$context['topic']],'context'=>null];
  }
  if(!$slots['valid']||$i==='conversation.clarify')return ['intent'=>$i,'code'=>'clarify','data'=>[],'context'=>null];
  return ['intent'=>$i,'code'=>null,'data'=>$slots['data'],'context'=>SlotPolicy::context($i,$slots['data'])];
 }
}
