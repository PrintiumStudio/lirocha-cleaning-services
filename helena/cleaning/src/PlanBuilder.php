<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/SopPolicy.php';
require_once __DIR__.'/ProductivityEngine.php';
final class PlanBuilder{
 public static function build(array $method,array $q,string $chemical):array{
  SopPolicy::validate($method['steps']);
  $items=[];foreach($method['steps'] as $i=>$s)$items[]=['ordinal'=>$i+1,'code'=>$s['code'],'stage'=>$s['stage'],'zone'=>$s['zone'],'requires'=>$s['requires'],'mandatory'=>$s['mandatory'],'stop_on_issue'=>$s['stop_on_issue'],'chemical_gate'=>$s['code']==='chemical_gate'?$chemical:'not_applicable','executed'=>false];
  return ['items'=>$items,'estimate'=>ProductivityEngine::estimate($q['area_sqft'],$q['rate_sqft_per_hour'],$q['workers'],$q['extra_minutes']),'synthetic'=>true,'action_authorized'=>false];
 }
}
