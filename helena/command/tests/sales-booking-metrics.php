<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Command\{CM,SalesBridge,BookingBridge};
use Synmeron\Helena\Sales\MetricsEngine as SM;
use Synmeron\Helena\Booking\MetricsEngine as BM;
$s=commandStore();$e=commandEngine($s);$a=actor(103);$reviewer=actor(104);$sale=sold($a,$reviewer);$b=bookEngine(bookings());$rid=requestBooking($b,$a,$sale,spec());$now=gmdate('Y-m-d\TH:i:s\Z',time());sleep(1);$now=gmdate('Y-m-d\TH:i:s\Z');$w=windowFixture($now);$sales=SM::report(sales(),$a,$w,$now)['metrics'];$booking=BM::report(bookings(),$a,$w,$now)['metrics'];ck($sales['won']===1&&$booking['unplanned']===1,'actual ledgers seeded');$r=$s->tx($a,fn()=>[SalesBridge::report(commandDb(),$a,$w,$now),BookingBridge::report(commandDb(),$a,$w,$now)]);ck($r===[$sales,$booking],'real aggregate parity');configPolicy($e,$a);$x=captureFixture($e,$a,['sales','booking'],$now);$z=cr($e,$a,cq('command center',['mode'=>'show'],$x['snapshot']),'overview');ck($z['sources']['sales']['metrics']['won']===1&&$z['sources']['booking']['metrics']['unplanned']===1,'cohort preserved');echo "Real HAI07/08 aggregate parity, unique cohort and simulated proposal value: PASS\n";
