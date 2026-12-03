<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
final class EvidencePolicy{
 public static function assess(array $m):array{
  $reason=match(true){
   $m['retracted']=>'retracted',
   $m['conflict']=>'conflicting_evidence',
   $m['license']!=='fixture_permission'=>'rights_unverified',
   strtotime($m['expires_at'])<=time()=>'expired',
   $m['category']==='safety'&&$m['evidence_type']!=='label_fixture'=>'safety_precedence',
   default=>'eligible_for_review'
  };
  return ['eligible'=>$reason==='eligible_for_review','reason'=>$reason,'rank'=>$m['evidence_type']==='label_fixture'?'primary_label_fixture':'study_fixture','scientific_verified'=>false];
 }
}
