<?php
declare(strict_types=1);
require_once __DIR__.'/../src/DecisionEngine.php';
require_once __DIR__.'/../../research/tests/extraction.php';
use Synmeron\Helena\Chemical\{CC,ChemicalStore,SourceRegistry,SdsRegistry,LabelRegistry,ProductCatalog,EvidenceBridge,ReviewPolicy,DecisionEngine,OrchestrationBridge};
use Synmeron\Helena\Research\{ResearchStore,ResearchQueue,FixtureTransport,SourceRegistry as ResearchSources,RC,KnowledgeBridge};
use Synmeron\Helena\Knowledge\{ContextBuilder,Retriever,DocumentStore,SourceRegistry as KnowledgeSources};
function chemicalDb():PDO{
 $side=getenv('SIDE');return new PDO('pgsql:host='.$side.';dbname=helena_lab','chemical_runtime',trim(file_get_contents('/run/secrets/'.$side.'_chemical')),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function chem():ChemicalStore{return new ChemicalStore(chemicalDb());}
function evidenceBridge():EvidenceBridge{$d=db('research');return new EvidenceBridge($d,new ResearchStore($d,new ResearchSources()),new ContextBuilder(new Retriever(db('reader')),new KnowledgeSources()));}
function evidence():array{
 // One stable local fixture per tenant. Already reviewed research and RAG evidence is reused, never a product label.
 $id='77777777-7777-4777-a777-777777777777';
 $s=store();$q=queue($s);$a=actor();$b=actor(2);$cur=db('curator');$doc=new DocumentStore($cur,new KnowledgeSources());
 if(!$s->q('SELECT 1 FROM research.research_artifacts WHERE id=?',[$id])->fetchColumn()){
  $j=job(['template'=>'safety']);$q->enqueue($a,RC::json($j));$q->collect($a,$j['id'],$id);$s->assess($a,$id);$s->review($b,$id,'approve');
  (new KnowledgeBridge($s,$doc,$cur))->draft($a,$id);$doc->review($b,$id,1,'approve');
 }
 $r=$s->artifact($id);$v=$s->checkArtifact($r);
 $ctx=(new ContextBuilder(new Retriever(db('reader')),new KnowledgeSources()))->build($a,CC::json(['query'=>'researchfixture','locale'=>'en-US','limit'=>5]));
 foreach($ctx['items'] as $item){$ref=$item['reference'];if($ref['document_id']===$id&&$ref['chunk']===1)return ['artifact'=>$id,'metadata_sha256'=>$r['metadata_sha256'],'raw_sha256'=>$r['raw_sha256'],'document'=>$id,'version'=>1,'chunk'=>1,'document_sha256'=>$ref['sha256'],'excerpt_sha256'=>hash('sha256',$v['chunks'][0]),'locale'=>'en-US'];}
 throw new RuntimeException('fixture reference missing');
}
function product(ChemicalStore $s,EvidenceBridge $bridge,string $kind='benign',?string $id=null,bool $approve=true):string{
 $id??=uid();(new ProductCatalog($s,$bridge))->add(actor(),$id,0,$kind,evidence());
 if($approve)(new ReviewPolicy($s,$bridge))->review(actor(2),$id,1,'approve');return $id;
}
function req(?string $id,array $x=[]):array{return array_replace(['id'=>uid(),'product'=>$id,'version'=>1,'locale'=>'en-US','surface'=>'glass','finish'=>'polished','site'=>'residential','purpose'=>'cleaning','exposure'=>'none','mix'=>'water','residue'=>'none','dilution'=>['basis'=>'concentrate_to_water','concentrate'=>1,'concentrate_unit'=>'ml','other'=>9,'other_unit'=>'ml'],'assist'=>false],$x);}
function evaluate(DecisionEngine $d,array $q,string $status,string $reason,?\Synmeron\Helena\Actor $a=null):array{
 $r=$d->evaluate($a??actor(),CC::json($q));ck($r['status']===$status&&$r['reason']===$reason&&$r['synthetic']===true&&$r['action_authorized']===false,'decision '.json_encode($r).' expected '.$reason);return $r;
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 $names=array_column(SourceRegistry::references(),'institution');foreach(['EPA','OSHA','CDC','MIT','Harvard','Yale'] as $n)ck(in_array($n,$names,true),'source '.$n);
 $s=SdsRegistry::fixture('synthetic');SdsRegistry::check($s,'synthetic');ck(count($s['sections'])===16,'16 headings');
 $bad=$s;array_pop($bad['sections']);deny(fn()=>SdsRegistry::check($bad,'synthetic'),'sds_invalid');
 $bad=$s;$bad['sections'][1]['state']='absent';$bad['sections'][1]['content']=null;deny(fn()=>SdsRegistry::check($bad,'synthetic'),'sds_incomplete');
 deny(fn()=>SdsRegistry::check($s,'different'),'sds_invalid');
 $label=LabelRegistry::fixture('synthetic','benign');deny(fn()=>LabelRegistry::check($label,'different','benign'),'label_invalid');
 $c=chem();$b=evidenceBridge();$id=product($c,$b,'benign',null,false);$r=new ReviewPolicy($c,$b);
 deny(fn()=>$r->review(actor(),$id,1,'approve'),'independent_review_required');$r->review(actor(2),$id,1,'approve');
 ck($c->snapshot($id,1)['sds']['formulation']===$id.':1','formulation bound');
 echo "Disabled academic/regulatory catalog, 16 SDS sections, formulation and independent approval: PASS\n";
}
