<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
final class LocaleRegistry{
 public static function normalize(string $s):string{
  // No language model or external translator. Explicitly supported aliases only.
  return strtolower(trim(preg_replace('/\s+/u',' ',$s)??''));
 }
 public static function choose(?string $given,array $matches,string $fallback='en-US'):string{
  if($given!==null)return VC::one($given,VC::LOCALES);
  $l=array_values(array_unique(array_column($matches,'locale')));
  return count($l)===1?$l[0]:VC::one($fallback,VC::LOCALES);
 }
}
