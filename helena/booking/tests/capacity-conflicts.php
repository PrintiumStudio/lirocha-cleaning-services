<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\BK;
$s=bookings();$e=bookEngine($s);$a=actor(65);$b=actor(66);$sale=sold($a,$b);$sp=spec(8);$property=uid();$rid=requestBooking($e,$a,$sale,$sp,$property);$res=setupResource($e,$a,$sp['date']);$c=candidate($res);
$other=setupResource($e,$a,$sp['date'],2,null,[['start'=>500,'end'=>620,'kind'=>'busy']],false);
$r=br($e,$a,bq($rid,'booking preview',['mode'=>'preview','candidates'=>[$c,candidate($other)]]),'options')['data'];
ck(count($r['options'])===1&&$r['options'][0]['resource']===$res&&$r['rejected'][0]['reason']==='booking_conflict','busy interval rejects only blocked resource');
$p=saveBooking($e,$a,$b,$rid,$c,$r['options'][0]['sha256']);
$d=actor(76);$sale2=sold($d,$b);$rid2=requestBooking($e,$d,$sale2,$sp,$property);$res2=setupResource($e,$d,$sp['date']);$r=previewBooking($e,$d,$rid2,candidate($res2));
ck(!$r['options']&&$r['rejected'][0]['reason']==='booking_conflict','same synthetic property cross-owner conflict');
calendar($e,$d,$res2,$sp['date'],1,[['start'=>500,'end'=>620,'kind'=>'shared']]);
$r=br($e,$a,bq($rid,'booking status',['mode'=>'status','proposal'=>$p['proposal']]),'status');ck(!$r['data']['current'],'shared calendar invalidates existing preview across owners');
calendar($e,$d,$res2,$sp['date'],2,[],false);
$r=br($e,$a,bq($rid,'booking status',['mode'=>'status','proposal'=>$p['proposal']]),'status');ck(!$r['data']['current'],'incomplete latest evidence never clears prior uncertainty');
br($e,$a,bq($rid,'cancel proposal',['proposal'=>$p['proposal']]),'cancelled');
echo "Busy resource, same-property cross-owner conflict, shared blocker, incomplete calendar and cancellation: PASS\n";
