<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../src/SkillBridge.php';
require_once '/app/src/FinanceLedger.php';
require_once '/app/src/AcademyPolicy.php';
use Synmeron\Helena\{Actor,SkillBridge,Denied};
use LiRocha\Core\{AcademyPolicy,FinanceLedger};
final class AcademyBridge{
 public static function course(string $skill):array{
  foreach(AcademyPolicy::catalog() as $c)if($c['skill']===$skill)return ['code'=>$c['code'],'skill'=>$c['skill'],'passing_score'=>$c['passing_score'],'practical_required'=>$c['practical_required'],'questions'=>AcademyPolicy::publicQuestions($c['questions']),'synthetic'=>true,'certification_authorized'=>false];
  throw new Denied('academy_unverified');
 }
 public static function assessment(string $skill,object $answers,int $threshold):array{
  SC::n($threshold,80,100);
  foreach(AcademyPolicy::catalog() as $c)if($c['skill']===$skill){
   try{$r=AcademyPolicy::score($c['questions'],$answers,max($threshold,$c['passing_score']));}catch(\Throwable){throw new Denied('academy_invalid');}
   return ['passed'=>$r['passed'],'safety_passed'=>$r['safety_passed'],'synthetic'=>true,'certification_authorized'=>false];
  }throw new Denied('academy_unverified');
 }
 public static function aggregate(Actor $a,array $v):array{
  SkillBridge::describe('academy-coach',$a);$v=SC::ordered($v,['metrics','partial','as_of','employment_decisions_authorized']);
  if($v['employment_decisions_authorized']!==false||$v['partial']!==false||!is_array($v['metrics']))throw new Denied('academy_unverified');
  try{FinanceLedger::date($v['as_of']);}catch(\Throwable){throw new Denied('academy_unverified');}
  if($v['as_of']!==FinanceLedger::today())throw new Denied('academy_unverified');
  $m=SC::ordered($v['metrics'],['courses','valid_certificates','expiring_certificates','practical_pending','recommendation_count']);
  foreach($m as $n)SC::n($n,0,1000000);
  return ['metrics'=>$m,'as_of'=>$v['as_of'],'synthetic'=>true,'individual_qualification_verified'=>false,'employment_decisions_authorized'=>false];
 }
}
