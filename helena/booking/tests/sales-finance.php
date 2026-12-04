<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\{BK,SalesBridge,FinancePolicy,RouteBridge};
$s=bookings();$e=bookEngine($s);$a=actor(63);$b=actor(64);$p=sold($a,$b,'onetime',false);$bridge=new SalesBridge(bookingDb());deny(fn()=>$bridge->proof($a->id,$p['op'],$p['proposal'],$s->now()),'booking_sales_stale');winSale($a,$p);$proof=$bridge->proof($a->id,$p['op'],$p['proposal'],$s->now());
ck($proof['price_cents']===16036&&$proof['quote']['result']['onsite_minutes']===43,'actual HAI07 accepted cents and duration');
$r=RouteBridge::units(candidate(uid())['route']);$f=FinancePolicy::check($proof,cap(),$r);ck($f['travel_minutes']===24&&$f['distance_hundredths']===100,'actual units and quote budget');
deny(fn()=>FinancePolicy::check($proof,cap(['crew'=>1]),$r),'booking_finance');
deny(fn()=>FinancePolicy::check($proof,cap(['buffer_minutes'=>6]),$r),'booking_finance');
$x=$r;$x['out_tenths']=120;deny(fn()=>FinancePolicy::check($proof,cap(),$x),'booking_finance');
$x=$proof;$x['quote']['result']['proposed_price_cents']=16035;$x['price_cents']=16035;deny(fn()=>FinancePolicy::check($x,cap(),$r),'booking_finance');
deny(fn()=>$bridge->proof(999,$p['op'],$p['proposal'],$s->now()),'booking_sales_stale');
deny(fn()=>$bridge->proof($a->id,$p['op'],$p['proposal'],gmdate('Y-m-d\TH:i:s\Z',time()+90000)),'booking_sales_stale');
$rid=requestBooking($e,$a,$p,spec());ck($s->q('SELECT sales_sha256 FROM booking.booking_requests WHERE id=?',[$rid])->fetchColumn()===$proof['proof_sha256'],'bound current proof');
echo "Actual HAI07 synthetic acceptance, exact price, crew/paid travel/distance margin and stale proof: PASS\n";

