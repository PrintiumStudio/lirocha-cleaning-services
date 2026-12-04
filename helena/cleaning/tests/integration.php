<?php
declare(strict_types=1);
require_once __DIR__.'/registry-sop.php';
use Synmeron\Helena\Cleaning\{SC,ReviewPolicy,ChemicalBridge,InspectionPolicy};
use Synmeron\Helena\Chemical\ReviewPolicy as ChemicalReview;
$s=cleaning();$d=engine($s);$id='glass_mirrors';skill($s,$id);
$ev=evidence();$bad=$ev;$bad['raw_sha256']=str_repeat('0',64);deny(fn()=>$s->add(actor(),$id,1,$bad),'cleaning_evidence');
$pid=product(chem(),evidenceBridge(),'benign');$chemical=req($pid);
$q=planReq($id,['product'=>$pid,'mix'=>'water','dilution'=>$chemical['dilution']]);$r=preview($d,$q,'fixture_preview','checks_passed',actor(3,'staff'));
ck($r['items'][4]['chemical_gate']==='fixture_validated','actual chemical gate');
preview($d,$q,'fixture_preview','checks_passed',actor(3,'staff'));
ck((int)$s->q('SELECT count(*) FROM cleaning.cleaning_plan_items WHERE plan_id=?',[$q['id']])->fetchColumn()===9,'immutable preview');
$cid=ChemicalBridge::payload($q)['id'];ck($cid!==$q['id'],'domain-separated id');
ck(chem()->q('SELECT outcome FROM chemical.chemical_decisions WHERE id=?',[$cid])->fetchColumn()==='fixture_validated','actual HAI04 decision');
$changed=$q;$changed['area_sqft']=3000;deny(fn()=>$d->preview(actor(3,'staff'),SC::json($changed)),'cleaning_replay_conflict');
$items=array_fill_keys(array_keys(InspectionPolicy::CRITERIA),'pass');$oid=uid();
$r=$d->observe(actor(3,'staff'),SC::json($q),$oid,'self_check',$items,60,2500);ck($r['status']==='fixture_pass'&&!$r['work_verified'],'synthetic self check');
deny(fn()=>$d->observe(actor(3,'owner'),SC::json($q),uid(),'supervisor',$items,60,2500),'independent_review_required');
$items['safety']='fail';$r=$d->observe(actor(2),SC::json($q),uid(),'supervisor',$items,65,2500);ck($r['status']==='blocked','independent safety review');
$bad=planReq($id,['product'=>$pid,'mix'=>'water','dilution'=>$chemical['dilution']]);$bad['dilution']['other']=8;preview($d,$bad,'blocked','chemical_gate_blocked');
$bad=planReq('office',['product'=>$pid,'mix'=>'water','dilution'=>$chemical['dilution']]);preview($d,$bad,'review','chemical_gate_review');
preview($d,planReq($id,['mix'=>'water']),'review','chemical_gate_review');
(new ChemicalReview(chem(),evidenceBridge()))->review(actor(2),$pid,1,'revoke');preview($d,$q,'review','chemical_gate_review',actor(3,'staff'));
deny(fn()=>$d->observe(actor(3,'staff'),SC::json($q),$oid,'self_check',array_fill_keys(array_keys(InspectionPolicy::CRITERIA),'pass'),60,2500),'inspection_unverified');
echo "Actual HAI04 pass/block/unsupported/revocation, domain separation, immutable previews and independent observation: PASS\n";

