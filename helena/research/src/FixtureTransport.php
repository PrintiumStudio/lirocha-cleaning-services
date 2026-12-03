<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/Transport.php';
require_once __DIR__.'/UrlPolicy.php';
use Synmeron\Helena\Denied;
final class FixtureTransport implements Transport{
 public function fetch(string $url,string $locale,string $variant):array{
  UrlPolicy::fixture($url);RC::locale($locale);
  if(!in_array($variant,['valid','alternate','conflict','rights_unknown','expired','retracted'],true))throw new Denied('research_invalid');
  $safety=str_contains($url,'safety.');
  $body=match($locale){'en-US'=>'Synthetic research marker researchfixture. Not operational advice.','pt-BR'=>'Ensaio sintético researchfixture. Não é orientação operacional.','es-US'=>'Ensayo sintético researchfixture. No es una instrucción operativa.'};
  $body.= ' '.($safety?'Safety fixture.':'Manual fixture.').' Variant '.$variant.'.';
  $mime=$safety?'text/html':'text/plain';
  if($safety)$body='<p>'.$body.'</p><p>Second synthetic excerpt.</p>';
  $now=time();
  return ['url'=>$url,'mime'=>$mime,'body'=>$body,'title'=>'Synthetic research '.$variant,'author'=>'Synthetic laboratory','locale'=>$locale,'category'=>$safety?'safety':'surfaces','published_at'=>gmdate('Y-m-d\TH:i:s\Z',$now-86400),'updated_at'=>gmdate('Y-m-d\TH:i:s\Z',$now-3600),'retrieved_at'=>gmdate('Y-m-d\TH:i:s\Z',$now),'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+($variant==='expired'?-1:86400)),'license'=>$variant==='rights_unknown'?'unknown':'fixture_permission','evidence_type'=>$safety?'label_fixture':'study_fixture','jurisdiction'=>'US_fixture','applicability'=>'synthetic_only','limitations'=>'no_real_claims','conflict'=>$variant==='conflict','retracted'=>$variant==='retracted','synthetic'=>true];
 }
}
