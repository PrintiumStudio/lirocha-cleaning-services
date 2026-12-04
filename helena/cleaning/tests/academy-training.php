<?php
declare(strict_types=1);
require_once __DIR__.'/registry-sop.php';
use Synmeron\Helena\Cleaning\{AcademyBridge,SkillRegistry};
use LiRocha\Core\FinanceLedger;
foreach(SkillRegistry::all() as $r){$c=AcademyBridge::course($r['academy']);ck($c['skill']===$r['academy']&&!$c['certification_authorized'],'course map');foreach($c['questions'] as $q)ck(!isset($q['correct']),'answer redacted');}
$r=AcademyBridge::assessment('chemical_safety',(object)['q1'=>0,'q2'=>1],80);ck($r['passed']&&$r['safety_passed']&&!isset($r['score']),'actual academy pass');
$r=AcademyBridge::assessment('chemical_safety',(object)['q1'=>1,'q2'=>1],80);ck(!$r['passed']&&!$r['safety_passed'],'mandatory safety');
deny(fn()=>AcademyBridge::assessment('chemical_safety',(object)['q1'=>0],80),'academy_invalid');
$v=['metrics'=>['courses'=>10,'valid_certificates'=>5,'expiring_certificates'=>1,'practical_pending'=>2,'recommendation_count'=>3],'partial'=>false,'as_of'=>FinanceLedger::today(),'employment_decisions_authorized'=>false];
ck(!AcademyBridge::aggregate(actor(),$v)['individual_qualification_verified'],'aggregate not individual qualification');
$bad=$v;$bad['metrics']['employee_id']=1;deny(fn()=>AcademyBridge::aggregate(actor(),$bad),'invalid_shape');
deny(fn()=>AcademyBridge::aggregate(actor(3,'staff'),$v),'forbidden');
$s=cleaning();$d=engine($s);skill($s,'glass_mirrors');preview($d,planReq('glass_mirrors',['training'=>['course_reviewed'=>true,'practical_reviewed'=>false]]),'review','training_review_required');
echo "Actual AcademyPolicy catalog, score and redaction, 24 course mappings, contract and training gate: PASS\n";

