<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once '/app/src/BookingPlanner.php';
require_once '/app/src/ProfitIntelligence.php';
use LiRocha\Core\BookingPlanner;
use Synmeron\Helena\Denied;
final class CapacityPolicy{
 public static function validate(array $v):array{try{return BookingPlanner::capacity((object)$v);}catch(\Throwable){throw new Denied('booking_capacity');}}
}
