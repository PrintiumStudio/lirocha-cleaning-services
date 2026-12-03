<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
try{
 if(PHP_SAPI!=='cli'||count($argv)!==3)throw new RuntimeException('CLI email role required');
 $password=rtrim((string)fgets(STDIN,256),"\r\n");
 Auth::bootstrap(Database::connect('migrator'),$argv[1],$argv[2],$password);echo "Lab user created\n";
}catch(Throwable){fwrite(STDERR,"Bootstrap failed\n");exit(1);}
