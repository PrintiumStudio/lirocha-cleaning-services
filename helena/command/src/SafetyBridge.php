<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';require_once __DIR__.'/../../booking/src/SafetyBridge.php';use Synmeron\Helena\Actor;use Synmeron\Helena\Booking\SafetyBridge as Prior;final class SafetyBridge{function __construct(private readonly Prior $prior){}static function check(array $q):?string{return Prior::check($q);}static function typed(string $kind,array $v,string $id,string $l):array{return Prior::typed($kind,$v,CM::child($id,'safety'),$l);}function preview(Actor $a,string $kind,array $v):array{return $this->prior->preview($a,$kind,$v);}}
