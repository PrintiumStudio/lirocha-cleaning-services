<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
final class RankingPolicy{
 public static function rank(array $a):array{usort($a,fn($x,$y)=>[-$x['affinity'],$x['plan']['finance']['travel_minutes'],$x['plan']['finance']['distance_hundredths'],$x['resource']]<=>[-$y['affinity'],$y['plan']['finance']['travel_minutes'],$y['plan']['finance']['distance_hundredths'],$y['resource']]);return array_slice($a,0,5);}
}
