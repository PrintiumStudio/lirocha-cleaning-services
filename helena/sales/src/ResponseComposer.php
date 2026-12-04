<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ResponseComposer{
 public const CODES=['draft','qualified','clarify','review','estimate_ready','requires_revision','proposal_review','reviewed','rejected','consent','followup','optout','status','outcome','metrics','unsupported','replay','bridge','pending','blocked','emergency_911','emergency_poison'];
 private array $messages;
 public function __construct(){
  $this->messages=SL::config('messages')['messages']??[];
  if(array_keys($this->messages)!==self::CODES)throw new Denied('sales_config');
  foreach($this->messages as $v){if(array_keys($v)!==SL::LOCALES)throw new Denied('sales_config');foreach($v as $s)if(!is_string($s)||strlen($s)>512||!preg_match('//u',$s))throw new Denied('sales_config');}
 }
 public function make(?string $intent,string $locale,string $code,array $data=[]):array{
  if($intent!==null)SL::one($intent,SL::INTENTS);SL::one($locale,SL::LOCALES);SL::one($code,self::CODES);
  return ['intent'=>$intent,'locale'=>$locale,'code'=>$code,'message'=>$this->messages[$code][$locale],'data'=>$data,'synthetic'=>true,'action_authorized'=>false,'dispatch_authorized'=>false,'booking_authorized'=>false,'crm_write_authorized'=>false];
 }
}
