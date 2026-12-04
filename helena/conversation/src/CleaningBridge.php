<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../cleaning/src/DecisionEngine.php';
require_once __DIR__.'/../../cleaning/src/AcademyBridge.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Cleaning\{DecisionEngine,SkillRegistry,ProductivityEngine,AcademyBridge,InspectionPolicy};
final class CleaningBridge{
 public function __construct(private readonly DecisionEngine $engine){}
 public function preview(Actor $a,array $q,bool $equipment):array{
  $r=$this->engine->preview($a,VC::json($q));
  if(($r['synthetic']??null)!==true||($r['action_authorized']??null)!==false)throw new Denied('conversation_cleaning');
  if($r['status']==='emergency')return ['code'=>$r['contact']==='911'?'emergency_911':'emergency_poison','data'=>[]];
  if($r['status']!=='fixture_preview')return ['code'=>$r['status']==='blocked'?'blocked':'review','data'=>[]];
  $d=['module'=>'HAI-05','skill'=>$q['skill'],'step_count'=>count($r['items']),'estimated_wall_minutes'=>$r['estimate']['estimated_wall_minutes']];
  if($equipment)$d['equipment']=SkillRegistry::get($q['skill'])['equipment'];
  return ['code'=>'cleaning_preview','data'=>$d];
 }
 public static function productivity(array $q):array{
  $p=ProductivityEngine::estimate($q['area_sqft'],$q['rate_sqft_per_hour'],$q['workers'],$q['extra_minutes']);
  return ['code'=>'productivity','data'=>['module'=>'HAI-05','estimate'=>$p]];
 }
 public static function training(string $skill):array{
  $c=AcademyBridge::course($skill);
  return ['code'=>'training','data'=>['module'=>'HAI-05','course'=>$c['code'],'passing_score'=>$c['passing_score'],'practical_required'=>$c['practical_required'],'certification_authorized'=>false]];
 }
 public static function inspect(array $items):array{
  $r=InspectionPolicy::assess($items);return ['code'=>$r['status']==='blocked'?'blocked':'inspection','data'=>['module'=>'HAI-05','score_bps'=>$r['score_bps'],'safety_passed'=>$r['safety_passed'],'work_verified'=>false]];
 }
}
