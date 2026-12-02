<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class AcademyPolicy {
 public const MAX_ATTEMPTS=3;
 public const SKILLS=['fundamentals','chemical_safety','residential','deep_cleaning','equipment','quality','customer','operations','turnover','leadership'];
 public static function str(mixed $v,int $max):string{
  if(!is_string($v)||trim($v)===''||strlen($v)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$v))throw new InvalidArgumentException();return trim($v);
 }
 public static function key(mixed $v):string{return InventoryLedger::code($v,'/^[a-z][a-z0-9_-]{0,31}$/D');}
 public static function curriculum(mixed $lessons,mixed $questions,string $skill):array{
  if(!is_array($lessons)||!array_is_list($lessons)||count($lessons)<1||count($lessons)>20||!is_array($questions)||!array_is_list($questions)||count($questions)<1||count($questions)>20)throw new InvalidArgumentException();
  $l=[];$q=[];$seen=[];$safety=false;
  foreach($lessons as $x){if(!is_object($x))throw new InvalidArgumentException();$x=(array)$x;FinanceLedger::exact($x,['key','title','body']);$k=self::key($x['key']);if(isset($seen[$k]))throw new InvalidArgumentException();$seen[$k]=true;$l[]=['key'=>$k,'title'=>self::str($x['title'],100),'body'=>self::str($x['body'],1200)];}
  $seen=[];foreach($questions as $x){if(!is_object($x))throw new InvalidArgumentException();$x=(array)$x;FinanceLedger::exact($x,['key','prompt','options','correct','safety']);$k=self::key($x['key']);if(isset($seen[$k]))throw new InvalidArgumentException();$seen[$k]=true;
   if(!is_array($x['options'])||!array_is_list($x['options'])||count($x['options'])<2||count($x['options'])>4||!is_int($x['correct'])||$x['correct']<0||$x['correct']>=count($x['options'])||!is_bool($x['safety']))throw new InvalidArgumentException();
   $options=array_map(fn($v)=>self::str($v,240),$x['options']);if(count(array_unique($options))!==count($options))throw new InvalidArgumentException();$q[]=['key'=>$k,'prompt'=>self::str($x['prompt'],400),'options'=>$options,'correct'=>$x['correct'],'safety'=>$x['safety']];$safety=$safety||$x['safety'];
  }
  if($skill==='chemical_safety'&&!$safety)throw new InvalidArgumentException();
  return [$l,$q];
 }
 public static function score(array $questions,mixed $answers,int $threshold):array{
  if(!is_object($answers))throw new InvalidArgumentException();$a=(array)$answers;FinanceLedger::exact($a,array_column($questions,'key'));$correct=0;$safe=true;
  foreach($questions as $q){$v=$a[$q['key']];if(!is_int($v)||$v<0||$v>=count($q['options']))throw new InvalidArgumentException();if($v===$q['correct'])$correct++;elseif($q['safety'])$safe=false;}
  $score=intdiv(100*$correct,count($questions));return ['score'=>$score,'safety_passed'=>$safe,'passed'=>$safe&&$score>=$threshold];
 }
 public static function publicQuestions(array $q):array{return array_map(function($v){unset($v['correct']);return $v;},$q);}
 public static function qualitySkill(string $category,string $reason):string{
  if($category==='safety'||$reason==='safety')return 'chemical_safety';
  if(str_ends_with($category,':dust')||str_ends_with($category,':edges')||str_ends_with($category,':delicate'))return 'deep_cleaning';
  if(str_starts_with($category,'bath:')||str_starts_with($category,'kitchen:')||$reason==='residue')return 'residential';
  if($reason==='missed_task')return 'quality';
  return 'fundamentals';
 }
 // Starter material is deliberately internal, synthetic and not regulatory training.
 public static function catalog():array{
  $rows=[
   ['FUNDAMENTALS','Cleaning Fundamentals','fundamentals','Plan the assigned scope; separate used cloths from clean supplies and follow the approved sequence. Report anything outside scope.','What should happen when scope is unclear?','Ask the owner to clarify before proceeding.','Assume extra work is authorized.','Cross-contamination prevention','Use designated cloths for separate areas; keep clean and used items apart.','How should used cloths be handled?','Keep them separate from clean cloths.','Return them to clean stock.',false],
   ['CHEMICAL-SAFETY','Chemical Safety','chemical_safety','Read the actual label and SDS, use required protection, and confirm property restrictions. Never mix cleaning products or improvise concentrations. Stop and seek qualified guidance if unsure.','When a product or its instructions are uncertain, what should you do?','Stop and obtain approved instructions and the actual SDS.','Mix products to make the work faster.','Restricted products','Check approved product and surface restrictions before use. This lesson is not regulatory certification.','A property prohibits bleach. What is appropriate?','Use only an authorized compatible alternative.','Ignore the restriction if the stain is difficult.',true],
   ['RESIDENTIAL','Residential Cleaning','residential','Review the assigned property instructions and work room by room. Respect private belongings and approved surface methods.','How do you decide which surfaces to clean?','Follow the approved property instructions and scope.','Move private items without permission.','Room checks','Verify the approved room checklist before marking completion.','When is a room complete?','After the applicable checklist is verified.','As soon as the floor is finished.',false],
   ['DEEP-CLEANING','Deep Cleaning','deep_cleaning','Check accessible edges, baseboards and other included detail areas. Obtain approval before moving heavy objects or using unfamiliar surface methods.','What is the correct response to an inaccessible area?','Record the limitation and seek instructions.','Move heavy objects alone.','Detail inspection','Check the approved detail areas and address visible residue without damaging finishes.','What should be done with visible residue?','Recheck the approved safe method and correct it.','Mark the area complete regardless.',false],
   ['EQUIPMENT','Equipment & Supplies','equipment','Inspect equipment before use, report damage, and keep materials traceable by lot and location. Never use damaged equipment.','What should happen to damaged equipment?','Remove it from use and report its condition.','Keep using it until the next service.','Stock records','Record actual consumption and submit a request for owner approval; do not invent quantities.','How is consumption recorded?','Submit the actual quantity for review.','Record a guessed quantity as final.',true],
   ['QUALITY','Quality Standards','quality','Use the assigned checklist, record factual results, and report missed items. Do not mark failures as passes.','What should happen when a checklist item fails?','Record the failure and follow the correction process.','Mark it pass to avoid a low score.','Correction review','After correction, request verification; an authorized reviewer determines whether the issue is resolved.','Who confirms a correction?','The authorized reviewer.','Anyone without verification.',false],
   ['CUSTOMER','Customer Experience','customer','Respect privacy, communicate through approved channels, and refer disputes to the owner. Do not share client details.','How should a customer complaint be handled?','Report it through the approved process.','Post customer details publicly.','Privacy','Only access information needed for the assigned service.','What is appropriate use of customer information?','Only authorized service-related use.','Share it with unrelated teams.',true],
   ['OPERATIONS','Cleaning OS Operations','operations','Open the assigned service in the portal, record accurate work events and follow current instructions. Do not fabricate timestamps.','Which service may you record?','Your assigned service.','Any service in the company.','Supply and quality requests','Submit proposals for review, and keep the records accurate.','Does a supply proposal authorize a purchase?','No, owner approval is required.','Yes, it immediately purchases stock.',false],
   ['TURNOVER','Turnover Cleaning','turnover','Follow the authorized turnover checklist, report missing items and confirm readiness through the approved process. Do not assume new service authorization.','What should be done when inventory is missing?','Report the discrepancy.','Claim everything is present.','Readiness','Check the assigned scope and handoff instructions before reporting readiness.','When should readiness be reported?','After the authorized checklist is checked.','Before the service is performed.',false],
   ['LEADERSHIP','Team Leadership','leadership','Coordinate assigned work, support training and document observations fairly. Escalate hazards and decisions outside your authority.','How should a recurring training need be handled?','Recommend coaching for owner review.','Automatically reduce pay.','Review','Use evidence and context when reviewing work; do not infer individual fault from team metrics alone.','What does a team quality issue prove?','A need for review, not automatic individual blame.','That every team member is at fault.',false]
  ];
  $out=[];foreach($rows as [$code,$title,$skill,$body,$prompt,$correct,$wrong,$l2,$b2,$p2,$c2,$w2,$safety]){
   $out[]=['code'=>$code,'title'=>$title,'skill'=>$skill,'lessons'=>[['key'=>'intro','title'=>$title,'body'=>$body],['key'=>'practice','title'=>$l2,'body'=>$b2]],'questions'=>[['key'=>'q1','prompt'=>$prompt,'options'=>[$correct,$wrong],'correct'=>0,'safety'=>$safety],['key'=>'q2','prompt'=>$p2,'options'=>[$w2,$c2],'correct'=>1,'safety'=>$safety]],'passing_score'=>80,'validity_days'=>365,'practical_required'=>in_array($skill,['chemical_safety','residential','deep_cleaning','equipment','leadership'],true)];
  }return $out;
 }
 public static function paths():array{return [
  ['code'=>'CLEANING-PRO','title'=>'Cleaning Professional','codes'=>['FUNDAMENTALS','CHEMICAL-SAFETY','RESIDENTIAL','QUALITY','OPERATIONS']],
  ['code'=>'ADVANCED','title'=>'Advanced Cleaning Specialist','codes'=>['DEEP-CLEANING','EQUIPMENT','TURNOVER']],
  ['code'=>'TEAM-LEADER','title'=>'Team Leader','codes'=>['CUSTOMER','LEADERSHIP']]
 ];}
}
