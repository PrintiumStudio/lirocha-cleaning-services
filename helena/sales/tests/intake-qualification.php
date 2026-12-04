<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SalesEngine.php';
require_once __DIR__.'/../../conversation/tests/intent-locale.php';
use Synmeron\Helena\{Actor,Engine,Ledger,Gateway,FixtureProvider};
use Synmeron\Helena\Sales\{SL,SalesStore,SalesEngine,IntentClassifier,QualificationPolicy,ScopePolicy,HomeDnaBridge,FoundationBridge,ConversationBridge,EvidenceBridge,OperationsBridge};
use Synmeron\Helena\Conversation\{KnowledgeBridge,ResearchBridge};
use Synmeron\Helena\Knowledge\{ContextBuilder,Retriever,SourceRegistry as KnowledgeSources};
use Synmeron\Helena\Chemical\DecisionEngine as ChemicalEngine;
function salesDb():PDO{$side=getenv('SIDE');return new PDO('pgsql:host='.$side.';dbname=helena_lab','sales_runtime',trim(file_get_contents('/run/secrets/'.$side.'_sales')),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
function sales():SalesStore{return new SalesStore(salesDb());}
function saleEngine(SalesStore $s,array $fixtures=[]):SalesEngine{
 $d=convDb('runtime');$cs=conv();$r=store();$rb=new ResearchBridge(queue($r),$r,evidenceBridge());
 return new SalesEngine($s,new FoundationBridge($d,new Engine(new Ledger($d),new Gateway(new FixtureProvider()))),new ConversationBridge($cs,conversation($cs,$fixtures)),new EvidenceBridge(new KnowledgeBridge(new ContextBuilder(new Retriever(db('reader')),new KnowledgeSources()),$rb)),new OperationsBridge(new ChemicalEngine(chem(),evidenceBridge()),engine(cleaning())));
}
function need(array $x=[]):array{
 return array_replace(['service'=>'residential','frequency'=>'onetime','city'=>'Manchester','window'=>'flexible','urgency'=>'standard','risk'=>'none','profile'=>['sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false],['key'=>2,'type'=>'bath','size'=>'S','sqft'=>70,'floor'=>'tile','surfaces'=>['ceramic'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>[],'preferences'=>[]]],$x);
}
function quoteInput(array $x=[]):array{return array_replace(['property_revision'=>1,'policy_version'=>1,'policy_confirmed'=>true,'crew'=>2,'travel_minutes'=>30,'distance_hundredths'=>1200,'extras'=>['oven'=>1,'refrigerator'=>0,'interior_windows'=>0,'inside_cabinets'=>0,'bed_linen'=>0,'baseboards'=>0],'proposed_cents'=>null],$x);}
function saleReq(?string $op,string $text,array $slots=[],array $x=[]):array{return array_replace(['id'=>uid(),'opportunity'=>$op,'locale'=>'en-US','text'=>$text,'slots'=>$slots],$x);}
function saleReply(SalesEngine $e,Actor $a,array $q,string $code,?int $assignment=null):array{
 $r=$e->respond($a,SL::json($q),$assignment);ck($r['code']===$code&&$r['action_authorized']===false&&$r['synthetic']===true&&$r['dispatch_authorized']===false,'sales expected '.$code.' got '.$r['code']);return $r;
}
function qualify(SalesEngine $e,Actor $a,?string $op=null,?int $assigned=null):string{
 $op??=uid();saleReply($e,$a,saleReq($op,'new inquiry',['need'=>need()]),'draft',$assigned);
 saleReply($e,$a,saleReq($op,'qualify lead',['expected_revision'=>1]),'qualified');return $op;
}
function proposal(SalesEngine $e,Actor $a,Actor $b,?string $op=null):array{
 $op=qualify($e,$a,$op);$q=saleReq($op,'estimate',quoteInput());saleReply($e,$a,$q,'estimate_ready');$est=$q['id'];
 $q=saleReq($op,'proposal',['estimate_id'=>$est,'reviewer_id'=>$b->id]);$r=saleReply($e,$a,$q,'proposal_review');return ['op'=>$op,'estimate'=>$est,'proposal'=>$q['id'],'price'=>$r['data']['price_cents']];
}
function approve(SalesEngine $e,Actor $b,array $p):void{saleReply($e,$b,saleReq($p['op'],'review proposal',['proposal_id'=>$p['proposal'],'decision'=>'approve']),'reviewed');}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 SL::policy();$i=new IntentClassifier();$dict=SL::config('intents')['intents'];ck(count($dict)===12,'twelve intents');foreach($dict as $intent=>$langs)foreach($langs as $l=>$words)foreach($words as $w)ck($i->classify($w,$l)===['intent'=>$intent,'locale'=>$l],'localized alias');
 ck($i->classify('qualify lead or estimate',null)['intent']===null,'ambiguity');ck($i->classify('proposta',null)['locale']==='pt-BR','locale');
 $s=sales();$e=saleEngine($s);$a=actor(31,'staff');$owner=actor(32);$op=uid();
 $q=saleReq($op,'novo atendimento',['need'=>need(['city'=>null])],['locale'=>'pt-BR']);saleReply($e,$a,$q,'draft',$owner->id);
 $r=saleReply($e,$a,saleReq($op,'qualify lead',['expected_revision'=>1]),'clarify');ck($r['data']['missing']===['city'],'no inference');
 saleReply($e,$a,saleReq($op,'update scope',['expected_revision'=>1,'need'=>need()]),'draft');
 saleReply($e,$a,saleReq($op,'qualify lead',['expected_revision'=>2]),'qualified');
 ck(saleReply($e,$owner,saleReq($op,'sales status'),'status')['data']['revision']===2,'trusted assigned owner scope');
 deny(fn()=>$e->respond($a,SL::json(saleReq($op,'estimate',quoteInput(['property_revision'=>2])))),'sales_forbidden');
 foreach(['airbnb','post_construction'] as $service)ck(QualificationPolicy::assess(need(['service'=>$service]))['decision']==='manual_review','unsupported service');
 ck(QualificationPolicy::assess(need(['city'=>'Other']))['flags']===['coverage_review'],'coverage not inferred');
 ck(QualificationPolicy::assess(need(['risk'=>'healthcare']))['decision']==='manual_review','risk review');
 ck(QualificationPolicy::assess(need(['urgency'=>'standard']))===QualificationPolicy::assess(need(['urgency'=>'urgent'])),'no urgency discrimination');
 deny(fn()=>ScopePolicy::validate(need()+['income'=>100000]),'invalid_shape');
 echo "Twelve intents, three locales, explicit owner assignment, scope completeness and non-discriminatory qualification: PASS\n";
}
