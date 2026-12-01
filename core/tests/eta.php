<?php
declare(strict_types=1);
use LiRocha\Core\{SmartETA,RoadRouting};
require __DIR__.'/../src/SmartETA.php';
$n=0;
function checkE(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS ETA: $label\n";}
$now=time();
$s=['status'=>'en_route','fix_at'=>gmdate('c',$now-2),'ends_at'=>gmdate('c',$now+3600),'lat'=>42.9956,'lon'=>-71.4548,'dest_lat'=>42.7654,'dest_lon'=>-71.4676,'accuracy'=>10];
$empty=SmartETA::unavailable();
if(($argv[1]??'')==='--unavailable'){
 checkE(SmartETA::estimate($s)===$empty,'actual stopped engine returns no ETA');exit;
}
$r=SmartETA::estimate($s);
checkE(is_int($r['eta_minutes'])&&$r['eta_minutes']>0&&$r['eta_minutes']<60,'actual OSRM driving estimate');
checkE($r['eta_road_miles']>10&&$r['eta_road_miles']<40,'actual road distance in miles');
checkE($r['eta_source']==='local_osrm_car_profile'&&!$r['eta_traffic_live'],'honest source and traffic metadata');
checkE($r['eta_valid_for_seconds']>0&&$r['eta_valid_for_seconds']<=10,'bounded freshness');
checkE(abs(strtotime($r['eta_arrival_at'])-time()-60*$r['eta_minutes'])<=2,'UTC arrival estimate');
foreach(['scheduled','arrived','in_progress','completed','stopped'] as $status)checkE(SmartETA::estimate(array_replace($s,['status'=>$status]))===$empty,'no ETA '.$status);
foreach(['fix_at'=>gmdate('c',$now-61),'ends_at'=>gmdate('c',$now-1),'accuracy'=>101,'lat'=>null,'lon'=>-120] as $key=>$value)checkE(SmartETA::estimate(array_replace($s,[$key=>$value]))===$empty,'reject invalid '.$key);
checkE(SmartETA::estimate(array_replace($s,['fix_at'=>gmdate('c',$now+60)]))===$empty,'future fix rejected');
checkE(SmartETA::estimate(array_replace($s,['dest_lat'=>42.4,'dest_lon'=>-70.0]))===$empty,'unreachable destination has no estimate');
$near=SmartETA::estimate(array_replace($s,['dest_lat'=>$s['lat'],'dest_lon'=>$s['lon']]));
checkE($near['eta_minutes']===1&&$near['eta_road_miles']===0,'same snapped point is not automatic arrival');
putenv('LR_ROAD_ROUTING=0');checkE(SmartETA::estimate($s)===$empty,'routing disabled');putenv('LR_ROAD_ROUTING=1');
echo "Smart ETA: $n checks PASS\n";
