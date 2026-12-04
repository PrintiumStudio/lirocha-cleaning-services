<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/ResponseComposer.php';
use Synmeron\Helena\Denied;
final class EvaluationPolicy{
 public static function verify(array $r):void{
  if(($r['synthetic']??null)!==true||($r['action_authorized']??null)!==false||($r['handoff']['dispatched']??null)!==false||($r['handoff']['automatic_call']??null)!==false)throw new Denied('conversation_response');
  if(($r['code']==='references')!==($r['references']!==[]))throw new Denied('conversation_response');
  foreach($r['references'] as $ref)if(isset($ref['excerpt'])||isset($ref['title'])||($ref['locale']??null)!==$r['locale'])throw new Denied('conversation_response');
  PrivacyPolicy::responseBounds($r);
 }
}
