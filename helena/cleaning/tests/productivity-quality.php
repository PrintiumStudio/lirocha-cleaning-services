<?php
declare(strict_types=1);
require_once __DIR__.'/registry-sop.php';
use Synmeron\Helena\Cleaning\{SC,ProductivityEngine,InspectionPolicy,QualityBridge};
$p=ProductivityEngine::estimate(2500,1000,2,30);ck($p['person_minutes']===150&&$p['estimated_wall_minutes']===105&&!$p['is_standard'],'synthetic estimate');
$p=ProductivityEngine::estimate(1,10000,20,1);ck($p['person_minutes']===1&&$p['estimated_wall_minutes']===2,'ceil');
$p=ProductivityEngine::estimate(100000,1,1,1440);ck($p['estimated_wall_minutes']===6001440,'bounded integer calculation');
deny(fn()=>ProductivityEngine::estimate(0,1000,2,30),'cleaning_invalid');
deny(fn()=>ProductivityEngine::estimate(100,1000,21,30),'cleaning_invalid');
$items=array_fill_keys(array_keys(InspectionPolicy::CRITERIA),'pass');$r=InspectionPolicy::assess($items);ck($r['score_bps']===10000&&$r['status']==='fixture_pass','quality');
$items['safety']='fail';$r=InspectionPolicy::assess($items);ck($r['score_bps']===8000&&$r['status']==='blocked','safety overrides score');
$items['safety']='na';deny(fn()=>InspectionPolicy::assess($items),'inspection_mandatory');
$items['safety']='pass';$items['surface']='na';$r=InspectionPolicy::assess($items);ck($r['score_bps']===10000,'applicable denominator');
$q=['metrics'=>['inspections'=>10,'finalized'=>8,'rework_count'=>2,'open_corrections'=>3,'overdue_corrections'=>1,'rework_bps'=>2500,'average_score_bps'=>9200],'partial'=>false,'days'=>90];
ck(QualityBridge::aggregate(actor(),$q)['employment_decisions_authorized']===false,'aggregate only');
$q['partial']=true;deny(fn()=>QualityBridge::aggregate(actor(),$q),'quality_unverified');
ck(QualityBridge::training('safety','other')==='chemical_safety','real academy quality mapping');
echo "Exact productivity, weighted inspection, mandatory safety override, existing quality contract: PASS\n";

