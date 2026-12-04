<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/SlotPolicy.php';
use Synmeron\Helena\Denied;
final class MemoryPolicy{
 public static function checked(array $v):array{
  $v=VC::ordered($v,['intent','topic']);$i=VC::one($v['intent'],['knowledge.lookup','academy.training']);
  VC::one($v['topic'],$i==='knowledge.lookup'?['manual','safety']:SlotPolicy::ACADEMY);return $v;
 }
 public static function decode(?string $v):?array{
  if($v===null)return null;if(strlen($v)>256)throw new Denied('conversation_memory');
  return self::checked(json_decode($v,true,8,JSON_THROW_ON_ERROR));
 }
}
