<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
require_once __DIR__.'/PlatformDatabase.php';
require_once __DIR__.'/PlatformRegistry.php';
require_once __DIR__.'/PlatformPolicy.php';
require_once __DIR__.'/PlatformProvisioning.php';
final class TenantGuard{
 function __construct(private PDO $p){}
 function configured():bool{
  $installed=$this->p->query("SELECT to_regclass('core.tenant_binding') IS NOT NULL")->fetchColumn()===true;
  $mode=getenv('SYNMERON_MODE');if($mode==='tenant'){if(!$installed)throw new PlatformFault(503);return true;}
  if($installed||($mode!==false&&$mode!==''&&$mode!=='legacy'))throw new PlatformFault(503);return false;
 }
 function context():array{
  $id=PlatformPolicy::uuid(getenv('SYNMERON_ORGANIZATION_ID'));$role=getenv('SYNMERON_GUARD_ROLE');if($role!=='tenant_guard_'.str_replace('-','',$id))throw new PlatformFault(503);
  $b=$this->p->query('SELECT organization_id,manifest_hash,owner_id FROM core.tenant_binding WHERE singleton')->fetch();
  if(!$b||$b['organization_id']!==$id||!hash_equals(trim($b['manifest_hash']),PlatformProvisioning::manifest()))throw new PlatformFault(503);
  $c=PlatformDatabase::connect('tenant_guard')->query('SELECT platform.tenant_context()')->fetchColumn();if(!$c)throw new PlatformFault(503);$v=json_decode($c,true,16,JSON_THROW_ON_ERROR);
  if($v['organization_id']!==$id||($v['provision_state']==='ready'&&!hash_equals((string)$v['manifest_hash'],trim($b['manifest_hash']))))throw new PlatformFault(503);
  return PlatformPolicy::context($v);
 }
 function authorize(string $path,string $method):array{
  $needed=PlatformRegistry::route($path,$method);if($needed===null)throw new PlatformFault(404);
  $v=$this->context();
  if($path==='/v1/tenant/context'||($method==='POST'&&in_array($path,['/v1/auth/logout','/v1/customer-portal/logout','/v1/professional-portal/logout'],true)))return $v;
  if(!$v['active'])throw new PlatformFault(403);
  if(array_diff($needed,$v['effective_modules']))throw new PlatformFault(403);
  return $v;
 }
 static function publicContext(array $v):array{return ['organization_id'=>$v['organization_id'],'slug'=>$v['slug'],'segment'=>$v['segment'],'active'=>$v['active'],'effective_modules'=>$v['effective_modules'],'branding'=>$v['branding'],'plan_id'=>$v['plan_id'],'seats'=>$v['seats'],'commercial_billing_enabled'=>false];}
}
