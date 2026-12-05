<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';use Synmeron\Helena\Denied;final class LifecyclePolicy{static function alert(string $d,?string $last):void{CM::one($d,['acknowledge','dismiss']);if($last==='dismiss'||$last===$d)throw new Denied('command_lifecycle');}}
