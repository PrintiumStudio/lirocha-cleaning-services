<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/QualificationPolicy.php';
require_once '/app/src/Estimate.php';
require_once '/app/src/ProfitIntelligence.php';
use LiRocha\Core\{Estimate,ProfitIntelligence};
use Synmeron\Helena\Denied;
final class QuoteBridge{
 public static function input(array $v):array{
  $v=SL::exact($v,['property_revision','policy_version','policy_confirmed','crew','travel_minutes','distance_hundredths','extras','proposed_cents']);
  SL::n($v['property_revision'],1,20);if($v['policy_version']!==1||$v['policy_confirmed']!==true)throw new Denied('sales_policy_unconfirmed');
  SL::n($v['crew'],1,12);SL::n($v['travel_minutes'],0,480);SL::n($v['distance_hundredths'],0,100000);
  if(!is_array($v['extras']))throw new Denied('sales_invalid');$v['extras']=SL::exact($v['extras'],ProfitIntelligence::EXTRAS);
  foreach($v['extras'] as $n)SL::n($n,0,10);
  if($v['proposed_cents']!==null)SL::n($v['proposed_cents'],0,2000000000);return $v;
 }
 public static function calculate(array $need,int $revision,array $v):array{
  $need=ScopePolicy::validate($need);$v=self::input($v);
  if($v['property_revision']!==$revision)throw new Denied('sales_stale');
  $q=QualificationPolicy::assess($need);if($q['decision']!=='qualified')throw new Denied('sales_not_qualified');
  $cfg=SL::policy();$raw=file_get_contents('/app/estimator-config.json',false,null,0,32769);
  if($raw===false||strlen($raw)>32768||!hash_equals($cfg['canonical_estimator_blob_sha1'],sha1('blob '.strlen($raw)."\0".$raw)))throw new Denied('sales_estimator_integrity');
  try{
   $p=ProfitIntelligence::policy(json_decode(SL::json($cfg['synthetic_price_policy']),false,16,JSON_THROW_ON_ERROR));
   $home=HomeDnaBridge::profile($need['profile']);$home['label']='Synthetic property';
   $in=ProfitIntelligence::inputs(['property_id'=>1,'property_revision'=>$revision,'policy_version'=>1,'service'=>$need['service'],'frequency'=>$need['frequency'],'city'=>$need['city'],'crew'=>$v['crew'],'travel_minutes'=>$v['travel_minutes'],'distance_hundredths'=>$v['distance_hundredths'],'extras'=>(object)$v['extras'],'proposed_cents'=>$v['proposed_cents']]);
   // Explicitly check canonical room estimator, then use actual profit engine (which reuses it).
   $rooms=[];foreach($home['rooms'] as $i=>$r)$rooms[]=(object)['id'=>$r['key'],'type'=>$r['type'],'size'=>$r['size'],'heavy'=>$r['heavy'],'position'=>$i];
   $canonical=Estimate::calculate(['rooms'=>$rooms,'service'=>$in['service'],'frequency'=>'onetime','city'=>$in['city'],'version'=>1]);
   $r=ProfitIntelligence::calculate($p,$in,$home);
   if($r['currency']!=='USD'||$r['booking_authorized']!==false||$r['base_price_cents']!==$canonical['price']*100||!is_int($r['proposed_price_cents']))throw new Denied('sales_estimator_integrity');
   return ['property_revision'=>$revision,'policy_version'=>1,'need_sha256'=>SL::digest($need),'policy_sha256'=>SL::digest($p),'estimator_blob_sha1'=>$cfg['canonical_estimator_blob_sha1'],'input'=>$v,'result'=>$r,'synthetic'=>true,'booking_authorized'=>false];
  }catch(Denied $e){throw $e;}catch(\Throwable){throw new Denied('sales_quote_invalid');}
 }
 public static function verify(array $payload,array $need,int $rev):array{
  if(!is_array($payload['input']??null))throw new Denied('sales_stale');
  $now=self::calculate($need,$rev,$payload['input']);
  if(!hash_equals(SL::digest($now),SL::digest($payload))||$now['result']['decision']!=='eligible_for_review')throw new Denied('sales_stale');
  return $now;
 }
}
