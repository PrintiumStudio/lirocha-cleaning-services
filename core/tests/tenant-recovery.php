<?php
declare(strict_types=1);
use LiRocha\Core\{Database,PlatformDatabase,PlatformProvisioning,PlatformPolicy};
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/PlatformProvisioning.php';
try{
 $mode=getenv('SYNMERON_MODE');if($mode==='tenant'){
  $p=Database::connect('migrator');$rest=Database::connect('admin','core_restore');$id=PlatformPolicy::uuid(getenv('SYNMERON_ORGANIZATION_ID'));
  foreach([$p,$rest] as $x){PlatformProvisioning::verifyLegacy($x);$v=$x->query('SELECT organization_id FROM core.tenant_binding WHERE singleton')->fetchColumn();if($v!==$id)throw new RuntimeException('Wrong binding');
   if($x->query("SELECT has_table_privilege('core_runtime','core.users','INSERT') OR has_table_privilege('core_runtime','core.tenant_binding','UPDATE') OR has_table_privilege('core_runtime','core.tenant_member_invites','SELECT')")->fetchColumn()!==false)throw new RuntimeException('Unexpected restored ACL');
   if($x->query("SELECT has_function_privilege('core_runtime','core.tenant_members(character)','EXECUTE')")->fetchColumn()!==true)throw new RuntimeException('Missing restored function ACL');
  }
  echo "PASS tenant binding, 18 migration hashes and restored ACL\n";
 }elseif($mode==='platform'){
  $p=PlatformDatabase::connect('platform_admin','platform_restore');if($p->query("SELECT has_table_privilege('platform_runtime','platform.tenant_guard_roles','SELECT') OR has_table_privilege('platform_runtime','platform.provision_events','INSERT')")->fetchColumn()!==false)throw new RuntimeException('Unexpected restored control ACL');echo "PASS restored control ACL\n";
 }else throw new RuntimeException();
}catch(Throwable $e){fwrite(STDERR,"Recovery ACL check failed\n");exit(1);}
