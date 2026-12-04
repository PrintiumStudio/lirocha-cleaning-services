<?php
declare(strict_types=1);
require_once __DIR__.'/intent-locale.php';
use Synmeron\Helena\Conversation\VC;
use Synmeron\Helena\Cleaning\InspectionPolicy;
use Synmeron\Helena\Orchestration\QuotaLedger;
$s=conv();$d=conversation($s);$a=actor(16);$sid=newSession($s,$a);
 $q=turnReq($sid,1,'research',['template'=>'manual']);reply($d,$a,$q,'research_pending');
 ck(store()->q('SELECT state FROM research.research_jobs WHERE id=?',[VC::child($q['id'],'research')])->fetchColumn()==='queued','real research queue, no auto collect');
 ck(convDb('runtime')->query("SELECT count(*) FROM helena.helena_requests WHERE id='".VC::child($q['id'],'foundation')."'")->fetchColumn()==1,'real foundation admission');
 $q=turnReq($sid,2,'help',[],['assist'=>true]);reply($d,$a,$q,'assistance_pending');
 ck((new QuotaLedger(db('control')))->status(VC::child($q['id'],'assistance'))['state']==='queued','real assistance queue');
 ck($d->advanceAssistance($a,$sid,$q['id'])['code']==='assistance_complete','explicit owner tick');
 deny(fn()=>$d->advanceAssistance($a,$sid,$q['id']),'conversation_assistance');
 $q=turnReq($sid,3,'academy training',['academy'=>'chemical_safety']);$r=reply($d,$a,$q,'training');ck($r['data']['course']==='CHEMICAL-SAFETY'&&!$r['data']['certification_authorized'],'actual academy course');
 $q=turnReq($sid,4,'productivity',['productivity'=>['area_sqft'=>2500,'rate_sqft_per_hour'=>1000,'workers'=>2,'extra_minutes'=>30]]);
 $r=reply($d,$a,$q,'productivity');ck($r['data']['estimate']['estimated_wall_minutes']===105,'actual productivity');
 reply($d,$a,turnReq($sid,5,'help'),'review'); // existing foundation 4/minute quota
 $b=actor(17);$sid=newSession($s,$b);$pid=product(chem(),evidenceBridge(),'benign');
 $q=turnReq($sid,1,'chemical safety',chemicalSlots($pid));reply($d,$b,$q,'chemical_preview');
 ck(chem()->q('SELECT outcome FROM chemical.chemical_decisions WHERE id=?',[VC::child($q['id'],'chemical')])->fetchColumn()==='fixture_validated','actual chemical decision');
 $bad=chemicalSlots($pid);$bad['chemical']['dilution']['other']=8;reply($d,$b,turnReq($sid,2,'chemical safety',$bad),'blocked');
 skill(cleaning(),'glass_mirrors');$q=turnReq($sid,3,'cleaning procedure',cleaningSlots());
 $r=reply($d,$b,$q,'cleaning_preview');ck($r['data']['step_count']===9,'actual cleaning preview');
 ck(cleaning()->q('SELECT outcome FROM cleaning.cleaning_plans WHERE id=?',[VC::child($q['id'],'cleaning')])->fetchColumn()==='fixture_preview','real cleaning plan');
 $items=array_fill_keys(array_keys(InspectionPolicy::CRITERIA),'pass');$items['safety']='fail';reply($d,$b,turnReq($sid,4,'quality inspection',['inspection'=>$items]),'blocked');
 $c=actor(18);$sid=newSession($s,$c);$x=conversation($s,['fixture-local'=>'unknown']);$q=turnReq($sid,1,'help',[],['assist'=>true]);reply($x,$c,$q,'assistance_pending');
 ck($x->advanceAssistance($c,$sid,$q['id'])['code']==='review','unknown abstention');
 deny(fn()=>$x->advanceAssistance($c,$sid,$q['id']),'conversation_assistance');
 echo "Real HAI01 quota, HAI02A queue/tick/unknown, HAI03 queue, HAI04 and HAI05 engines, Academy and inspection: PASS\n";

