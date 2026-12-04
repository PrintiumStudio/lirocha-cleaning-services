<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../conversation/src/LocaleRegistry.php';
final class LocaleRegistry{
 public static function normalize(string $s):string{return \Synmeron\Helena\Conversation\LocaleRegistry::normalize($s);}
}
