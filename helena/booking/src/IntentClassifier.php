<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/LocaleRegistry.php';
use Synmeron\Helena\Denied;
final class IntentClassifier{
 private array $aliases;
 public function __construct(){
  $this->aliases=BK::config('intents')['intents']??[];if(array_keys($this->aliases)!==BK::INTENTS)throw new Denied('booking_config');$seen=[];
  foreach($this->aliases as $i=>$langs){if(array_keys($langs)!==BK::LOCALES)throw new Denied('booking_config');foreach($langs as $l=>$words)foreach($words as $w){if($w!==LocaleRegistry::normalize($w)||isset($seen[$l][$w]))throw new Denied('booking_config');$seen[$l][$w]=true;}}
 }
 public function classify(string $text,?string $locale):array{
  $matches=[];$n=LocaleRegistry::normalize($text);foreach($this->aliases as $i=>$langs)foreach($langs as $l=>$words)if(($locale===null||$locale===$l)&&in_array($n,$words,true))$matches[]=['intent'=>$i,'locale'=>$l];
  return count($matches)===1?$matches[0]:['intent'=>null,'locale'=>$locale??'en-US'];
 }
}
