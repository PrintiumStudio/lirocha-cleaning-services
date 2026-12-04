<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../chemical/src/DecisionEngine.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Chemical\DecisionEngine as ChemicalEngine;
final class ChemicalBridge{
 public function __construct(private readonly ChemicalEngine $engine){}
 public function evaluate(Actor $a,array $q):array{
  $r=$this->engine->evaluate($a,VC::json($q));
  if(($r['synthetic']??null)!==true||($r['action_authorized']??null)!==false)throw new Denied('conversation_chemical');
  return match($r['status']){
   'fixture_validated'=>['code'=>'chemical_preview','data'=>['module'=>'HAI-04','fixture_validated'=>true]],
   'emergency'=>['code'=>$r['contact']==='911'?'emergency_911':'emergency_poison','data'=>[]],
   'blocked'=>['code'=>'blocked','data'=>[]],default=>['code'=>'review','data'=>[]]};
 }
}
