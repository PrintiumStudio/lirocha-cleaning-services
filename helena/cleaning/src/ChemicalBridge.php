<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../chemical/src/DecisionEngine.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Chemical\{CC,DecisionEngine as ChemicalEngine};
final class ChemicalBridge{
 public function __construct(private readonly ChemicalEngine $engine){}
 public static function payload(array $q):array{
  $h=hash('sha256','HAI05:chemical:'.$q['id']);
  $id=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
  return ['id'=>$id,'product'=>$q['product'],'version'=>$q['product_version'],'locale'=>$q['locale'],'surface'=>$q['surface'],'finish'=>$q['finish'],'site'=>$q['site'],'purpose'=>$q['purpose'],'exposure'=>$q['exposure'],'mix'=>$q['mix'],'residue'=>$q['residue'],'dilution'=>$q['dilution'],'assist'=>false];
 }
 public static function handoff(array $q):?array{return ChemicalEngine::safetyHandoff(CC::json(self::payload($q)));}
 public function gate(Actor $a,array $q):array{
  if($q['product']===null){
   if($q['mix']!=='none'||$q['dilution']!==null||$q['purpose']!=='cleaning')return SC::result('review','chemical_unverified');
   return SC::result('nonchemical_preview','no_product_or_chemical_operation');
  }
  try{$r=$this->engine->evaluate($a,CC::json(self::payload($q)));}catch(\Throwable){return SC::result('review','chemical_unavailable');}
  if(($r['synthetic']??null)!==true||($r['action_authorized']??null)!==false)return SC::result('review','chemical_unavailable');
  return $r;
 }
}
