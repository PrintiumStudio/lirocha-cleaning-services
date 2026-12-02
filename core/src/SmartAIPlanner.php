<?php
declare(strict_types=1);
namespace LiRocha\Core;
final class SmartAIPlanner{
 static function decide(string $intent,array $source):array{
  $e=$source['evidence'];$m=$e['metrics'];$partial=$e['partial'];$reason='review_verified_metrics';$risk='informational';
  if($partial){$reason='incomplete_evidence';$risk='blocked';}
  elseif(($m['profit_cents']??$m['finance']['profit_cents']??0)<0){$reason='negative_profit_review';$risk='attention';}
  elseif(($m['overdue_receivable_cents']??$m['finance']['overdue_receivable_cents']??0)>0){$reason='receivable_review';$risk='attention';}
  elseif(($m['overdue_corrections']??$m['quality']['overdue_corrections']??0)>0){$reason='quality_correction_review';$risk='attention';}
  elseif(($m['low_stock_count']??$m['inventory']['low_stock_count']??0)>0){$reason='stock_review';$risk='attention';}
  elseif(($m['resolution_breaches']??0)>0||($m['response_breaches']??0)>0){$reason='sla_review';$risk='attention';}
  elseif(($m['renewal_review']??0)>0){$reason='contract_renewal_review';$risk='attention';}
  elseif(($m['expiring_certificates']??$m['academy']['expiring_certificates']??0)>0){$reason='training_review';$risk='attention';}
  elseif(($m['readiness_checks_required']??0)>0){$reason='turnover_readiness_review';$risk='attention';}
  elseif(in_array($intent,['smart-booking','smart-logistics'],true)&&($m['option_count']??$m['recommendation_count']??0)===0){$reason='no_eligible_options';$risk='attention';}
  elseif(($e['decision']??null)==='requires_revision'){$reason='quote_revision_review';$risk='attention';}
  return ['code'=>$reason,'risk'=>$risk,'reviewable'=>!$partial&&in_array($intent,SmartAIRegistry::SAVABLE,true),'action_authorized'=>false,'human_review_required'=>true];
 }
}
