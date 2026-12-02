<?php
declare(strict_types=1);
use LiRocha\Core\{Database,PlatformProvisioning,PlatformPolicy};
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/PlatformProvisioning.php';
try{
 if(PHP_SAPI!=='cli'||getenv('CORE_LAB')!=='1'||getenv('SYNMERON_MODE')!=='tenant'||count($argv)!==4||!in_array($argv[3],['fresh','migrated-copy'],true))throw new RuntimeException();
 $id=PlatformPolicy::uuid($argv[1]);if($id!==getenv('SYNMERON_ORGANIZATION_ID')||!ctype_digit($argv[2]))throw new RuntimeException();
 $v=PlatformProvisioning::bind(Database::connect('migrator'),$id,(int)$argv[2],$argv[3]==='migrated-copy');echo json_encode($v,JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){$code=$e instanceof PDOException&&preg_match('/^[0-9A-Z]{5}$/D',(string)$e->getCode())?'SQLSTATE '.$e->getCode():get_class($e);fwrite(STDERR,"Tenant provisioning rejected ($code)\n");exit(1);}
