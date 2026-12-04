<?php
declare(strict_types=1);
require_once __DIR__.'/catalog-sds.php';
use Synmeron\Helena\Chemical\{CC,DecisionEngine};
$s=chem();$b=evidenceBridge();$d=new DecisionEngine($s,$b);$id=product($s,$b);
evaluate($d,req($id),'fixture_validated','synthetic_checks_passed');
$q=req($id);$q['dilution']['other']=8;evaluate($d,$q,'blocked','dilution_mismatch');
$q=req($id);$q['dilution']['basis']='concentrate_to_final';evaluate($d,$q,'review','dilution_unverified');
$q=req($id);$q['dilution']['concentrate_unit']='oz';deny(fn()=>$d->evaluate(actor(),CC::json($q)),'chemical_invalid');
$q=req($id);$q['dilution']['concentrate']=10001;deny(fn()=>$d->evaluate(actor(),CC::json($q)),'chemical_invalid');
$q=req($id);$q['dilution']=['basis'=>'concentrate_to_water','concentrate'=>1,'concentrate_unit'=>'gallon_us','other'=>36,'other_unit'=>'quart_us'];evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
$q=req($id);$q['dilution']=['basis'=>'concentrate_to_water','concentrate'=>1,'concentrate_unit'=>'fl_oz_us','other'=>9,'other_unit'=>'fl_oz_us'];evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
$q=req($id);$q['dilution']=['basis'=>'concentrate_to_water','concentrate'=>1,'concentrate_unit'=>'l','other'=>9000,'other_unit'=>'ml'];evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
$id=product($s,$b,'final_volume');$q=req($id);$q['dilution']['basis']='concentrate_to_final';$q['dilution']['other']=10;evaluate($d,$q,'fixture_validated','synthetic_checks_passed');
$id=product($s,$b,'rtu');evaluate($d,req($id),'blocked','rtu_dilution_prohibited');evaluate($d,req($id,['mix'=>'none','dilution'=>null]),'fixture_validated','synthetic_checks_passed');
echo "Fictional label-only water validation, exact US/metric units, explicit basis, bounds and RTU: PASS\n";

