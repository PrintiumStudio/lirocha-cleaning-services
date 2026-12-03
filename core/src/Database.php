<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use RuntimeException;
use Throwable;
final class Database {
 public static function secret(string $role): string {
  if (!in_array($role,['admin','migrator','runtime','backup'],true)) throw new RuntimeException('Unknown identity');
  $value=trim((string)file_get_contents('/run/secrets/'.$role));
  if (!preg_match('/^[a-f0-9]{64}$/D',$value)) throw new RuntimeException('Invalid lab secret');
  return $value;
 }
 public static function connect(string $role='runtime',string $db='core_lab'): PDO {
  if (getenv('CORE_LAB')!=='1'||!in_array($db,['core_lab','core_restore'],true)) throw new RuntimeException('Disposable lab only');
  if ($db==='core_restore'&&$role!=='admin') throw new RuntimeException('Restore identity required');
  $p=new PDO('pgsql:host=db;port=5432;dbname='.$db.';connect_timeout=5','core_'.$role,self::secret($role),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $p->exec("SET statement_timeout='8s'; SET lock_timeout='3s'; SET timezone='UTC'");
  return $p;
 }
 public static function initialize():void {
  $p=self::connect('admin');
  self::transaction($p,function()use($p){
   $p->exec("SELECT pg_advisory_xact_lock(781206)");
   $p->exec("REVOKE CONNECT ON DATABASE core_lab,postgres,template1 FROM PUBLIC; REVOKE CREATE ON SCHEMA public FROM PUBLIC");
   foreach(['migrator','runtime','backup'] as $r){
    $name='core_'.$r;
    $q=$p->prepare('SELECT 1 FROM pg_roles WHERE rolname=?');$q->execute([$name]);
    if(!$q->fetchColumn())$p->exec("CREATE ROLE ".$name." LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS PASSWORD ".$p->quote(self::secret($r)));
    $p->exec("GRANT CONNECT ON DATABASE core_lab TO ".$name);
   }
   $p->exec("CREATE SCHEMA IF NOT EXISTS core AUTHORIZATION core_migrator; REVOKE ALL ON SCHEMA core FROM PUBLIC");
  });
 }
 public static function transaction(PDO $p,callable $work): mixed {
  $p->beginTransaction();try{$result=$work();$p->commit();return $result;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public static function migrate(PDO $p,string $dir):void {
  self::transaction($p,function()use($p,$dir){
   $p->exec("SELECT pg_advisory_xact_lock(781207)");
   $p->exec("CREATE TABLE IF NOT EXISTS core.schema_migrations (id text PRIMARY KEY, checksum char(64) NOT NULL, applied_at timestamptz NOT NULL DEFAULT now())");
   $paths=glob($dir.'/*.sql');if(!$paths)throw new RuntimeException('No migration files');sort($paths);
   $existing=$p->query("SELECT id,checksum FROM core.schema_migrations")->fetchAll(PDO::FETCH_KEY_PAIR);
   foreach($existing as $id=>$checksum){if(!in_array($dir.'/'.$id,$paths,true)||!hash_equals(trim($checksum),hash_file('sha256',$dir.'/'.$id)))throw new RuntimeException('Migration checksum mismatch');}
   foreach($paths as $path){
    $id=basename($path);if(!preg_match('/^[0-9]{3}_[a-z0-9_]+\.sql$/D',$id))throw new RuntimeException('Invalid migration id');
    if(isset($existing[$id]))continue;
    $sql=file_get_contents($path);if($sql===false)throw new RuntimeException('Migration unreadable');
    $p->exec($sql);$q=$p->prepare("INSERT INTO core.schema_migrations(id,checksum) VALUES (?,?)");$q->execute([$id,hash('sha256',$sql)]);
   }
   $p->exec("GRANT SELECT ON core.schema_migrations TO core_backup");
  });
 }
}
