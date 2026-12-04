<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/PrivacyPolicy.php';
require_once __DIR__.'/HandoffPolicy.php';
use Synmeron\Helena\Denied;
final class ResponseComposer{
 public const CODES=['greeting','help','clarify','unsupported','references','research_pending','insufficient','chemical_preview','cleaning_preview','productivity','training','inspection','blocked','emergency_911','emergency_poison','review','assistance_pending','assistance_complete','replay_review'];
 public function __construct(){
  $m=VC::config('messages')['messages']??[];
  if(array_keys($m)!==self::CODES)throw new Denied('conversation_config');
  foreach($m as $v){if(array_keys($v)!==VC::LOCALES)throw new Denied('conversation_config');foreach($v as $s)if(!is_string($s)||strlen($s)>512||!preg_match('//u',$s))throw new Denied('conversation_config');}
  $this->messages=$m;
 }
 private array $messages;
 public function make(string $intent,string $locale,string $code,array $data=[],array $refs=[]):array{
  VC::one($intent,VC::INTENTS);VC::one($locale,VC::LOCALES);VC::one($code,self::CODES);
  $status=match($code){'blocked'=>'blocked','emergency_911','emergency_poison'=>'emergency','research_pending','assistance_pending'=>'pending','review','insufficient','replay_review'=>'review','clarify','unsupported'=>'clarify',default=>'fixture_response'};
  $r=['status'=>$status,'code'=>$code,'intent'=>$intent,'locale'=>$locale,'message'=>$this->messages[$code][$locale],'data'=>$data,'references'=>$refs,'handoff'=>HandoffPolicy::recommendation($code),'synthetic'=>true,'action_authorized'=>false];
  PrivacyPolicy::responseBounds($r);return $r;
 }
}
