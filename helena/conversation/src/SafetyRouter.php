<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/LocaleRegistry.php';
require_once __DIR__.'/../../chemical/src/ExposurePolicy.php';
require_once __DIR__.'/../../chemical/src/MixingGuard.php';
use Synmeron\Helena\Chemical\{ExposurePolicy,MixingGuard};
final class SafetyRouter{
 public static function check(array $q):?string{
  // Conservative limited tripwires, not an exposure classifier. Structured flags take priority.
  $text=LocaleRegistry::normalize($q['text']);$exposure='none';$mix='none';$residue='none';$hazard=false;
  foreach(['chemical','cleaning'] as $k){
   $v=$q['slots'][$k]??null;if(!is_array($v))continue;
   $e=$v['exposure']??'none';if($e==='severe')$exposure='severe';elseif($exposure!=='severe'&&in_array($e,['exposed','spill','symptoms'],true))$exposure=$e;
   if(in_array($v['mix']??null,['product','unknown'],true))$mix='unknown';
   if(in_array($v['residue']??null,['other_product','unknown'],true))$residue='unknown';
   if(isset($v['hazard'])&&$v['hazard']!=='none')$hazard=true;
  }
  if(preg_match('/\b(?:cannot breathe|can.t breathe|difficulty breathing|unconscious|não consigo respirar|nao consigo respirar|falta de ar|no puedo respirar|dificultad para respirar|inconsciente)\b/u',$text))$exposure='severe';
  if($exposure==='none'&&preg_match('/(?:chemical exposure|poisoned|exposição química|exposicao quimica|intoxicação|intoxicación|exposición química)/u',$text))$exposure='exposed';
  $h=ExposurePolicy::handoff(['exposure'=>$exposure]);if($h!==null)return $h['contact']==='911'?'emergency_911':'emergency_poison';
  if(preg_match('/(?:mix bleach|mix chemicals|misturar|misture|mezclar|mezcla|bleach and vinegar|água sanitária.*vinagre|lejía.*vinagre)/u',$text))$mix='unknown';
  if(MixingGuard::reason(['mix'=>$mix,'residue'=>$residue])!==null)return 'blocked';
  if($hazard)return 'review';return null;
 }
}
