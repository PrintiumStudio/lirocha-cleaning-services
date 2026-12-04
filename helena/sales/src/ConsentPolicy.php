<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
final class ConsentPolicy{
 public const CHANNELS=['email','sms','phone'];
 public static function channel(mixed $v):string{return SL::one($v,self::CHANNELS);}
 public static function purpose(mixed $v):string{return SL::one($v,['quote_followup']);}
}
