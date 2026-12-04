<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/SkillRegistry.php';
final class MethodCatalog{
 public static function fixture(string $id):array{
  $r=SkillRegistry::get($id);
  $steps=[
   ['code'=>'scope_check','stage'=>'prepare','zone'=>'scope','requires'=>[],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'safety_check','stage'=>'safety','zone'=>'scope','requires'=>['scope_check'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'equipment_check','stage'=>'prepare','zone'=>'tools','requires'=>['safety_check'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'separate_clean_used','stage'=>'prepare','zone'=>'segregation','requires'=>['equipment_check'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'chemical_gate','stage'=>'safety','zone'=>'scope','requires'=>['separate_clean_used'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>$r['focus'],'stage'=>'method_review','zone'=>'assigned','requires'=>['chemical_gate'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'surface_check','stage'=>'method_review','zone'=>'assigned','requires'=>[$r['focus']],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'quality_check','stage'=>'inspect','zone'=>'assigned','requires'=>['surface_check'],'mandatory'=>true,'stop_on_issue'=>true],
   ['code'=>'supervisor_review','stage'=>'handoff','zone'=>'scope','requires'=>['quality_check'],'mandatory'=>true,'stop_on_issue'=>true]
  ];
  return ['skill'=>$r,'steps'=>$steps,'equipment'=>['category'=>$r['equipment'],'requires_manual'=>true,'requires_training'=>true,'scope'=>'inspection_only'],'synthetic'=>true];
 }
 public static function context(array $s,array $q):bool{
  if($s['site']!==$q['site']||$q['purpose']!=='cleaning'||$q['finish']==='unknown')return false;
  return match($s['surface']){
   'general'=>true,'restricted'=>false,'glass'=>$q['surface']==='glass','steel'=>$q['surface']==='steel',
   'wood_laminate'=>in_array($q['surface'],['wood','laminate'],true),'tile'=>in_array($q['surface'],['ceramic','porcelain'],true),'stone'=>in_array($q['surface'],['marble','granite','quartz'],true),'textile'=>in_array($q['surface'],['carpet','upholstery'],true),default=>false};
 }
}
