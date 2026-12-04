<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\{Actor,Denied};
final class ReviewPolicy{
 public static function check(Actor $a,array $p,string $decision):void{
  BK::owner($a);BK::one($decision,['inspect','approve','reject','revoke']);
  if((int)$p['reviewer_id']!==$a->id||(int)$p['owner_id']===$a->id)throw new Denied('booking_reviewer');
  if($decision==='inspect'&&!in_array($p['state'],['proposed','reviewed'],true))throw new Denied('booking_state');
  if(in_array($decision,['approve','reject'],true)&&$p['state']!=='proposed')throw new Denied('booking_state');
  if($decision==='revoke'&&$p['state']!=='reviewed')throw new Denied('booking_state');
 }
}
