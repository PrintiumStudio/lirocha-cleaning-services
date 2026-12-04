<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/ResponseComposer.php';
use Synmeron\Helena\Denied;
final class EvaluationPolicy{
 public static function check(array $v):void{
  if(($v['synthetic']??null)!==true||($v['action_authorized']??null)!==false||($v['dispatch_authorized']??null)!==false||($v['booking_authorized']??null)!==false||($v['crm_write_authorized']??null)!==false||strlen(SL::json($v))>8192)throw new Denied('sales_response');
  if(($v['code']??null)==='proposal_review'){
   foreach(['total_cost_cents','profit_cents','margin_bps','policy_sha256','reviewer_id'] as $k)if(array_key_exists($k,$v['data']))throw new Denied('sales_response');
  }
 }
}
