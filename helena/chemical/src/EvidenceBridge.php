<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../research/src/ResearchStore.php';
require_once __DIR__.'/../../knowledge/src/ContextBuilder.php';
use Synmeron\Helena\{Actor,Denied,Contract};
use Synmeron\Helena\Research\ResearchStore;
use Synmeron\Helena\Knowledge\ContextBuilder;
use PDO;
final class EvidenceBridge{
 public function __construct(private readonly PDO $researchDb,private readonly ResearchStore $research,private readonly ContextBuilder $context){}
 public function verify(Actor $a,array $e):void{
  Contract::exact($e,['artifact','metadata_sha256','raw_sha256','document','version','chunk','document_sha256','excerpt_sha256','locale']);
  CC::id($e['artifact']);CC::id($e['document']);CC::int($e['version'],1,10000);CC::int($e['chunk'],1,8);CC::one($e['locale'],CC::LOCALES);
  foreach(['metadata_sha256','raw_sha256','document_sha256','excerpt_sha256'] as $k)CC::hash($e[$k]);
  if($e['artifact']!==$e['document']||$e['version']!==1)throw new Denied('chemical_evidence');
  if($this->researchDb->inTransaction())throw new Denied('chemical_evidence');
  try{
   $this->researchDb->beginTransaction();$this->researchDb->exec("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY; SET LOCAL statement_timeout='3s'; SET LOCAL lock_timeout='2s'");
   // Trusted server adapter checks staff/owner read authorization against the research DB tenant. No writes or new grants.
   CC::actor($this->researchDb,$a);
   $r=$this->research->artifact($e['artifact']);$v=$this->research->checkArtifact($r);
   $rev=$this->research->q('SELECT decision FROM research.research_reviews WHERE artifact_id=? ORDER BY seq DESC LIMIT 1',[$e['artifact']])->fetchColumn();
   $ass=$this->research->q('SELECT eligible,assisted FROM research.research_assessments WHERE artifact_id=?',[$e['artifact']])->fetch(PDO::FETCH_ASSOC);
   $linked=$this->research->q("SELECT 1 FROM research.research_audit WHERE object_id=? AND event='draft_linked'",[$e['artifact']])->fetchColumn();
   if($rev!=='approve'||!$ass||$ass['eligible']!==true||!$linked||!$v['assessment']['eligible']||($r['assist']===true&&$ass['assisted']!==true)||$r['metadata_sha256']!==$e['metadata_sha256']||$r['raw_sha256']!==$e['raw_sha256']||$v['metadata']['locale']!==$e['locale']||$r['source_id']!=='fixture-safety'||!isset($v['chunks'][$e['chunk']-1])||hash('sha256',$v['chunks'][$e['chunk']-1])!==$e['excerpt_sha256'])throw new Denied('chemical_evidence');
   $ctx=$this->context->build($a,CC::json(['query'=>'researchfixture','locale'=>$e['locale'],'limit'=>5]));
   $found=false;foreach($ctx['items'] as $item){$ref=$item['reference'];if($ref['document_id']===$e['document']&&$ref['version']===$e['version']&&$ref['chunk']===$e['chunk']&&$ref['source_id']===$r['source_id']&&$ref['sha256']===$e['document_sha256']&&hash('sha256',$item['excerpt'])===$e['excerpt_sha256'])$found=true;}
   if(!$found)throw new Denied('chemical_evidence');
   $this->researchDb->commit();
  }catch(\Throwable $x){if($this->researchDb->inTransaction())$this->researchDb->rollBack();throw new Denied('chemical_evidence');}
 }
}
