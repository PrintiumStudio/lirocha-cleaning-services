<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../conversation/src/KnowledgeBridge.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Conversation\KnowledgeBridge;
final class EvidenceBridge{
 public function __construct(private readonly KnowledgeBridge $knowledge){}
 public function lookup(Actor $a,string $topic,string $locale):array{
  // Actual HAI02 ContextBuilder and HAI03 current safety link via unchanged HAI06 bridge.
  $r=$this->knowledge->lookup($a,SL::one($topic,['manual','safety']),SL::one($locale,SL::LOCALES));
  if(count($r)>5)throw new Denied('sales_evidence');return $r;
 }
}
