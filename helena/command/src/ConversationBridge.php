<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';require_once __DIR__.'/../../booking/src/ConversationBridge.php';use Synmeron\Helena\Actor;use Synmeron\Helena\Booking\ConversationBridge as Prior;final class ConversationBridge{function __construct(private readonly Prior $prior){}static function input(array $v):array{return Prior::input($v);}function preview(Actor $a,string $id,string $l,array $v):array{return $this->prior->preview($a,CM::child($id,'conversation'),$l,$v);}function advance(Actor $a,string $id):array{return $this->prior->advance($a,CM::child($id,'conversation'));}}
