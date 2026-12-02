<?php
declare(strict_types=1);
use LiRocha\Core\{PlatformDatabase,PlatformProvisioning,PlatformPolicy};
require __DIR__.'/../src/PlatformProvisioning.php';
try{
 if(PHP_SAPI!=='cli'||getenv('SYNMERON_MODE')!=='platform')throw new RuntimeException();
 $p=PlatformDatabase::connect('platform_admin');$action=$argv[1]??'';
 if($action==='initialize'&&count($argv)===2){PlatformProvisioning::initialize($p);echo "Control plane initialized\n";}
 elseif($action==='user'&&count($argv)===4){PlatformProvisioning::createUser($p,$argv[2],$argv[3],rtrim((string)fgets(STDIN,256),"\r\n"));echo "Platform identity created\n";}
 elseif($action==='register'&&count($argv)===3){echo PlatformProvisioning::register($p,$argv[2],rtrim((string)fgets(STDIN,256),"\r\n"))."\n";}
 elseif($action==='ready'&&count($argv)===3){PlatformProvisioning::ready($p,PlatformPolicy::uuid($argv[2]),PlatformPolicy::object((string)fgets(STDIN,4096)));echo "Local attestation recorded\n";}
 else throw new RuntimeException();
}catch(Throwable $e){$stage=in_array($argv[1]??'',['initialize','user','register','ready'],true)?$argv[1]:'invalid';$code=$e instanceof PDOException&&preg_match('/^[0-9A-Z]{5}$/D',(string)$e->getCode())?' SQLSTATE '.$e->getCode():' '.get_class($e);fwrite(STDERR,"Platform bootstrap rejected ($stage;$code)\n");exit(1);}
