<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class SdsRegistry{
 public const HEADINGS=['Identification','Hazard identification','Composition','First aid','Fire fighting','Accidental release','Handling and storage','Exposure controls and PPE','Physical and chemical properties','Stability and reactivity','Toxicological information','Ecological information','Disposal considerations','Transport information','Regulatory information','Other information'];
 public static function fixture(string $formulation):array{
  $sections=[];foreach(self::HEADINGS as $i=>$h)$sections[]=['number'=>$i+1,'heading'=>$h,'state'=>in_array($i+1,[12,13,14,15],true)?'not_available':'provided','content'=>in_array($i+1,[12,13,14,15],true)?null:'Synthetic section marker '.($i+1).'; no operational instruction.'];
  return ['formulation'=>$formulation,'source'=>'local_sds_fixture','revision'=>1,'sections'=>$sections];
 }
 public static function check(array $s,string $formulation):void{
  if(($s['formulation']??null)!==$formulation||($s['source']??null)!=='local_sds_fixture'||($s['revision']??null)!==1||!is_array($s['sections']??null)||!array_is_list($s['sections'])||count($s['sections'])!==16)throw new Denied('sds_invalid');
  foreach($s['sections'] as $i=>$v){
   if(!is_array($v)||array_keys($v)!==['number','heading','state','content']||$v['number']!==$i+1||$v['heading']!==self::HEADINGS[$i]||!in_array($v['state'],['provided','absent','not_applicable','not_available'],true))throw new Denied('sds_invalid');
   if($v['state']==='provided'){if(!is_string($v['content'])||trim($v['content'])===''||strlen($v['content'])>1600||!preg_match('//u',$v['content']))throw new Denied('sds_invalid');}
   elseif($v['content']!==null)throw new Denied('sds_invalid');
   if(!in_array($i+1,[12,13,14,15],true)&&$v['state']!=='provided')throw new Denied('sds_incomplete');
  }
 }
}
