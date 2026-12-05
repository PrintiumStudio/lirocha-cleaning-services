<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/SalesBridge.php';require_once __DIR__.'/BookingBridge.php';require_once __DIR__.'/CoreFixtureBridge.php';require_once __DIR__.'/SnapshotPolicy.php';
use Synmeron\Helena\Actor;
use PDO;
final class MetricEngine{static function collect(PDO $db,Actor $a,array $w,array $ds,string $now,callable $source):array{$o=[];foreach($ds as $d){if(in_array($d,['sales','booking'],true)){$m=$d==='sales'?SalesBridge::report($db,$a,$w,$now):BookingBridge::report($db,$a,$w,$now);$o[$d]=['kind'=>'synthetic_helena_ledger','revision'=>0,'captured_at'=>$now,'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($now)+900),'status'=>'current','period'=>$w,'metrics'=>$m,'hash'=>CM::hash([$d,$w,$m])];}else{$r=$source($d);if(!$r){$o[$d]=['kind'=>'synthetic_core_contract_fixture','revision'=>0,'captured_at'=>$now,'expires_at'=>$now,'status'=>'unavailable','period'=>[],'metrics'=>[],'hash'=>CM::hash([$d,'unavailable'])];continue;}$r['status']=SnapshotPolicy::status($r,$now);$o[$d]=$r;}}return $o;}}
