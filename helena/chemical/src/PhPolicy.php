<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class PhPolicy{
 public static function fixture(string $kind):array{return $kind==='unknown_ph'?['state'=>'unknown','low_milli'=>null,'high_milli'=>null,'context'=>null,'temperature_c'=>null]:['state'=>'reported','low_milli'=>6900,'high_milli'=>7100,'context'=>'synthetic_as_supplied','temperature_c'=>20];}
 public static function classify(array $p):string{
  if(($p['state']??null)!=='reported')return 'ph_unknown';
  if(!is_int($p['low_milli']??null)||!is_int($p['high_milli']??null)||$p['low_milli']>$p['high_milli']||($p['context']??null)!=='synthetic_as_supplied')return 'ph_unknown';
  if($p['low_milli']<0||$p['high_milli']>14000)return 'ph_outside_fixture_domain';
  return 'ph_recorded'; // no safety or compatibility inference
 }
}
