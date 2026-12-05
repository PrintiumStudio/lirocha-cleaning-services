<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/LocaleRegistry.php';
use Synmeron\Helena\Denied;
final class IntentClassifier{private array $d;function __construct(){$this->d=CM::config('intents')['intents'];if(array_keys($this->d)!==CM::INTENTS)throw new Denied('command_config');foreach($this->d as $v)if(array_keys($v)!==CM::LOCALES)throw new Denied('command_config');}function classify(string $t,?string $l):array{$m=[];foreach($this->d as $i=>$v)foreach($v as $locale=>$w)if(($l===null||$l===$locale)&&in_array(LocaleRegistry::normalize($t),$w,true))$m[]=['intent'=>$i,'locale'=>$locale];return count($m)===1?$m[0]:['intent'=>null,'locale'=>$l??'en-US'];}}
