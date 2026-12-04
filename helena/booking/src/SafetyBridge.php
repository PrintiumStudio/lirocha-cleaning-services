<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../sales/src/OperationsBridge.php';
use Synmeron\Helena\Actor;
use Synmeron\Helena\Sales\OperationsBridge;
final class SafetyBridge{
 public function __construct(private readonly OperationsBridge $operations){}
 public static function check(array $q):?string{return OperationsBridge::safety($q);}
 public static function typed(string $kind,array $payload,string $id,string $locale):array{return OperationsBridge::typed($kind,$payload,BK::child($id,$kind),$locale);}
 public function preview(Actor $a,string $kind,array $v):array{return $this->operations->preview($a,$kind,$v);}
}
