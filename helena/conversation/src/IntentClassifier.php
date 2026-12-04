<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/LocaleRegistry.php';
use Synmeron\Helena\Denied;
final class IntentClassifier{
 private array $aliases;
 public function __construct(){
  $r=VC::config('intents');$this->aliases=$r['intents']??[];
  if(array_keys($this->aliases)!==VC::INTENTS)throw new Denied('conversation_config');
  $seen=[];foreach($this->aliases as $intent=>$langs){
   if(array_keys($langs)!==VC::LOCALES)throw new Denied('conversation_config');
   foreach($langs as $l=>$words)foreach($words as $word){
    if(!is_string($word)||$word!==LocaleRegistry::normalize($word)||isset($seen[$l][$word]))throw new Denied('conversation_config');$seen[$l][$word]=true;
   }
  }
 }
 public function classify(string $text,?string $locale,string $fallback='en-US'):array{
  $n=LocaleRegistry::normalize($text);$matches=[];
  foreach($this->aliases as $i=>$langs)foreach($langs as $l=>$words)if(in_array($n,$words,true))$matches[]=['intent'=>$i,'locale'=>$l];
  $l=LocaleRegistry::choose($locale,$matches,$fallback);
  $eligible=array_values(array_filter($matches,fn($x)=>$x['locale']===$l));
  if(count($eligible)!==1||($locale===null&&count(array_unique(array_column($matches,'locale')))>1))return ['intent'=>'conversation.clarify','locale'=>$l,'recognized'=>false];
  return ['intent'=>$eligible[0]['intent'],'locale'=>$l,'recognized'=>true];
 }
}
