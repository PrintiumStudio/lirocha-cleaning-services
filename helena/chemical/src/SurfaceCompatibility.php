<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
final class SurfaceCompatibility{
 public static function fixture(string $kind):array{return ['surface'=>'glass','finish'=>'polished','site'=>'residential','purpose'=>'cleaning','decision'=>$kind==='prohibited_surface'?'prohibit':'allow','source'=>'local_label_fixture'];}
 public static function evaluate(array $s,array $q):string{
  foreach(['surface','finish','site','purpose'] as $k)if($s[$k]!==$q[$k])return 'surface_unverified';
  return $s['decision']==='allow'?'surface_documented':'surface_prohibited';
 }
}
