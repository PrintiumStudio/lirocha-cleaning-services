<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../conversation/src/ConversationEngine.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Conversation\{ConversationEngine,SessionStore,VC};
final class ConversationBridge{
 public function __construct(private readonly SessionStore $store,private readonly ConversationEngine $engine){}
 public static function input(array $v):array{
  $v=SL::exact($v,['mode','topic','assist']);
  SL::one($v['mode'],['greeting','help','knowledge','clarify','safety']);
  if($v['mode']==='knowledge')SL::one($v['topic'],['manual','safety']);elseif($v['topic']!==null)throw new Denied('sales_invalid');
  if(!is_bool($v['assist'])||($v['assist']&&!in_array($v['mode'],['help','knowledge'],true)))throw new Denied('sales_invalid');
  return $v;
 }
 public function preview(Actor $a,string $id,string $locale,array $v):array{
  $v=self::input($v);$s=SL::child($id,'conversation_session');$t=SL::child($id,'conversation_turn');
  $words=match($v['mode']){
   'greeting'=>['hello','olá','hola'],'help'=>['help','ajuda','ayuda'],'knowledge'=>['knowledge lookup','consultar conhecimento','consultar conocimiento'],'clarify'=>['clarify','esclarecer','aclarar'],'safety'=>['chemical exposure','exposição química','exposición química']};
  $text=$words[array_search($locale,SL::LOCALES,true)];
  $this->store->open($a,$s,$locale);
  $r=$this->engine->respond($a,VC::json(['session'=>$s,'id'=>$t,'seq'=>1,'locale'=>$locale,'text'=>$text,'slots'=>$v['mode']==='knowledge'?['topic'=>$v['topic']]:[],'assist'=>$v['assist']]));
  if($r['code']!=='assistance_pending')$this->store->close($a,$s);
  return self::redact($r);
 }
 public function advance(Actor $a,string $id):array{
  if($a->role!=='owner')throw new Denied('sales_forbidden');
  $s=SL::child($id,'conversation_session');$r=$this->engine->advanceAssistance($a,$s,SL::child($id,'conversation_turn'));
  $this->store->close($a,$s);return self::redact($r);
 }
 private static function redact(array $r):array{
  if(($r['action_authorized']??null)!==false||($r['synthetic']??null)!==true)throw new Denied('sales_conversation');
  return ['module'=>'HAI-06','code'=>$r['code'],'locale'=>$r['locale'],'references'=>$r['references'],'action_authorized'=>false,'synthetic'=>true];
 }
}
