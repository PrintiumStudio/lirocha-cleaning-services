<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/QuoteBridge.php';
use Synmeron\Helena\Denied;
final class ProposalPolicy{
 public static function preview(array $quote,array $need,string $expires):array{
  if($quote['result']['decision']!=='eligible_for_review')throw new Denied('sales_stale');
  SL::date($expires);
  return ['service'=>$need['service'],'frequency'=>$need['frequency'],'city'=>$need['city'],'window'=>$need['window'],'currency'=>'USD','price_cents'=>$quote['result']['proposed_price_cents'],'estimated_person_minutes'=>$quote['result']['person_minutes'],'assumptions'=>'synthetic_scope_and_fixture_policy','expires_at'=>$expires,'agreement_authorized'=>false,'booking_authorized'=>false];
 }
}
