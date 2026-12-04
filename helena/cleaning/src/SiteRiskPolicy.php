<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/SkillRegistry.php';
final class SiteRiskPolicy{
 public static function reason(array $q):?string{
  if($q['hazard']!=='none')return 'site_hazard_review';
  if(in_array($q['site'],['hospital','post_construction'],true)||in_array($q['skill'],['healthcare_environment','post_construction','floor_equipment','carpet_upholstery'],true))return 'specialist_site_review';
  return null;
 }
}
