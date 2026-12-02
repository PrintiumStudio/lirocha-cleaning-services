<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use RuntimeException;
require_once __DIR__.'/PlatformIntelligence.php';
final class PlatformProvisioning{
 static function manifest():string{$files=glob(__DIR__.'/../migrations/*.sql');sort($files);if(count($files)!==18)throw new RuntimeException('Unexpected legacy migration count');$v=[];foreach($files as $f)$v[basename($f)]=hash_file('sha256',$f);return PlatformPolicy::hash($v);}
 static function verifyLegacy(PDO $p):void{$files=glob(__DIR__.'/../migrations/*.sql');sort($files);$rows=$p->query('SELECT id,checksum FROM core.schema_migrations ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);if(count($rows)!==18||count($files)!==18)throw new RuntimeException('Migration count mismatch');foreach($files as $f)if(!isset($rows[basename($f)])||!hash_equals(trim($rows[basename($f)]),hash_file('sha256',$f)))throw new RuntimeException('Migration checksum mismatch');}
 static function initialize(PDO $p):void{
  if($p->query("SELECT to_regnamespace('platform') IS NOT NULL")->fetchColumn())throw new RuntimeException('Control plane already initialized');
  PlatformDatabase::tx($p,function()use($p){
   $p->exec('REVOKE CONNECT ON DATABASE platform_lab,postgres,template1 FROM PUBLIC; REVOKE CREATE ON SCHEMA public FROM PUBLIC');
   foreach(['platform_runtime','platform_backup'] as $role){$secret=PlatformDatabase::secret($role);$p->exec("CREATE ROLE $role LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS PASSWORD ".$p->quote($secret));$p->exec("GRANT CONNECT ON DATABASE platform_lab TO $role");}
   $p->exec(file_get_contents(__DIR__.'/platform-migrations/001_control_plane.sql'));
   $l=new PlatformLedger($p);foreach(PlatformRegistry::PLANS as $id=>$seats){$l->q('INSERT INTO platform.plans(id,name) VALUES (?,?)',[$id,ucfirst($id)]);$l->addVersion($id,0,$seats,null,PlatformRegistry::plan($id));}
  });
 }
 static function createUser(PDO $p,string $email,string $role,string $pw):void{PlatformDatabase::q($p,'INSERT INTO platform.platform_users(email,role,password_hash) VALUES (?,?,?)',[PlatformAuth::email($email),PlatformPolicy::choice($role,['admin','auditor']),password_hash(PlatformAuth::password($pw),PASSWORD_DEFAULT)]);}
 static function register(PDO $p,string $id,string $secret):string{
  $id=PlatformPolicy::uuid($id);if(!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new RuntimeException('Invalid guard secret');$role='tenant_guard_'.str_replace('-','',$id);
  return PlatformDatabase::tx($p,function()use($p,$id,$secret,$role){$l=new PlatformLedger($p);$l->lock();$o=$l->organization($id);if($o['segment']!=='cleaning'||$l->context($id)['state']!=='pending')throw new RuntimeException('Invalid organization');$p->exec("CREATE ROLE $role LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS PASSWORD ".$p->quote($secret));$p->exec("GRANT CONNECT ON DATABASE platform_lab TO $role; GRANT USAGE ON SCHEMA platform TO $role; GRANT EXECUTE ON FUNCTION platform.tenant_context() TO $role");$l->q('INSERT INTO platform.tenant_guard_roles(role_name,organization_id) VALUES (?,?)',[$role,$id]);$l->q("INSERT INTO platform.provision_events(organization_id,version,state) VALUES (?,1,'pending')",[$id]);return $role;});
 }
 static function ready(PDO $p,string $id,array $a):void{
  PlatformPolicy::exact($a,['organization_id','manifest_hash','owner_count','binding_verified']);if($id!==$a['organization_id']||$a['manifest_hash']!==self::manifest()||$a['owner_count']!==1||$a['binding_verified']!==true)throw new RuntimeException('Invalid local attestation');
  PlatformDatabase::tx($p,function()use($p,$id,$a){$l=new PlatformLedger($p);$l->lock();$l->q("INSERT INTO platform.provision_events(organization_id,version,state,manifest_hash) VALUES (?,2,'verified',?)",[$id,$a['manifest_hash']]);$l->q("INSERT INTO platform.provision_events(organization_id,version,state,manifest_hash) VALUES (?,3,'ready',?)",[$id,$a['manifest_hash']]);$l->q("INSERT INTO platform.platform_audit_events(action,entity) VALUES ('provision-ready',?)",[$id]);});
 }
 static function bind(PDO $p,string $id,int $owner,bool $invalidate):array{
  $id=PlatformPolicy::uuid($id);self::verifyLegacy($p);
  return PlatformDatabase::tx($p,function()use($p,$id,$owner,$invalidate){
   $p->exec('SELECT pg_advisory_xact_lock(781218)');
   if($p->query("SELECT to_regclass('core.tenant_binding') IS NOT NULL")->fetchColumn())throw new RuntimeException('Already bound');
   $u=PlatformDatabase::q($p,"SELECT u.id FROM core.users u JOIN core.roles r ON r.id=u.role_id WHERE u.id=? AND u.active AND r.name='owner'",[$owner])->fetchColumn();if(!$u)throw new RuntimeException('Owner not found');
   $s=$p->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();if($s!==false&&(int)$s!==$owner)throw new RuntimeException('Canonical owner mismatch');
   if($invalidate){
    // Only disposable migrated copy: invalidate sessions and portal capabilities, keep business history.
    $p->exec("UPDATE core.auth_sessions SET revoked_at=now() WHERE revoked_at IS NULL; UPDATE core.portal_sessions SET revoked_at=now() WHERE revoked_at IS NULL; UPDATE core.professional_sessions SET revoked_at=now() WHERE revoked_at IS NULL");
    PlatformDatabase::q($p,'INSERT INTO core.portal_revocations(account_id,author_id) SELECT id,owner_id FROM core.portal_accounts ON CONFLICT DO NOTHING');
    PlatformDatabase::q($p,'INSERT INTO core.professional_revocations(account_id,author_id) SELECT id,owner_id FROM core.professional_accounts ON CONFLICT DO NOTHING');
    $p->exec("UPDATE core.tracking_sessions SET status=CASE WHEN status='completed' THEN status ELSE 'stopped' END,lat=NULL,lon=NULL,accuracy=NULL,fix_at=NULL,cleaner_hash=encode(sha256(convert_to(gen_random_uuid()::text,'UTF8')),'hex'),customer_hash=encode(sha256(convert_to(gen_random_uuid()::text,'UTF8')),'hex'),updated_at=now()");
    PlatformDatabase::q($p,"UPDATE core.users SET active=false WHERE id<>? AND role_id=(SELECT id FROM core.roles WHERE name='owner')",[$owner]);
   }
   if((int)$p->query("SELECT count(*) FROM core.users u JOIN core.roles r ON r.id=u.role_id WHERE u.active AND r.name='owner'")->fetchColumn()!==1)throw new RuntimeException('Exactly one active owner required');
   $p->exec(file_get_contents(__DIR__.'/platform-migrations/002_tenant_binding.sql'));
   PlatformDatabase::q($p,'INSERT INTO core.tenant_binding(organization_id,manifest_hash,owner_id) VALUES (?,?,?)',[$id,self::manifest(),$owner]);
   return ['organization_id'=>$id,'manifest_hash'=>self::manifest(),'owner_count'=>1,'binding_verified'=>true];
  });
 }
}
