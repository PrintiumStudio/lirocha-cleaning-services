<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
final class ConflictPolicy{
 public static function overlap(int $a,int $b,int $c,int $d):bool{return $a<$d&&$c<$b;}
}
