<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class SmartAIRegistry {
 const OWNER=['smart-quote','smart-logistics','smart-booking','home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','customer-experience','business-intelligence','crm-overview','coverage-status','tracking-status','automation-status','airbnb-review','enterprise-review','governance-status'];
 const CUSTOMER=['my-quotes','my-services','my-requests'];
 const PROFESSIONAL=['my-workday','my-quality','my-training','my-supplies','my-site-tickets'];
 const SAVABLE=['home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','business-intelligence','crm-overview','coverage-status','automation-status','airbnb-review','enterprise-review','governance-status'];
 const PROFILES=['Customer'=>self::CUSTOMER,'Professional'=>self::PROFESSIONAL,'Business'=>['smart-quote','home-dna','crm-overview'],'Dispatch'=>['smart-logistics','smart-booking','coverage-status','tracking-status'],'Finance'=>['finance-analyst','governance-status'],'Quality'=>['quality-inspector'],'Growth'=>['customer-experience','crm-overview'],'Supply'=>['inventory-manager'],'Executive'=>['business-intelligence','automation-status'],'Academy'=>['academy-coach'],'Airbnb'=>['airbnb-review'],'Enterprise'=>['enterprise-review']];
 public readonly string $manifest;public readonly string $skillsHash;
 function __construct(){$this->skillsHash=(new SkillRegistry())->hash;$this->manifest=AutomationPolicy::hash([1,self::OWNER,self::CUSTOMER,self::PROFESSIONAL,self::SAVABLE,self::PROFILES,$this->skillsHash,SmartAIPolicy::FIELDS]);}
 function ids(string $role):array{return match($role){'owner'=>self::OWNER,'customer'=>self::CUSTOMER,'professional'=>self::PROFESSIONAL,default=>[]};}
 function intent(mixed $value,string $role):string{
  if(!is_string($value)||strlen($value)>120||!preg_match('/^[A-Za-z][A-Za-z -]*$/D',$value))throw new InvalidArgumentException();
  $id=str_replace(' ','-',strtolower($value));if(!in_array($id,$this->ids($role),true))throw new InvalidArgumentException();return $id;
 }
 function catalog(string $role):array{$ids=$this->ids($role);$profiles=[];foreach(self::PROFILES as $name=>$p){$v=array_values(array_intersect($p,$ids));if($v)$profiles[]=['name'=>$name,'intents'=>$v];}
  $items=[];foreach($ids as $id)$items[]=['intent'=>$id,'label'=>ucwords(str_replace('-',' ',$id)),'fields'=>SmartAIPolicy::FIELDS[$id],'reviewable'=>in_array($id,self::SAVABLE,true)];
  return ['profiles'=>$profiles,'intents'=>$items,'manifest_hash'=>$this->manifest,'skills_manifest_hash'=>$this->skillsHash,'engine'=>'deterministic_local_v1','generative_model'=>false,'autonomous_execution'=>false];
 }
}
