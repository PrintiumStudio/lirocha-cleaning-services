<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/../../booking/src/ConversationBridge.php';use Synmeron\Helena\Actor;use Synmeron\Helena\Booking\ConversationBridge;final class EvidenceBridge{function __construct(private readonly ConversationBridge $prior){}function lookup(Actor $a,string $t,string $l):array{CM::one($t,['manual','safety']);return array_slice($this->prior->evidence($a,$t,$l),0,5);}}
