<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\{BK,RecurrencePolicy,BookingPlannerBridge,CalendarPolicy,ConflictPolicy,RouteBridge};
use LiRocha\Core\BookingPlanner;
ck(BookingPlanner::dates('2028-01-31','monthly',3)===['2028-01-31','2028-02-29','2028-03-31'],'leap month-end anchor');
ck(BookingPlanner::dates('2027-01-04','biweekly',3)===['2027-01-04','2027-01-18','2027-02-01'],'biweekly');
deny(fn()=>RecurrencePolicy::dates(['date'=>'2027-03-14','minute'=>150,'count'=>1],'onetime','2027-03-01T00:00:00Z'),'booking_date');
deny(fn()=>RecurrencePolicy::dates(['date'=>'2027-11-07','minute'=>90,'count'=>1],'onetime','2027-11-01T00:00:00Z'),'booking_date');
deny(fn()=>RecurrencePolicy::dates(['date'=>'2027-03-14','minute'=>540,'count'=>2],'onetime','2027-03-01T00:00:00Z'),'booking_date');
$proof=['frequency'=>'weekly','window'=>'flexible','price_cents'=>16036,'quote'=>['input'=>['crew'=>2,'travel_minutes'=>30,'distance_hundredths'=>1200],'result'=>['decision'=>'eligible_for_review','proposed_price_cents'=>16036,'minimum_price_cents'=>16036,'margin_bps'=>3000,'target_bps'=>3000,'onsite_minutes'=>43]]];
$r=RouteBridge::units(candidate(uid())['route']);$b=BookingPlannerBridge::slots(['date'=>'2027-03-07','minute'=>540,'count'=>2],$proof,cap(),$r,'2027-03-01T00:00:00Z');
ck(count($b['slots'])===2&&str_ends_with($b['slots'][0]['starts_at'],'-05:00')&&str_ends_with($b['slots'][1]['starts_at'],'-04:00'),'same wall time across DST');
ck(strtotime($b['slots'][0]['occupied_until'])-strtotime($b['slots'][0]['occupied_from'])===67*60,'both legs and buffers');
deny(fn()=>BookingPlannerBridge::slots(['date'=>'2027-03-07','minute'=>700,'count'=>2],$proof,cap(),$r,'2027-03-01T00:00:00Z'),'booking_capacity');
ck(!ConflictPolicy::overlap(1,2,2,3)&&ConflictPolicy::overlap(1,3,2,4),'half-open');
$cal=['date'=>'2027-03-07','complete'=>true,'as_of'=>'2027-03-01T00:00:00Z','intervals'=>[['start'=>500,'end'=>535,'kind'=>'shared']]];
ck(CalendarPolicy::blocked(CalendarPolicy::validate($cal),$b['slots'][0],true),'shared conflict');
deny(fn()=>CalendarPolicy::fresh($cal,'2027-03-01T00:15:00Z'),'booking_calendar');
$cal['complete']=false;deny(fn()=>CalendarPolicy::fresh($cal,'2027-03-01T00:00:01Z'),'booking_calendar');
echo "Actual recurrence/DST/month-end/round-trip/break logic and explicit fresh calendar: PASS\n";

