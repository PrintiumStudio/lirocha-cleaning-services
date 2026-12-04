<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/HomeDnaBridge.php';
use Synmeron\Helena\Denied;
final class ScopePolicy{
 public const SERVICES=['residential','deep','move','commercial','airbnb','post_construction'];
 public const CITIES=['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem','Other'];
 public const FREQUENCIES=['onetime','monthly','biweekly','weekly'];
 public static function validate(array $v):array{
  $v=SL::exact($v,['service','frequency','city','window','urgency','risk','profile']);
  foreach(['service'=>self::SERVICES,'frequency'=>self::FREQUENCIES,'city'=>self::CITIES,'window'=>['morning','afternoon','flexible'],'urgency'=>['standard','urgent'],'risk'=>['none','unknown','restricted','chemical','post_construction','healthcare']] as $k=>$choices)if($v[$k]!==null)SL::one($v[$k],$choices);
  if($v['profile']!==null){if(!is_array($v['profile']))throw new Denied('sales_invalid');$v['profile']=HomeDnaBridge::profile($v['profile']);}
  return $v;
 }
}
