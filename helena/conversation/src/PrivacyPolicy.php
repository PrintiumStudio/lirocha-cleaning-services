<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class PrivacyPolicy{
 public static function semantic(array $q,array $classification,array $slots):string{
  // No raw input or raw text hash. Unsupported wording collapses to the same semantic code.
  return VC::digest(['session'=>$q['session'],'id'=>$q['id'],'seq'=>$q['seq'],'locale'=>$classification['locale'],'intent'=>$classification['intent'],'recognized'=>$classification['recognized'],'valid'=>$slots['valid'],'slots'=>$slots['data'],'assist'=>$q['assist']]);
 }
 public static function responseBounds(array $r):void{if(strlen(VC::json($r))>8192||count($r['references']??[])>5)throw new Denied('conversation_response');}
}
