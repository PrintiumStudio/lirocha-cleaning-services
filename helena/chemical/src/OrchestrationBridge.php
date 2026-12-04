<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../research/src/OrchestrationBridge.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Research\OrchestrationBridge as ExistingBridge;
final class OrchestrationBridge{
 public function __construct(private readonly ExistingBridge $bridge){}
 public function complete(Actor $a,string $id,string $locale):void{
  if($a->role!=='owner')throw new Denied('chemical_assistance_pending');
  try{$this->bridge->complete($a,$id,'safety',$locale);}catch(\Throwable){throw new Denied('chemical_assistance_pending');}
 }
}
