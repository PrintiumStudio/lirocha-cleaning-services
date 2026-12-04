<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class LifecyclePolicy{
 public const ACTIVE=['proposed','reviewed'];
 public const STATES=['proposed','reviewed','rejected','revoked','cancelled','superseded','expired'];
 public static function next(string $from,string $to):void{
  $allowed=match($from){'proposed'=>['reviewed','rejected','cancelled','superseded','expired'],'reviewed'=>['revoked','cancelled','superseded','expired'],default=>[]};
  if(!in_array($to,$allowed,true))throw new Denied('booking_state');
 }
 public static function current(array $p,string $now):bool{return in_array($p['state'],self::ACTIVE,true)&&strtotime($p['expires_at'])>strtotime($now);}
}
