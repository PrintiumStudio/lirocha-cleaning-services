<?php
declare(strict_types=1);
use LiRocha\Core\Database;
require __DIR__.'/../src/Database.php';

function sameInode(array $a,array $b):bool {
 return $a['dev']===$b['dev']&&$a['ino']===$b['ino'];
}
function privateRegular(array $s,array $dir):bool {
 return ($s['mode']&0170000)===0100000&&($s['mode']&0777)===0600&&$s['uid']===$dir['uid'];
}
$f=null;$tmp=null;$identity=null;$status=0;
try{
 if(PHP_SAPI!=='cli'||getenv('CORE_LAB')!=='1'||count($argv)!==2||!preg_match('/^[a-zA-Z0-9_-]+\.dump$/D',$argv[1]))throw new RuntimeException('Lab backup filename required');
 umask(0077);
 $dir='/lab-backups';clearstatcache(true,$dir);$dirStat=@lstat($dir);
 if(!$dirStat||($dirStat['mode']&0170000)!==0040000||($dirStat['mode']&0777)!==0700||realpath($dir)!==$dir||!is_writable($dir))throw new RuntimeException('Invalid destination');
 $target=$dir.'/'.$argv[1];clearstatcache(true,$target);
 // lstat detects dangling symlinks as well as existing regular files.
 if(is_link($target)||@lstat($target)!==false)throw new RuntimeException('Backup exists');
 $tmp=$dir.'/.snapshot-'.bin2hex(random_bytes(16));
 $f=@fopen($tmp,'x+b');if(!$f)throw new RuntimeException('Cannot reserve temporary backup');
 $identity=fstat($f);
 if(!$identity||!privateRegular($identity,$dirStat)||$identity['nlink']!==1)throw new RuntimeException('Invalid temporary file');
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('backup'),'PGCONNECT_TIMEOUT'=>'5'];
 // pg_dump writes to the already-open descriptor; it never reopens a pathname.
 $cmd=['/usr/lib/postgresql/18/bin/pg_dump','-h','db','-U','core_backup','-d','core_lab','--schema=core','--no-owner','--no-acl','--format=custom'];
 $proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>$f,2=>['file','/dev/null','w']],$pipes,null,$env);
 if(!is_resource($proc)||proc_close($proc)!==0||!fflush($f)||!fsync($f))throw new RuntimeException('Backup failed');
 $current=fstat($f);clearstatcache(true,$tmp);$named=@lstat($tmp);
 clearstatcache(true,$dir);$currentDir=@lstat($dir);
 if(!$current||!$named||!$currentDir||!sameInode($dirStat,$currentDir)||($currentDir['mode']&0777)!==0700||!sameInode($identity,$current)||!sameInode($identity,$named)||!privateRegular($named,$dirStat)||$named['nlink']!==1||$current['size']<5)throw new RuntimeException('Invalid backup destination');
 rewind($f);if(fread($f,5)!=='PGDMP')throw new RuntimeException('Invalid archive header');
 // Atomic no-replace publication: link fails if any target already exists,
 // including a dangling symlink created after the initial check.
 if(!@link($tmp,$target))throw new RuntimeException('Backup exists or cannot publish');
 clearstatcache(true,$target);$published=@lstat($target);
 if(!$published||!sameInode($identity,$published)||!privateRegular($published,$dirStat))throw new RuntimeException('Publication verification failed');
 echo "Lab backup verified nonempty\n";
}catch(Throwable){fwrite(STDERR,"Backup failed\n");$status=1;}
finally {
 if(is_resource($f))fclose($f);
 if($tmp!==null&&is_array($identity)){
  clearstatcache(true,$tmp);$s=@lstat($tmp);
  if($s&&sameInode($identity,$s)&&($s['mode']&0170000)===0100000)@unlink($tmp);
 }
}
exit($status);
