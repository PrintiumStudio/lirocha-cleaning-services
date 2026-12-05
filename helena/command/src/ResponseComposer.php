<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';use Synmeron\Helena\Denied;final class ResponseComposer{static function make(?string $i,string $l,string $c,array $v=[]):array{$m=CM::config('messages')['messages'];CM::one($c,array_keys($m));CM::one($l,CM::LOCALES);$r=['intent'=>$i,'locale'=>$l,'code'=>$c,'message'=>$m[$c][$l],'data'=>$v,'synthetic'=>true,'action_authorized'=>false,'execution_authorized'=>false,'schedule_modified'=>false,'booking_authorized'=>false,'payment_authorized'=>false,'purchase_authorized'=>false,'dispatch_authorized'=>false,'employment_decisions_authorized'=>false,'outbound_authorized'=>false,'actual_revenue'=>false];if(strlen(CM::json($r))>8192)throw new Denied('command_response');return $r;}}
