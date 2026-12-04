<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/ResearchBridge.php';
require_once __DIR__.'/../../knowledge/src/ContextBuilder.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Knowledge\ContextBuilder;
final class KnowledgeBridge{
 public function __construct(private readonly ContextBuilder $context,private readonly ResearchBridge $research){}
 public function lookup(Actor $a,string $topic,string $locale):array{
  VC::one($topic,['manual','safety']);$query=$topic==='manual'?'manualfixture':'researchfixture';
  $r=$this->context->build($a,VC::json(['query'=>$query,'locale'=>$locale,'limit'=>5]));
  if(($r['synthetic']??null)!==true||($r['action_authorized']??null)!==false||!is_array($r['items']??null)||count($r['items'])>5)throw new Denied('conversation_evidence');
  $out=[];
  foreach($r['items'] as $item){
   $v=EvidencePolicy::reference($item,$locale);
   if($topic==='safety'){if($v['source_id']!=='fixture-safety')continue;try{$this->research->verify($a,$v);}catch(Denied){continue;}}
   elseif($v['source_id']!=='fixture-manual')continue;
   $out[]=$v;
  }return $out;
 }
}
