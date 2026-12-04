<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
final class MixingGuard{
 public static function reason(array $q):?string{
  if(in_array($q['mix'],['product','unknown'],true))return 'product_mixture_prohibited';
  if($q['residue']!=='none')return 'residue_unverified';
  return null;
 }
}
