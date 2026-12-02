<?php
declare(strict_types=1);
use LiRocha\Core\{Database,PlatformDatabase,PlatformPolicy,PlatformProvisioning};
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/PlatformProvisioning.php';
// Disposable CLI only. Backup uses existing scoped backup identity; restore into
// an isolated quarantine database, never over a live tenant or control plane.
function executeRecovery(array $cmd,array $env,$out):void{$proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>$out,2=>['file','/dev/null','w']],$pipes,null,$env);if(!is_resource($proc)||proc_close($proc)!==0)throw new RuntimeException('Archive operation failed');}
function binding(PDO $p,string $id):array{$b=$p->query('SELECT organization_id,manifest_hash,owner_id FROM core.tenant_binding WHERE singleton')->fetch();if(!$b||$b['organization_id']!==$id||trim($b['manifest_hash'])!==PlatformProvisioning::manifest())throw new RuntimeException('Binding mismatch');return $b;}
function privateFile(string $p):bool{$s=@lstat($p);return $s&&($s['mode']&0170000)===0100000&&($s['mode']&0777)===0600&&$s['nlink']===1;}
try{
 if(PHP_SAPI!=='cli'||getenv('CORE_LAB')!=='1'||count($argv)!==3||!in_array($argv[1],['backup','restore-check'],true)||!preg_match('/^[a-z0-9_-]{1,60}$/D',$argv[2]))throw new RuntimeException();
 $mode=getenv('SYNMERON_MODE');if(!in_array($mode,['tenant','platform'],true))throw new RuntimeException();$tenant=$mode==='tenant';
 $id=$tenant?PlatformPolicy::uuid(getenv('SYNMERON_ORGANIZATION_ID')):'platform';$schema=$tenant?'core':'platform';$db=$tenant?'core_lab':'platform_lab';$restore=$tenant?'core_restore':'platform_restore';$host=$tenant?'db':'control-db';$admin=$tenant?'core_admin':'platform_admin';$backup=$tenant?'core_backup':'platform_backup';
 $p=$tenant?Database::connect('migrator'):PlatformDatabase::connect('platform_admin');if($tenant){binding($p,$id);PlatformProvisioning::verifyLegacy($p);}
 umask(0077);$dir='/lab-backups';$s=lstat($dir);if(realpath($dir)!==$dir||($s['mode']&0777)!==0700||!is_writable($dir))throw new RuntimeException();
 $file=$dir.'/'.$argv[2].'.dump';$manifest=$dir.'/'.$argv[2].'.json';
 $secret=$tenant?Database::secret('backup'):PlatformDatabase::secret('platform_backup');$adminSecret=$tenant?Database::secret('admin'):PlatformDatabase::secret('platform_admin');
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>$secret,'PGCONNECT_TIMEOUT'=>'5'];
 if($argv[1]==='backup'){
  if(@lstat($file)!==false||@lstat($manifest)!==false)throw new RuntimeException('Archive exists');$tmp=$dir.'/.'.bin2hex(random_bytes(16));$f=fopen($tmp,'x+b');if(!$f)throw new RuntimeException();
  try{executeRecovery(['/usr/lib/postgresql/18/bin/pg_dump','-h',$host,'-U',$backup,'-d',$db,'--schema='.$schema,'--format=custom'],$env,$f);if(!fflush($f)||!fsync($f))throw new RuntimeException();rewind($f);if(fread($f,5)!=='PGDMP')throw new RuntimeException();$hash=hash_file('sha256',$tmp);if(!link($tmp,$file))throw new RuntimeException();}finally{fclose($f);unlink($tmp);}
  $meta=['organization_id'=>$id,'schema'=>$schema,'manifest_hash'=>PlatformProvisioning::manifest(),'archive_sha256'=>$hash];$m=fopen($manifest,'x+b');if(!$m)throw new RuntimeException();fwrite($m,json_encode($meta,JSON_THROW_ON_ERROR));fflush($m);fsync($m);fclose($m);echo "Backup verified\n";
 }else{
  if(!privateFile($file)||!privateFile($manifest))throw new RuntimeException('Invalid archive');$m=json_decode(file_get_contents($manifest),true,8,JSON_THROW_ON_ERROR);if($m!==['organization_id'=>$id,'schema'=>$schema,'manifest_hash'=>PlatformProvisioning::manifest(),'archive_sha256'=>hash_file('sha256',$file)])throw new RuntimeException('Archive identity mismatch');
  $a=$tenant?Database::connect('admin'):PlatformDatabase::connect('platform_admin');if($a->query("SELECT 1 FROM pg_database WHERE datname=".$a->quote($restore))->fetchColumn())throw new RuntimeException('Quarantine already exists');
  $a->exec("CREATE DATABASE $restore");$a->exec("REVOKE CONNECT ON DATABASE $restore FROM PUBLIC");
  executeRecovery(['/usr/lib/postgresql/18/bin/pg_restore','-h',$host,'-U',$admin,'-d',$restore,'--exit-on-error',$file],['PATH'=>getenv('PATH'),'PGPASSWORD'=>$adminSecret,'PGCONNECT_TIMEOUT'=>'5'],['file','/dev/null','w']);
  $rest=$tenant?Database::connect('admin',$restore):PlatformDatabase::connect('platform_admin',$restore);if($tenant){binding($rest,$id);PlatformProvisioning::verifyLegacy($rest);}
  // Exact all-table digests incl events; table names come only from catalog and are quoted.
  $tables=$p->query("SELECT tablename FROM pg_tables WHERE schemaname=".$p->quote($schema)." ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
  foreach($tables as $t){if(!preg_match('/^[a-z_][a-z0-9_]*$/D',$t))throw new RuntimeException();$sql="SELECT md5(coalesce(string_agg(payload::text,',' ORDER BY payload::text),'')) FROM (SELECT to_jsonb(x) payload FROM $schema.$t x) z";if($p->query($sql)->fetchColumn()!==$rest->query($sql)->fetchColumn())throw new RuntimeException('Digest mismatch');}
  echo "Quarantine restore verified ".count($tables)." tables\n";
 }
}catch(Throwable){fwrite(STDERR,"Recovery rejected\n");exit(1);}
