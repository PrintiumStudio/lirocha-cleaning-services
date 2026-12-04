<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/ReviewPolicy.php';
require_once __DIR__.'/DilutionValidator.php';
require_once __DIR__.'/ExposurePolicy.php';
require_once __DIR__.'/MixingGuard.php';
require_once __DIR__.'/OrchestrationBridge.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class DecisionEngine{
 public function __construct(private readonly ChemicalStore $s,private readonly EvidenceBridge $bridge,private readonly ?OrchestrationBridge $assist=null){}
 public static function safetyHandoff(string $raw):?array{
  $q=CC::request($raw);return ExposurePolicy::handoff($q)??(($reason=MixingGuard::reason($q))!==null?CC::result('blocked',$reason):null);
 }
 public function evaluate(Actor $a,string $raw):array{
  $q=CC::request($raw);if($r=self::safetyHandoff($raw))return $r;
  return $this->s->tx($a,function()use($a,$q){
   $hash=CC::digest(['actor'=>$a->id,'request'=>$q]);
   $old=$this->s->q('SELECT request_sha256 FROM chemical.chemical_decisions WHERE id=?',[$q['id']])->fetchColumn();
   if($old!==false&&!hash_equals($old,$hash))throw new Denied('chemical_replay_conflict');
   $digest=null;$status='review';$reason='chemical_unverified';
   try{
    if($q['product']===null||$this->s->latest($q['product'])!==$q['version']||$this->s->lastReview($q['product'],$q['version'])!=='approve')throw new Denied('chemical_unapproved');
    $v=$this->s->snapshot($q['product'],$q['version']);$digest=$v['digest'];ProductCatalog::check($v);
    $this->bridge->verify($a,$v['evidence']['research']);
    if(HazardPolicy::evaluate($v['hazards'])!=='fixture_hazard_recorded')throw new Denied('hazard_unverified');
    $ph=PhPolicy::classify($v['ph']);if($ph!=='ph_recorded')throw new Denied($ph);
    $surface=SurfaceCompatibility::evaluate($v['surfaces'],$q);if($surface!=='surface_documented')throw new Denied($surface);
    if($q['site']!==$v['labels']['site']||$q['purpose']!==$v['labels']['purpose'])throw new Denied('label_unverified');
    $d=DilutionValidator::validate($v['labels'],$q);if($d!=='label_valid')throw new Denied($d);
    if($q['assist']){if(!$this->assist)throw new Denied('chemical_assistance_pending');$this->assist->complete($a,$q['id'],$q['locale']);}
    $status='fixture_validated';$reason='synthetic_checks_passed';
   }catch(Denied $e){
    $reason=$e->reason;$status=in_array($reason,['surface_prohibited','rtu_dilution_prohibited','dilution_mismatch'],true)?'blocked':'review';
   }
   // Historical decisions immutable; re-evaluate live evidence on every replay, never return cached approval.
   // Pending assistance is not terminal: same stable request may be retried.
   if($old===false&&$reason!=='chemical_assistance_pending'){
    $this->s->q('INSERT INTO chemical.chemical_decisions(id,actor_id,request_sha256,product_id,version,evidence_sha256,outcome,reason) VALUES (?,?,?,?,?,?,?,?)',[$q['id'],$a->id,$hash,$q['product'],$q['version'],$digest,$status,$reason]);
    $this->s->audit($q['id'],$q['version'],'evaluated',$a->id);
   }
   return CC::result($status,$reason);
  });
 }
}
