<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/LocaleRegistry.php';
use Synmeron\Helena\Denied;
final class IntentClassifier{
 private array $aliases;
 public function __construct(){
  $this->aliases=SL::config('intents')['intents']??[];
  if(array_keys($this->aliases)!==SL::INTENTS)throw new Denied('sales_config');
  $seen=[];foreach($this->aliases as $intent=>$langs){
   if(array_keys($langs)!==SL::LOCALES)throw new Denied('sales_config');
   foreach($langs as $l=>$words)foreach($words as $w){if(!is_string($w)||$w!==LocaleRegistry::normalize($w)||isset($seen[$l][$w]))throw new Denied('sales_config');$seen[$l][$w]=true;}
  }
 }
 public function classify(string $s,?string $locale):array{
  $n=LocaleRegistry::normalize($s);$matches=[];
  foreach($this->aliases as $i=>$langs)foreach($langs as $l=>$words)if(($locale===null||$locale===$l)&&in_array($n,$words,true))$matches[]=['intent'=>$i,'locale'=>$l];
  return count($matches)===1?$matches[0]:['intent'=>null,'locale'=>$locale??'en-US'];
 }
}
