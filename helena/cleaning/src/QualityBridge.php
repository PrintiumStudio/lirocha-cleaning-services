<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/AcademyBridge.php';
use Synmeron\Helena\{Actor,SkillBridge,Denied};
use LiRocha\Core\AcademyPolicy;
final class QualityBridge{
 public static function aggregate(Actor $a,array $v):array{
  SkillBridge::describe('quality-inspector',$a);$v=SC::ordered($v,['metrics','partial','days']);
  if($v['partial']!==false||!is_array($v['metrics']))throw new Denied('quality_unverified');SC::n($v['days'],30,90);if(!in_array($v['days'],[30,90],true))throw new Denied('quality_unverified');
  $m=SC::ordered($v['metrics'],['inspections','finalized','rework_count','open_corrections','overdue_corrections','rework_bps','average_score_bps']);
  foreach($m as $k=>$n){if(in_array($k,['rework_bps','average_score_bps'],true)){if($n!==null)SC::n($n,0,10000);}else SC::n($n,0,1000000);}
  if($m['finalized']>$m['inspections']||$m['rework_count']>$m['finalized']||$m['overdue_corrections']>$m['open_corrections'])throw new Denied('quality_unverified');
  return ['metrics'=>$m,'days'=>$v['days'],'synthetic'=>true,'employment_decisions_authorized'=>false];
 }
 public static function training(string $category,string $reason):string{
  SC::one($category,['safety','room:dust','room:edges','room:delicate','bath:fixture','kitchen:counter','general']);
  SC::one($reason,['safety','residue','missed_task','other']);return AcademyPolicy::qualitySkill($category,$reason);
 }
}
