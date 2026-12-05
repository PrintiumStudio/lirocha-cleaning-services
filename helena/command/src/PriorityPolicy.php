<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';final class PriorityPolicy{static function rank(array $v):array{usort($v,fn($a,$b)=>[$a['severity']==='information'?0:1,$a['rule'],$a['domain'],$a['evidence']]<=>[$b['severity']==='information'?0:1,$b['rule'],$b['domain'],$b['evidence']]);return array_slice($v,0,20);}}
