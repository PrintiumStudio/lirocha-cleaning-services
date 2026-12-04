<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/RouteBridge.php';
use Synmeron\Helena\Denied;
final class FinancePolicy{
 public static function check(array $proof,array $cap,array $route):array{
  $q=$proof['quote'];$in=$q['input'];$r=$q['result'];$travel=$route['out_minutes']+$route['in_minutes']+2*$cap['buffer_minutes'];$distance=10*($route['out_tenths']+$route['in_tenths']);
  if($cap['crew']<$in['crew']||$travel>$in['travel_minutes']||$distance>$in['distance_hundredths']||$r['decision']!=='eligible_for_review'||$r['proposed_price_cents']!==$proof['price_cents']||$r['proposed_price_cents']<$r['minimum_price_cents']||$r['margin_bps']<$r['target_bps'])throw new Denied('booking_finance');
  return ['onsite_minutes'=>$r['onsite_minutes'],'crew'=>$in['crew'],'travel_minutes'=>$travel,'distance_hundredths'=>$distance,'quote_sha256'=>BK::digest($q)];
 }
}
