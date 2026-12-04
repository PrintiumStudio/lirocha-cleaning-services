<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
final class EquipmentPolicy{
 public static function reason(array $requirement,array $e):?string{
  if(!$e['available']||$e['condition']!=='sound')return 'equipment_unverified';
  if($e['category']!==$requirement['category'])return 'equipment_mismatch';
  if(!$e['manual_reviewed']||!$e['training_reviewed'])return 'equipment_review_required';
  if(in_array($e['category'],['extractor','scrubber','buffer','hepa_vacuum'],true))return 'specialist_equipment_review';
  return null;
 }
}
