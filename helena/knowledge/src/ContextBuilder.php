<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/Retriever.php';
require_once __DIR__.'/SourceRegistry.php';
use Synmeron\Helena\{Actor,Denied};
final class ContextBuilder{
 public function __construct(private readonly Retriever $retriever,private readonly SourceRegistry $sources){}
 public function build(Actor $a,string $raw):array{
  $rows=$this->retriever->search($a,$raw);$out=[];
  foreach($rows as $r){
   if($this->sources->url($r['source_id'])!==$r['canonical_url']||!preg_match('/^[a-f0-9]{64}$/D',$r['content_sha256']))throw new Denied('content_integrity');
   $out[]=['reference'=>['document_id'=>KnowledgeContract::id($r['document_id']),'version'=>(int)$r['version'],'chunk'=>(int)$r['ordinal'],'source_id'=>$r['source_id'],'url'=>$r['canonical_url'],'sha256'=>$r['content_sha256'],'title'=>$r['title'],'locale'=>$r['locale'],'category'=>$r['category']],'excerpt'=>KnowledgeContract::text($r['body'],1600),'trust'=>'untrusted_reference','score'=>(float)$r['score']];
  }
  return ['status'=>$out?'references_only':'insufficient_evidence','synthetic'=>true,'action_authorized'=>false,'items'=>$out];
 }
}
