<?php
declare(strict_types=1);
require_once __DIR__.'/registry-sop.php';
use Synmeron\Helena\Cleaning\{SC,DecisionEngine};
$s=cleaning();$d=engine($s);$id='glass_mirrors';skill($s,$id);
$q=planReq($id);foreach(['damaged','unknown','unguarded'] as $state){$v=$q;$v['id']=uid();$v['equipment']['condition']=$state;preview($d,$v,'review','equipment_unverified');}
$v=$q;$v['id']=uid();$v['equipment']['manual_reviewed']=false;preview($d,$v,'review','equipment_review_required');
$v=$q;$v['id']=uid();$v['equipment']['category']='mop';preview($d,$v,'review','equipment_mismatch');
foreach(SC::HAZARDS as $h)if($h!=='none')preview($d,planReq($id,['hazard'=>$h]),'review','site_hazard_review');
foreach(['healthcare_environment','post_construction','floor_equipment','carpet_upholstery'] as $k)preview($d,planReq($k),'review','specialist_site_review');
preview($d,planReq($id,['surface'=>'marble']),'review','sop_context_unverified');
preview($d,planReq($id,['purpose'=>'disinfection']),'review','sop_context_unverified');
preview($d,planReq($id,['site'=>'commercial']),'review','sop_context_unverified');
preview($d,planReq($id,['mix'=>'product','hazard'=>'asbestos']),'blocked','product_mixture_prohibited');
preview($d,planReq($id,['residue'=>'unknown']),'blocked','residue_unverified');
$r=DecisionEngine::safety(SC::json(planReq($id,['exposure'=>'severe','mix'=>'product','hazard'=>'asbestos'])));
ck($r['status']==='emergency'&&$r['contact']==='911'&&!$r['automatic_call'],'emergency priority');
echo "Equipment conditions, restricted sites, hazards, exact context and emergency/mixing precedence: PASS\n";

