<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class CircuitBreaker{
 public static function validate(array $r,int $reserved):array{
  if(array_keys($r)!==['outcome','tokens','retry_after']||!in_array($r['outcome'],['success','safe_failure','rate_limited','unknown'],true)||!is_int($r['tokens'])||$r['tokens']<0||$r['tokens']>$reserved||!is_int($r['retry_after'])||$r['retry_after']<0||$r['retry_after']>60)throw new Denied('provider_invalid');
  if($r['outcome']!=='success'&&$r['tokens']!==0)throw new Denied('provider_invalid');
  return $r;
 }
}
