<?php
declare(strict_types=1);
use LiRocha\Core\PlatformDatabase;
require_once __DIR__.'/database-excellence.php';
try{
 DatabaseExcellence::guard('platform');
 $p=PlatformDatabase::connect('platform_admin');$rest=PlatformDatabase::connect('platform_admin','platform_restore');
 DatabaseExcellence::identities($p,['platform_runtime','platform_backup'],'platform','core','platform_lab','platform_restore');
 foreach([$p,$rest] as $db){
  DatabaseExcellence::read($db,function(PDO $db){
   DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT has_table_privilege('platform_runtime','platform.tenant_guard_roles','SELECT') OR has_table_privilege('platform_runtime','platform.provision_events','INSERT')")===false,'control protected metadata grants');
   DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT NOT EXISTS(SELECT 1 FROM platform.tenant_guard_roles g LEFT JOIN pg_roles r ON r.rolname=g.role_name WHERE r.oid IS NULL OR NOT r.rolcanlogin OR r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls OR r.rolinherit)")===true,'guard roles least privilege');
   $guards=DatabaseExcellence::rows($db,"SELECT role_name::text role FROM platform.tenant_guard_roles ORDER BY role_name");
   DatabaseExcellence::check(count($guards)>=2,'independent guard identities');
   foreach($guards as $row){
    $role=$row['role'];
    DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT has_function_privilege(?::text,'platform.tenant_context()','EXECUTE') AND NOT has_function_privilege(?::text,'platform.context_for(uuid)','EXECUTE')",[$role,$role])===true,'guard executes scoped context only');
    DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT NOT EXISTS(SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='platform' AND c.relkind IN ('r','p') AND (has_table_privilege(?::text,c.oid,'SELECT,INSERT,UPDATE,DELETE,TRUNCATE') OR has_any_column_privilege(?::text,c.oid,'SELECT,INSERT,UPDATE,REFERENCES')))",[$role,$role])===true,'guard denied control table/column grants');
   }
  });
 }
 $live=DatabaseExcellence::catalog($p,'platform',15);$copy=DatabaseExcellence::catalog($rest,'platform',15);
 DatabaseExcellence::check($live===$copy,'control source and restored catalog/ACL SHA256 identical');
 $runtime=PlatformDatabase::connect();
 DatabaseExcellence::plans($runtime,['organization_page'=>'SELECT id FROM platform.organizations ORDER BY id LIMIT 25','license_window'=>'SELECT id FROM platform.licenses WHERE ends_at>now() ORDER BY ends_at LIMIT 25'],'platform');
 DatabaseExcellence::lock($runtime,PlatformDatabase::connect());
 echo 'DB12 platform audit PASS checks='.DatabaseExcellence::count()."\n";
}catch(Throwable $e){fwrite(STDERR,"DB12 platform audit failed: ".($e instanceof PDOException?'SQLSTATE '.$e->getCode():($e instanceof RuntimeException?$e->getMessage():get_class($e)))."\n");exit(1);}
