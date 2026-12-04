<?php
declare(strict_types=1);
require_once __DIR__.'/catalog-sds.php';
use Synmeron\Helena\Chemical\{CC,DecisionEngine};
$s=chem();$b=evidenceBridge();$d=new DecisionEngine($s,$b);$id=product($s,$b,'hazard_flag');evaluate($d,req($id),'review','hazard_unverified');
$n=(int)$s->q('SELECT count(*) FROM chemical.chemical_decisions')->fetchColumn();
foreach(['product','unknown'] as $mix)evaluate($d,req(null,['mix'=>$mix,'assist'=>true]),'blocked','product_mixture_prohibited');
foreach(['other_product','unknown'] as $residue)evaluate($d,req(null,['residue'=>$residue]),'blocked','residue_unverified');
foreach(['exposed','spill','symptoms','severe'] as $e){
 $q=req(null,['exposure'=>$e,'mix'=>'product','assist'=>true]);$r=DecisionEngine::safetyHandoff(CC::json($q));
 ck($r['status']==='emergency'&&$r['contact']===($e==='severe'?'911':'1-800-222-1222')&&!$r['automatic_call']&&!$r['action_authorized'],'emergency precedence');
}
ck((int)$s->q('SELECT count(*) FROM chemical.chemical_decisions')->fetchColumn()===$n,'no emergency or mixture retention');
echo "Hazard uncertainty, all product blends, residue block and static US emergency handoff: PASS\n";

