<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/ChemicalStore.php';
require_once __DIR__.'/SdsRegistry.php';
require_once __DIR__.'/LabelRegistry.php';
require_once __DIR__.'/PhPolicy.php';
require_once __DIR__.'/SurfaceCompatibility.php';
require_once __DIR__.'/HazardPolicy.php';
require_once __DIR__.'/EvidenceBridge.php';
use Synmeron\Helena\{Actor,Denied};
final class ProductCatalog{
 public const KINDS=['benign','rtu','final_volume','unknown_ph','prohibited_surface','hazard_flag'];
 public function __construct(private readonly ChemicalStore $s,private readonly EvidenceBridge $bridge){}
 public function add(Actor $a,string $id,int $expected,string $kind,array $evidence):int{
  CC::id($id);CC::int($expected,0,9999);CC::one($kind,self::KINDS);
  return $this->s->tx($a,function()use($a,$id,$expected,$kind,$evidence){
   if($this->s->latest($id)!==$expected)throw new Denied('version_conflict');
   $this->bridge->verify($a,$evidence);$v=$expected+1;$formulation=$id.':'.$v;
   $data=['kind'=>$kind,'formulation'=>$formulation,'ph'=>PhPolicy::fixture($kind),'sds'=>SdsRegistry::fixture($formulation),'labels'=>LabelRegistry::fixture($formulation,$kind),'surfaces'=>SurfaceCompatibility::fixture($kind),'hazards'=>HazardPolicy::fixture($kind)];
   $data['evidence']=['research'=>$evidence,'local_sds_sha256'=>CC::digest($data['sds']),'local_label_sha256'=>CC::digest($data['labels']),'rights'=>'fixture_permission','source_kind'=>'synthetic_local_and_reviewed_research'];
   if($expected===0)$this->s->q("INSERT INTO chemical.chemical_products(id,name,synthetic) VALUES (?,'Fictional laboratory marker',true)",[$id]);
   $this->s->q("INSERT INTO chemical.chemical_versions(product_id,version,kind,formulation,ph,author_id,sha256,expires_at) VALUES (?,?,?,?,?,?,?,statement_timestamp()+interval '1 hour')",[$id,$v,$kind,$formulation,CC::json($data['ph']),$a->id,CC::digest($data)]);
   foreach(['sds','labels','surfaces','hazards','evidence'] as $t)$this->s->q("INSERT INTO chemical.chemical_$t(product_id,version,payload,sha256) VALUES (?,?,?,?)",[$id,$v,CC::json($data[$t]),CC::digest($data[$t])]);
   $this->s->audit($id,$v,'candidate',$a->id);return $v;
  },true);
 }
 public static function check(array $v):void{
  SdsRegistry::check($v['sds'],$v['formulation']);LabelRegistry::check($v['labels'],$v['formulation'],$v['kind']);
  if($v['sds']!==SdsRegistry::fixture($v['formulation'])||$v['ph']!==PhPolicy::fixture($v['kind'])||$v['surfaces']!==SurfaceCompatibility::fixture($v['kind'])||$v['hazards']!==HazardPolicy::fixture($v['kind'])||$v['evidence']['rights']!=='fixture_permission'||$v['evidence']['source_kind']!=='synthetic_local_and_reviewed_research'||$v['evidence']['local_sds_sha256']!==CC::digest($v['sds'])||$v['evidence']['local_label_sha256']!==CC::digest($v['labels']))throw new Denied('chemical_integrity');
  if(strtotime($v['expires_at'])<=time())throw new Denied('chemical_expired');
 }
}
