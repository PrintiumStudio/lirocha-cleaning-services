<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ConversionPolicy{
 public static function check(string $outcome,string $evidence):string{
  SL::one($outcome,['won','lost']);
  if($evidence!==($outcome==='won'?'synthetic_acceptance':'synthetic_decline'))throw new Denied('sales_outcome_evidence');
  return $outcome==='won'?'simulated_won':'simulated_lost';
 }
}
