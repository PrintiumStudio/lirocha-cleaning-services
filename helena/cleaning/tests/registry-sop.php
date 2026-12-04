<?php
declare(strict_types=1);
require_once __DIR__.'/../src/DecisionEngine.php';
require_once __DIR__.'/../src/QualityBridge.php';
require_once __DIR__.'/../../chemical/tests/catalog-sds.php';
use Synmeron\Helena\Cleaning\{SC,SkillStore,SkillRegistry,SourceRegistry,MethodCatalog,SopPolicy,ReviewPolicy,DecisionEngine,ChemicalBridge,EvidenceBridge};
use Synmeron\Helena\Chemical\DecisionEngine as ChemicalEngine;
function cleaningDb():PDO{$side=getenv('SIDE');return new PDO('pgsql:host='.$side.';dbname=helena_lab','cleaning_runtime',trim(file_get_contents('/run/secrets/'.$side.'_cleaning')),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
function cleaning():SkillStore{return new SkillStore(cleaningDb(),new EvidenceBridge(evidenceBridge()));}
function engine(SkillStore $s):DecisionEngine{return new DecisionEngine($s,new ChemicalBridge(new ChemicalEngine(chem(),evidenceBridge())));}
function skill(SkillStore $s,string $id='standard_house'):void{if($s->latest($id)===0){$s->add(actor(),$id,0,evidence());(new ReviewPolicy($s))->review(actor(2),$id,1,'approve');}}
function planReq(string $id='standard_house',array $x=[]):array{
 $r=SkillRegistry::get($id);
 return array_replace(['id'=>uid(),'skill'=>$id,'version'=>1,'locale'=>'en-US','site'=>$r['site'],'surface'=>'glass','finish'=>'polished','purpose'=>'cleaning','hazard'=>'none','exposure'=>'none','mix'=>'none','residue'=>'none','equipment'=>['category'=>$r['equipment'],'available'=>true,'condition'=>'sound','manual_reviewed'=>true,'training_reviewed'=>true],'training'=>['course_reviewed'=>true,'practical_reviewed'=>true],'product'=>null,'product_version'=>1,'dilution'=>null,'area_sqft'=>2500,'workers'=>2,'rate_sqft_per_hour'=>1000,'extra_minutes'=>30],$x);
}
function preview(DecisionEngine $d,array $q,string $status,string $reason,?\Synmeron\Helena\Actor $a=null):array{
 $r=$d->preview($a??actor(),SC::json($q));ck($r['status']===$status&&$r['reason']===$reason&&$r['synthetic']===true&&$r['action_authorized']===false,'preview '.json_encode($r).' expected '.$reason);return $r;
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 $s=cleaning();$all=SkillRegistry::all();ck(count($all)===24,'24 skills');
 ck(count(SourceRegistry::load())===16,'16 disabled references');
 foreach($all as $r){$m=MethodCatalog::fixture($r['id']);SopPolicy::validate($m['steps']);skill($s,$r['id']);ck($s->last($r['id'],1)==='approve','reviewed');}
 ck((int)$s->q('SELECT count(*) FROM cleaning.cleaning_skills')->fetchColumn()===24,'persisted skills');
 $m=MethodCatalog::fixture('standard_house');$bad=$m['steps'];$bad[0]['requires']=['quality_check'];deny(fn()=>SopPolicy::validate($bad),'sop_dependency');
 $bad=$m['steps'];$bad[1]['mandatory']=false;deny(fn()=>SopPolicy::validate($bad),'sop_safety');
 $s->add(actor(),'standard_house',1,evidence());$r=new ReviewPolicy($s);
 deny(fn()=>$r->review(actor(),'standard_house',2,'approve'),'independent_review_required');
 $r->review(actor(2),'standard_house',2,'approve');
 $d=engine($s);preview($d,planReq(),'review','sop_unapproved');
 $p=preview($d,planReq('standard_house',['version'=>2]),'fixture_preview','checks_passed');ck(count($p['items'])===9,'ordered plan items');
 echo "24 versioned skills, disabled references, ordered SOP dependencies and independent review: PASS\n";
}
