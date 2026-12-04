<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
final class DilutionValidator{
 // Integer nanolitres: exact US customary volume definitions. Bounded values keep products within int64.
 private const SCALE16=['ml'=>16000000,'l'=>16000000000,'fl_oz_us'=>473176473,'quart_us'=>15141647136,'gallon_us'=>60566588544];
 public static function validate(array $label,array $q):string{
  $d=$q['dilution'];
  if($label['mode']==='rtu')return $d===null&&$q['mix']==='none'?'label_valid':'rtu_dilution_prohibited';
  if($q['mix']!=='water'||$d===null||$d['basis']!==$label['basis'])return 'dilution_unverified';
  $a=$d['concentrate']*self::SCALE16[$d['concentrate_unit']];$b=$d['other']*self::SCALE16[$d['other_unit']];
  if($d['basis']==='concentrate_to_final'&&$b<=$a)return 'dilution_mismatch';
  return $a*$label['denominator']===$b*$label['numerator']?'label_valid':'dilution_mismatch';
 }
}
