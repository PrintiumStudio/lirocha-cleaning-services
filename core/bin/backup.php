<?php
declare(strict_types=1);
use LiRocha\Core\Database;
require __DIR__.'/../src/Database.php';
try{
 if(PHP_SAPI!=='cli'||getenv('CORE_LAB')!=='1'||count($argv)!==2||!preg_match('/^[a-zA-Z0-9_-]+\.dump$/D',$argv[1]))throw new RuntimeException('Lab backup filename required');
 $dir='/lab-backups';if(is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Invalid destination');
 umask(0077);$target=$dir.'/'.$argv[1];$f=fopen($target,'x');if(!$f)throw new RuntimeException('Backup exists');fclose($f);
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('backup'),'PGCONNECT_TIMEOUT'=>'5'];
 $cmd=['/usr/lib/postgresql/18/bin/pg_dump','-h','db','-U','core_backup','-d','core_lab','--schema=core','--no-owner','--no-acl','--format=custom','--file='.$target];
 $proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);
 if(!is_resource($proc)||proc_close($proc)!==0||filesize($target)===0){unlink($target);throw new RuntimeException('Backup failed');}
 echo "Lab backup verified nonempty\n";
}catch(Throwable){fwrite(STDERR,"Backup failed\n");exit(1);}
