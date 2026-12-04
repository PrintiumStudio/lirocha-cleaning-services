<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../chemical/src/EvidenceBridge.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Chemical\EvidenceBridge as ChemicalEvidence;
final class EvidenceBridge{
 public function __construct(private readonly ChemicalEvidence $source){}
 public function verify(Actor $a,array $e):void{try{$this->source->verify($a,$e);}catch(\Throwable){throw new Denied('cleaning_evidence');}}
}
