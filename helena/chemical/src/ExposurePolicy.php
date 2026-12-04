<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/Contracts.php';
final class ExposurePolicy{
 public static function handoff(array $q):?array{
  if($q['exposure']==='none')return null;
  $r=CC::result('emergency','exposure_handoff');$r['contact']=$q['exposure']==='severe'?'911':'1-800-222-1222';$r['jurisdiction']='US';$r['automatic_call']=false;
  // Contact-only handoff; no dose, diagnosis, neutralization or procedure.
  return $r;
 }
}
