<?php
declare(strict_types=1);
namespace Synmeron\Helena;
final class SkillBridge {
 // Contract only; no class/URL chosen by caller, no Core call or capability token.
 public static function describe(string $skill,Actor $a):array{
  if($a->role!=='owner'||!in_array($skill,Contract::SKILLS,true))throw new Denied('forbidden');
  return ['skill'=>$skill,'mode'=>'read_preview_contract','executed'=>false,'action_authorized'=>false];
 }
}
