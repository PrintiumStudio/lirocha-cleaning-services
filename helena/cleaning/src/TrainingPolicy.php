<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/AcademyBridge.php';
final class TrainingPolicy{
 public static function reason(array $skill,array $flags):?string{
  $course=AcademyBridge::course($skill['academy']);
  if(!$flags['course_reviewed']||($course['practical_required']&&!$flags['practical_reviewed']))return 'training_review_required';
  return null;
 }
}
