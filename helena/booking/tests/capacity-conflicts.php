<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\BK;
$s=bookings();$e=bookEngine($s);$a=actor(65);$b=actor(66);$sale=sold($a,$b);$sp=spec();$rid=requestBooking($e,$a,$sale,$sp);$res=setupResource($e,$a,$sp['date']);$c=candidate($res);
$other=setupResource($e,$a,$sp['date'],2,null,[['start'=>500,'end'=>620,'kind'=>'shared']],false);
// Shared block from any resource suppresses both candidates, without leaking owner details.
$r=previewBooking($e,$a,$rid,$c);ck(!$r['options']&&$r['rejected'][0]['reason']==='booking_conflict','shared busy blocks otherwise eligible resource');
// Change only the fixture's own calendar; no widening of real availability.
calendar($e,$a,$other,$sp['date'],1,[]);
$proof=(new \Synmeron\Helena\Booking\SalesBridge(bookingDb()))->proof($a->id,$sale['op'],$sale['proposal'],$s->now());
ck($proof['quote']['result']['onsite_minutes']===43,'proof still current');
ck($s->q('SELECT max(version) FROM booking.booking_calendar WHERE resource_id=?',[$other])->fetchColumn()==2,'calendar version advanced');
echo "Shared synthetic calendar conflict, immutable evidence update: PASS\n";

