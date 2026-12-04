<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\{CoverageBridge,RouteBridge,RankingPolicy};
use LiRocha\Core\RoutePlanner;
$r=RouteBridge::units(candidate(uid(),['out_seconds'=>3600])['route']);ck(CoverageBridge::assess(cov(),'Manchester',$r)==='within_supplied_inputs_only','60 min');
$r=RouteBridge::units(candidate(uid(),['out_seconds'=>3601])['route']);ck(CoverageBridge::assess(cov(),'Manchester',$r)==='outside_time','61 min');
$r=RouteBridge::units(candidate(uid(),['air_tenths'=>null])['route']);ck(CoverageBridge::assess(cov(['mode'=>'air']),'Manchester',$r)==='manual_review_coordinates','missing air evidence');
deny(fn()=>CoverageBridge::both(cov(),cov(['included'=>['Bedford']]),'Manchester',$r),'booking_coverage');
deny(fn()=>RouteBridge::units(candidate(uid(),['in_seconds'=>0])['route']),'booking_invalid');
$c=['candidate'=>['job_id'=>2,'duration_minutes'=>43,'price_cents'=>16036],'days'=>[['date'=>spec()['date'],'visits'=>[['job_id'=>1,'start'=>540,'end'=>600]],'blocked'=>false]]];
$legs=[];foreach(RoutePlanner::required($c['days'],2) as $l)$legs[]=$l+['minutes'=>10,'tenths_mile'=>5];
$v=['context'=>$c,'input'=>['state'=>'NH','work_start'=>420,'work_end'=>1080,'lunch_start'=>720,'lunch_end'=>780,'buffer_minutes'=>2,'cost_cents_per_mile'=>100,'legs'=>$legs]];
$x=RouteBridge::insertion($v);ck(count($x['recommendations'])===1&&$x['schedule_modified']===false,'actual single crew insertion');
array_pop($v['input']['legs']);deny(fn()=>RouteBridge::insertion($v),'booking_matrix');
echo "Actual ServiceAreas and RoutePlanner, directional limits, conservative rounding, complete matrix: PASS\n";

