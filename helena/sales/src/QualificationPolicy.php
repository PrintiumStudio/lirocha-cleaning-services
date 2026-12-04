<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/ScopePolicy.php';
final class QualificationPolicy{
 public static function assess(array $v):array{
  $v=ScopePolicy::validate($v);$missing=[];
  foreach($v as $k=>$x)if($x===null)$missing[]=$k;
  $flags=[];
  if(in_array($v['service'],['airbnb','post_construction'],true))$flags[]='unsupported_service';
  if($v['city']==='Other')$flags[]='coverage_review';
  if($v['risk']!==null&&$v['risk']!=='none')$flags[]='risk_review';
  if($v['profile']!==null){
   foreach($v['profile']['rooms'] as $r)if($r['delicate']){$flags[]='surface_review';break;}
   if($v['profile']['restrictions'])$flags[]='restriction_review';
  }
  return ['decision'=>$missing?'incomplete':($flags?'manual_review':'qualified'),'missing'=>$missing,'flags'=>$flags,'eligibility_is_not_acceptance'=>true];
 }
}
