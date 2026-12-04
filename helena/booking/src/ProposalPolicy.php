<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ProposalPolicy{
 public static function digest(array $snapshot):string{return BK::digest($snapshot);}
 public static function verify(array $snapshot,string $hash):void{if(!hash_equals(self::digest($snapshot),$hash))throw new Denied('booking_integrity');}
 public static function redacted(array $snapshot):array{return ['resource'=>$snapshot['resource'],'spec'=>$snapshot['spec'],'slots'=>$snapshot['slots'],'expires_at'=>$snapshot['expires_at'],'availability_confirmed'=>false,'booking_authorized'=>false];}
}
