<?php
declare(strict_types=1);
require_once __DIR__.'/catalog-sds.php';
use Synmeron\Helena\Chemical\{DecisionEngine,PhPolicy};
$s=chem();$b=evidenceBridge();$d=new DecisionEngine($s,$b);$id=product($s,$b);
foreach([['surface'=>'marble'],['finish'=>'unknown'],['site'=>'hospital'],['purpose'=>'disinfection']] as $x)evaluate($d,req($id,$x),'review','surface_unverified');
$id=product($s,$b,'prohibited_surface');evaluate($d,req($id),'blocked','surface_prohibited');
$id=product($s,$b,'unknown_ph');evaluate($d,req($id),'review','ph_unknown');
$p=PhPolicy::fixture('benign');$p['high_milli']=15000;ck(PhPolicy::classify($p)==='ph_outside_fixture_domain','outside fixture not clamped');
echo "Exact material/finish/site/purpose and pH abstention, no compatibility inference: PASS\n";

