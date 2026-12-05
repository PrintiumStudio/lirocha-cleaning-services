<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/RiskPolicy.php';require_once __DIR__.'/PriorityPolicy.php';final class AlertPolicy{static function assess(array $s,array $p):array{$v=PriorityPolicy::rank(RiskPolicy::evaluate($s,$p));foreach($v as $i=>&$a){$a['priority']=$i+1;$a['fingerprint']=CM::hash($a);}unset($a);return $v;}}
