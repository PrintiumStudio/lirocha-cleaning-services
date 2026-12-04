<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ResponseComposer{
 public const CODES=['unsupported','request','configured','options','review','proposed','reviewed','cancelled','rejected','status','dispatch','turnover','metrics','bridge','pending','replay','blocked','emergency_911','emergency_poison'];
 private array $m;
 public function __construct(){$this->m=BK::config('messages')['messages']??[];if(array_keys($this->m)!==self::CODES)throw new Denied('booking_config');foreach($this->m as $a){if(array_keys($a)!==BK::LOCALES)throw new Denied('booking_config');foreach($a as $s)if(!is_string($s)||strlen($s)>512||!preg_match('//u',$s))throw new Denied('booking_config');}}
 public function make(?string $i,string $l,string $c,array $v=[]):array{
  if($i!==null)BK::one($i,BK::INTENTS);BK::one($l,BK::LOCALES);BK::one($c,self::CODES);
  $r=['intent'=>$i,'locale'=>$l,'code'=>$c,'message'=>$this->m[$c][$l],'data'=>$v,'synthetic'=>true,'action_authorized'=>false,'booking_authorized'=>false,'dispatch_authorized'=>false,'schedule_modified'=>false,'payment_authorized'=>false,'traffic_live'=>false,'availability_confirmed'=>false];
  if(strlen(BK::json($r))>8192||count($v['options']??[])>5||count($v['references']??[])>5)throw new Denied('booking_response');return $r;
 }
}
