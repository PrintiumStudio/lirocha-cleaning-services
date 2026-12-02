<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
require_once __DIR__.'/PlatformDatabase.php';
require_once __DIR__.'/PlatformRegistry.php';
require_once __DIR__.'/PlatformPolicy.php';
require_once __DIR__.'/PlatformAuth.php';
require_once __DIR__.'/PlatformLedger.php';
final class PlatformIntelligence{
 const ROUTES=['auth/login','auth/logout','me','organizations/create','organizations/list','organizations/get','organizations/event','plans/create','plans/version','plans/list','plans/get','licenses/issue','licenses/event','licenses/list','licenses/get','branding/revise','branding/get','modules/event','modules/get','provision/status','audit/list','dashboard','catalog'];
 private PlatformLedger $l;private PlatformAuth $auth;
 function __construct(PDO $p){$this->l=new PlatformLedger($p);$this->auth=new PlatformAuth($p);}
 private function dispatch(string $op,array $a,array $actor):array{
  $l=$this->l;$v=PlatformPolicy::class;
  switch($op){
   case 'auth/logout':$v::exact($a,[]);$this->auth->logout($actor);return [200,['success'=>true]];
   case 'me':$v::exact($a,[]);return [200,['role'=>$actor['role'],'id'=>$actor['id']]];
   case 'catalog':$v::exact($a,[]);return [200,PlatformRegistry::catalog()];
   case 'organizations/list':$v::exact($a,[]);$out=[];foreach($l->q('SELECT id FROM platform.organizations ORDER BY created_at,id LIMIT 100')->fetchAll(PDO::FETCH_COLUMN) as $id)$out[]=$l->context($id);return [200,['items'=>$out]];
   case 'organizations/get':case 'branding/get':case 'modules/get':case 'provision/status':$v::exact($a,['organization_id']);$c=$l->context($v::uuid($a['organization_id']));return [200,match($op){'branding/get'=>['branding'=>$c['branding']],'modules/get'=>['effective_modules'=>$c['effective_modules'],'licensed_modules'=>$c['licensed_modules'],'disabled_modules'=>$c['disabled_modules']],'provision/status'=>['state'=>$c['provision_state'],'manifest_hash'=>$c['manifest_hash']],default=>$c}];
   case 'plans/list':$v::exact($a,[]);return [200,['items'=>$l->plans()]];
   case 'plans/get':$v::exact($a,['plan_version_id']);return [200,$l->planVersion($v::number($a['plan_version_id']))];
   case 'licenses/get':$v::exact($a,['license_id']);return [200,$l->license($v::uuid($a['license_id']))];
   case 'licenses/list':$v::exact($a,['organization_id']);$id=$v::uuid($a['organization_id']);$l->organization($id);$out=[];foreach($l->q('SELECT id FROM platform.licenses WHERE organization_id=? ORDER BY starts_at DESC LIMIT 100',[$id])->fetchAll(PDO::FETCH_COLUMN) as $i)$out[]=$l->license($i);return [200,['items'=>$out]];
   case 'audit/list':$v::exact($a,['after_id','limit']);$after=$v::number($a['after_id'],0);$lim=$v::number($a['limit'],1,50);return [200,['items'=>$l->q('SELECT id,actor_id,action,entity,created_at FROM platform.platform_audit_events WHERE id>? ORDER BY id LIMIT '.$lim,[$after])->fetchAll()]];
   case 'dashboard':$v::exact($a,[]);$rows=$l->q('SELECT id FROM platform.organizations ORDER BY id LIMIT 101')->fetchAll(PDO::FETCH_COLUMN);$active=0;foreach(array_slice($rows,0,100) as $id)if($l->context($id)['active'])$active++;return [200,['organizations'=>(int)$l->q('SELECT count(*) FROM platform.organizations')->fetchColumn(),'active_sample'=>$active,'partial'=>count($rows)>100,'plans'=>(int)$l->q('SELECT count(*) FROM platform.plans')->fetchColumn(),'commercial_billing_enabled'=>false]];
  }
  if($actor['role']!=='admin')throw new PlatformFault(403);
  $keys=match($op){
   'organizations/create'=>['slug','name','segment'],'organizations/event'=>['organization_id','expected_version','state'],
   'plans/create'=>['plan_id','name','seats','price_cents','modules'],'plans/version'=>['plan_id','expected_version','seats','price_cents','modules'],
   'licenses/issue'=>['organization_id','plan_version_id','kind','starts_at','ends_at'],'licenses/event'=>['license_id','expected_version','state'],
   'branding/revise'=>['organization_id','expected_version','name','tagline','primary','accent','monogram'],'modules/event'=>['organization_id','module','expected_version','enabled'],default=>throw new PlatformFault(404)};
  $v::exact($a,[...$keys,'confirmed','request_key']);
  return $l->write($actor,$op,$a,function()use($op,$a,$l,$v){
   switch($op){
    case 'organizations/create':$id=$v::newUuid();if((int)$l->q('SELECT count(*) FROM platform.organizations')->fetchColumn()>=100)throw new PlatformFault(409);$l->q('INSERT INTO platform.organizations(id,slug,name,segment) VALUES (?,?,?,?)',[$id,$v::slug($a['slug']),$v::text($a['name'],2,80),$v::choice($a['segment'],PlatformRegistry::SEGMENTS)]);$l->q("INSERT INTO platform.organization_events(organization_id,version,state) VALUES (?,1,'pending')",[$id]);return $l->context($id);
    case 'organizations/event':$id=$v::uuid($a['organization_id']);$l->organization($id);$expected=$v::number($a['expected_version']);$l->q('INSERT INTO platform.organization_events(organization_id,version,state) VALUES (?,?,?)',[$id,$expected+1,$v::choice($a['state'],['active','suspended','archived'])]);return $l->context($id);
    case 'plans/create':case 'plans/version':$id=$v::slug($a['plan_id']);$seats=$v::number($a['seats'],1,250);$price=$a['price_cents']===null?null:$v::number($a['price_cents'],0,100000000);$mods=$v::modules($a['modules']);if($op==='plans/create'){$l->q('INSERT INTO platform.plans(id,name) VALUES (?,?)',[$id,$v::text($a['name'],2,80)]);$expected=0;}else $expected=$v::number($a['expected_version']);return $l->addVersion($id,$expected,$seats,$price,$mods);
    case 'licenses/issue':$org=$v::uuid($a['organization_id']);$o=$l->organization($org);if($o['segment']!=='cleaning'||$l->context($org)['state']==='archived')throw new PlatformFault(409);$plan=$v::number($a['plan_version_id']);$l->planVersion($plan);$start=$v::time($a['starts_at']);$end=$v::time($a['ends_at']);$kind=$v::choice($a['kind'],['trial','term']);if(strtotime($end)<=strtotime($start)||strtotime($end)-strtotime($start)>($kind==='trial'?30:366)*86400||strtotime($end)<=time())throw new \InvalidArgumentException();if($l->q('SELECT 1 FROM platform.licenses WHERE organization_id=? AND starts_at<CAST(? AS timestamptz) AND ends_at>CAST(? AS timestamptz)',[$org,$end,$start])->fetchColumn())throw new PlatformFault(409);$id=$v::newUuid();$l->q('INSERT INTO platform.licenses(id,organization_id,plan_version_id,kind,starts_at,ends_at) VALUES (?,?,?,?,?,?)',[$id,$org,$plan,$kind,$start,$end]);$l->q("INSERT INTO platform.license_events(license_id,version,state) VALUES (?,1,'active')",[$id]);return $l->license($id);
    case 'licenses/event':$id=$v::uuid($a['license_id']);$current=$l->license($id);$expected=$v::number($a['expected_version']);if($current['version']!==$expected)throw new PlatformFault(409);$l->q('INSERT INTO platform.license_events(license_id,version,state) VALUES (?,?,?)',[$id,$expected+1,$v::choice($a['state'],['active','suspended','revoked'])]);return $l->license($id);
    case 'branding/revise':$org=$v::uuid($a['organization_id']);$l->organization($org);$expected=$v::number($a['expected_version'],0);$monogram=$a['monogram'];if(!is_string($monogram)||!preg_match('/^[A-Z0-9]{1,4}$/D',$monogram))throw new \InvalidArgumentException();$l->q('INSERT INTO platform.branding_versions(organization_id,version,name,tagline,primary_color,accent_color,monogram) VALUES (?,?,?,?,?,?,?)',[$org,$expected+1,$v::text($a['name'],2,80),$v::text($a['tagline'],0,100),$v::color($a['primary']),$v::color($a['accent']),$monogram]);return ['branding'=>$l->context($org)['branding']];
    case 'modules/event':$org=$v::uuid($a['organization_id']);$c=$l->context($org);$m=$v::choice($a['module'],PlatformRegistry::MODULES);$enabled=$v::bool($a['enabled']);$expected=$v::number($a['expected_version'],0);if($enabled&&!in_array($m,$c['licensed_modules'],true))throw new PlatformFault(409);$l->q('INSERT INTO platform.module_events(organization_id,module,version,enabled) VALUES (?,?,?,?)',[$org,$m,$expected+1,$enabled]);return ['module'=>$m,'version'=>$expected+1,'effective_modules'=>$l->context($org)['effective_modules']];
   }
   throw new PlatformFault(404);
  });
 }
 function handle(string $method,string $path,array $query,string $auth,string $type,string $raw):array{
  try{if(getenv('CORE_LAB')!=='1'||getenv('SYNMERON_MODE')!=='platform')throw new PlatformFault(503);if(!str_starts_with($path,'/v1/platform/'))throw new PlatformFault(404);$op=substr($path,13);if(!in_array($op,self::ROUTES,true))throw new PlatformFault(404);if($method!=='POST')throw new PlatformFault(405);if($query)throw new PlatformFault(400);if(strlen($raw)>16384)throw new PlatformFault(413);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')throw new PlatformFault(415);$a=PlatformPolicy::object($raw);if($op==='auth/login')return $this->auth->login($a);return $this->dispatch($op,$a,$this->auth->actor($auth));}
  catch(PlatformFault $e){return [$e->status,['error'=>'Platform request rejected']];}catch(\InvalidArgumentException|\JsonException){return [400,['error'=>'Invalid request']];}catch(\PDOException $e){return [in_array($e->getCode(),['23505','23514','23503'],true)?409:503,['error'=>'Platform request rejected']];}
 }
}
