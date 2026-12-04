<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../sales/src/ConversationBridge.php';
require_once __DIR__.'/../../sales/src/EvidenceBridge.php';
use Synmeron\Helena\Actor;
use Synmeron\Helena\Sales\{ConversationBridge as PriorConversation,EvidenceBridge};
final class ConversationBridge{
 public function __construct(private readonly PriorConversation $prior,private readonly EvidenceBridge $evidence){}
 public static function input(array $v):array{return PriorConversation::input($v);}
 public function preview(Actor $a,string $id,string $l,array $v):array{return $this->prior->preview($a,BK::child($id,'conversation'),$l,$v);}
 public function advance(Actor $a,string $id):array{return $this->prior->advance($a,BK::child($id,'conversation'));}
 public function evidence(Actor $a,string $topic,string $l):array{return $this->evidence->lookup($a,$topic,$l);}
}
