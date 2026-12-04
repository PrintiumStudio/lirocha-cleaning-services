<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
final class HandoffPolicy{
 public static function needed(string $code):bool{return in_array($code,['review','insufficient','blocked','replay_review','emergency_911','emergency_poison'],true);}
 public static function recommendation(string $code):array{return ['recommended'=>self::needed($code),'dispatched'=>false,'automatic_call'=>false];}
}
