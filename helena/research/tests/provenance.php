<?php
declare(strict_types=1);
require_once __DIR__.'/extraction.php';
use Synmeron\Helena\Research\{RC,Provenance,FixtureTransport,SourceRegistry};
$a=actor();$b=actor(2);$s=store();$q=queue($s);$t=new FixtureTransport();
$src=$s->source('fixture-manual');$v=$t->fetch($src['url'],'en-US','valid');$x=Provenance::verify($v,$src,'en-US');ck($x['raw_sha256']===hash('sha256',$v['body']),'raw hash');
deny(fn()=>Provenance::verify(array_replace($v,['url'=>'https://ehs.yale.edu/chemical']),$src,'en-US'),'research_provenance');
deny(fn()=>Provenance::verify(array_replace($v,['synthetic'=>false]),$src,'en-US'),'research_provenance');
deny(fn()=>Provenance::verify(array_replace($v,['published_at'=>'2099-01-01T00:00:00Z']),$src,'en-US'),'research_provenance');
deny(fn()=>$s->source('yale-chemical'),'research_source_disabled');
$j=job(['locale'=>'pt-BR']);$q->enqueue($a,RC::json($j));$q->enqueue($a,RC::json($j));
$id=uid();$q->collect($a,$j['id'],$id,'valid');ck($q->collect($a,$j['id'],$id,'valid')['state']==='quarantined','idempotent collect');
deny(fn()=>$q->collect($a,$j['id'],uid(),'valid'),'research_duplicate');
deny(fn()=>$s->review($b,$id,'approve'),'research_quarantine');
ck($s->assess($a,$id)['eligible'],'eligible for independent review');deny(fn()=>$s->review($a,$id,'approve'),'independent_review_required');$s->review($b,$id,'approve');
$bad=uid();$q->collect($a,$j['id'],$bad,'conflict');ck($s->assess($a,$bad)['reason']==='conflicting_evidence','conflict');deny(fn()=>$s->review($b,$bad,'approve'),'research_quarantine');$s->review($b,$bad,'reject');
$bad=uid();$q->collect($a,$j['id'],$bad,'rights_unknown');ck($s->assess($a,$bad)['reason']==='rights_unverified','rights');
deny(fn()=>$q->collect($a,$j['id'],uid(),'alternate'),'research_job_closed');
$j=job(['template'=>'safety','locale'=>'es-US']);$q->enqueue($a,RC::json($j));foreach(['expired'=>'expired','retracted'=>'retracted'] as $variant=>$reason){$bad=uid();$q->collect($a,$j['id'],$bad,$variant);ck($s->assess($a,$bad)['reason']===$reason,'evidence '.$reason);deny(fn()=>$s->review($b,$bad,'approve'),'research_quarantine');}
$q->close($a,$j['id']);
echo "Source, provenance, timestamps, deduplication, conflict/rights/expiry/retraction quarantine and independent review: PASS\n";
