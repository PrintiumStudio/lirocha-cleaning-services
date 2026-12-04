<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class CrmBridge{
 public static function snapshot(array $v):array{
  // Shape mirrors AdminOperations, never accepts contact rows, credentials or a live identifier.
  $v=SL::exact($v,['lead_status','estimate_status','has_client','synthetic']);
  SL::one($v['lead_status'],['new','contacted','closed','converted']);
  SL::one($v['estimate_status'],['draft','requested','accepted','declined','expired']);
  if($v['synthetic']!==true||!is_bool($v['has_client'])||($v['lead_status']==='converted'&&!$v['has_client']))throw new Denied('sales_crm_invalid');
  return $v+['read_only'=>true,'conversion_authorized'=>false];
 }
 public static function next(string $current):array{
  return match($current){'new'=>['contacted','closed'],'contacted'=>['closed'],default=>[]};
 }
 public static function conversionRequires(string $current):bool{return $current==='contacted';}
 public static function aggregate(array $v):array{
  $v=SL::exact($v,['leads','clients','estimates','jobs','upcoming','synthetic']);if($v['synthetic']!==true)throw new Denied('sales_crm_invalid');unset($v['synthetic']);
  foreach(['leads'=>['new','contacted','closed','converted'],'estimates'=>['draft','requested','accepted','declined','expired'],'jobs'=>['pending','scheduled','active','completed','cancelled']] as $k=>$allowed){
   if(!is_array($v[$k]))throw new Denied('sales_crm_invalid');foreach($v[$k] as $status=>$n){SL::one($status,$allowed);SL::n($n,0,1000000);}
  }
  SL::n($v['clients'],0,1000000);SL::n($v['upcoming'],0,1000000);return ['overview'=>$v,'synthetic'=>true,'read_only'=>true];
 }
}
