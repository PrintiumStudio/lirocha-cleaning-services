<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use RuntimeException;
final class PlatformDatabase{
 static function secret(string $role):string{
  if(!in_array($role,['platform_admin','platform_runtime','platform_backup','tenant_guard'],true))throw new RuntimeException('Unknown local identity');
  $v=trim((string)file_get_contents('/run/secrets/'.$role));if(!preg_match('/^[a-f0-9]{64}$/D',$v))throw new RuntimeException('Missing local identity');return $v;
 }
 static function connect(string $role='platform_runtime',string $db='platform_lab'):PDO{
  if(getenv('CORE_LAB')!=='1'||!in_array($db,['platform_lab','platform_restore'],true))throw new RuntimeException('Disposable control plane only');
  if($role==='tenant_guard'){if($db!=='platform_lab'||getenv('SYNMERON_MODE')!=='tenant')throw new RuntimeException('Invalid tenant mode');$user=getenv('SYNMERON_GUARD_ROLE');if(!is_string($user)||!preg_match('/^tenant_guard_[a-f0-9]{32}$/D',$user))throw new RuntimeException('Invalid binding');}
  else{if(getenv('SYNMERON_MODE')!=='platform'||!in_array($role,['platform_admin','platform_runtime','platform_backup'],true)||($db==='platform_restore'&&$role!=='platform_admin'))throw new RuntimeException('Invalid platform mode');$user=$role;}
  $p=new PDO('pgsql:host=control-db;port=5432;dbname='.$db.';connect_timeout=3',$user,self::secret($role),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $p->exec("SET statement_timeout='5s'; SET lock_timeout='3s'; SET timezone='UTC'");return $p;
 }
 static function q(PDO $p,string $sql,array $args=[]):\PDOStatement{$s=$p->prepare($sql);foreach(array_values($args) as $i=>$v)$s->bindValue($i+1,$v,$v===null?PDO::PARAM_NULL:(is_bool($v)?PDO::PARAM_BOOL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)));$s->execute();return $s;}
 static function tx(PDO $p,callable $fn):mixed{$p->beginTransaction();try{$v=$fn();$p->commit();return $v;}catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}}
}
