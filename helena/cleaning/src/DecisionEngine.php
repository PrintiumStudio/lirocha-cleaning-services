<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/ReviewPolicy.php';
require_once __DIR__.'/SiteRiskPolicy.php';
require_once __DIR__.'/ChemicalBridge.php';
require_once __DIR__.'/TrainingPolicy.php';
require_once __DIR__.'/PlanBuilder.php';
require_once __DIR__.'/InspectionPolicy.php';
use Synmeron\Helena\{Actor,Denied};
use PDO;
final class DecisionEngine{
 public function __construct(private readonly SkillStore $s,private readonly ChemicalBridge $chemical){}
 public static function safety(string $raw):?array{
  $q=SC::request($raw);if($r=ChemicalBridge::handoff($q))return $r;
  if(($reason=SiteRiskPolicy::reason($q))!==null)return SC::result('review',$reason);
  return null;
 }
 public function preview(Actor $a,string $raw):array{
  $q=SC::request($raw);if($r=self::safety($raw))return $r;
  return $this->s->tx($a,function()use($a,$q){
   $hash=SC::digest(['actor'=>$a->id,'request'=>$q]);$old=$this->s->q('SELECT request_sha256,expires_at FROM cleaning.cleaning_plans WHERE id=?',[$q['id']])->fetch(PDO::FETCH_ASSOC);
   if($old&&!hash_equals($old['request_sha256'],$hash))throw new Denied('cleaning_replay_conflict');
   if($old&&strtotime($old['expires_at'])<=time())return SC::result('review','plan_expired');
   $out=SC::result('review','sop_unapproved');$built=null;$digest=null;
   try{
    $v=$this->s->current($a,$q['skill'],$q['version']);$digest=$v['sha256'];$m=$v['method'];
    if(!MethodCatalog::context($m['skill'],$q))throw new Denied('sop_context_unverified');
    if(($reason=EquipmentPolicy::reason($m['equipment'],$q['equipment']))!==null)throw new Denied($reason);
    if(($reason=TrainingPolicy::reason($m['skill'],$q['training']))!==null)throw new Denied($reason);
    $chem=$this->chemical->gate($a,$q);
    if(!in_array($chem['status'],['fixture_validated','nonchemical_preview'],true)){
     $out=SC::result($chem['status']==='blocked'?'blocked':'review','chemical_gate_'.$chem['status']);
    }else{
     $built=PlanBuilder::build($m,$q,$chem['status']);$out=SC::result('fixture_preview','checks_passed')+$built;
    }
   }catch(Denied $e){$out=SC::result('review',$e->reason);}
   if(!$old){
    $this->s->q("INSERT INTO cleaning.cleaning_plans(id,actor_id,request_sha256,skill_id,version,site,surface,finish,purpose,outcome,reason,sop_sha256,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,statement_timestamp()+interval '15 minutes')",[$q['id'],$a->id,$hash,$q['skill'],$q['version'],$q['site'],$q['surface'],$q['finish'],$q['purpose'],$out['status'],$out['reason'],$digest]);
    if($built)foreach($built['items'] as $i)$this->s->q('INSERT INTO cleaning.cleaning_plan_items(plan_id,ordinal,payload,sha256) VALUES (?,?,?,?)',[$q['id'],$i['ordinal'],SC::json($i),SC::digest($i)]);
    $this->s->audit($q['id'],'preview',$a->id);
   }
   // Historical preview is immutable. Revalidation may withhold a previous preview; it never grants authority.
   return $out;
  });
 }
 public function observe(Actor $a,string $raw,string $id,string $kind,array $items,int $duration,int $area):array{
  $q=SC::request($raw);SC::id($id);SC::one($kind,['self_check','supervisor']);SC::n($duration,1,1440);SC::n($area,1,100000);
  $result=InspectionPolicy::assess($items);$items=SC::ordered($items,array_keys(InspectionPolicy::CRITERIA));
  // Historical inspection metadata only; not authorization or proof of actual work. Recheck using original request
  // under its original actor, not a caller-provided success flag. Supervisor may only record independent review.
  if(self::safety($raw)!==null)throw new Denied('inspection_unverified');
  return $this->s->tx($a,function()use($a,$q,$id,$kind,$items,$duration,$area,$result){
   $p=$this->s->q('SELECT * FROM cleaning.cleaning_plans WHERE id=?',[$q['id']])->fetch(PDO::FETCH_ASSOC);
   if(!$p||$p['outcome']!=='fixture_preview'||strtotime($p['expires_at'])<=time()||!hash_equals($p['request_sha256'],SC::digest(['actor'=>(int)$p['actor_id'],'request'=>$q])))throw new Denied('inspection_unverified');
   $this->s->current($a,$q['skill'],$q['version']);
   $chem=$this->chemical->gate(new Actor($a->tenant,(int)$p['actor_id'],'staff'),$q);
   if(!in_array($chem['status'],['fixture_validated','nonchemical_preview'],true))throw new Denied('inspection_unverified');
   $self=$this->s->q("SELECT actor_id FROM cleaning.cleaning_observations WHERE plan_id=? AND kind='self_check'",[$q['id']])->fetchColumn();
   if($kind==='self_check'&&$a->id!==(int)$p['actor_id'])throw new Denied('cleaning_forbidden');
   if($kind==='supervisor'&&($a->role!=='owner'||$self===false||(int)$self===$a->id))throw new Denied('independent_review_required');
   $hash=SC::digest(['plan'=>$q['id'],'actor'=>$a->id,'kind'=>$kind,'items'=>$items,'duration'=>$duration,'area'=>$area]);
   $old=$this->s->q('SELECT request_sha256 FROM cleaning.cleaning_observations WHERE id=?',[$id])->fetchColumn();
   if($old!==false&&!hash_equals($old,$hash))throw new Denied('cleaning_replay_conflict');
   if($old===false){$this->s->q('INSERT INTO cleaning.cleaning_observations(id,plan_id,actor_id,kind,request_sha256,items,score_bps,outcome,duration_minutes,area_sqft) VALUES (?,?,?,?,?,?,?,?,?,?)',[$id,$q['id'],$a->id,$kind,$hash,SC::json($items),$result['score_bps'],$result['status'],$duration,$area]);$this->s->audit($id,'observation',$a->id);}
   return $result+['kind'=>$kind,'work_verified'=>false];
  });
 }
}
