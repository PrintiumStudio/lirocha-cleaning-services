<?php
declare(strict_types=1);
use LiRocha\Core\Database;
require __DIR__.'/../src/Database.php';
try{
 if(PHP_SAPI!=='cli')throw new RuntimeException('CLI only');
 if(($argv[1]??'')==='--initialize-lab')Database::initialize();
 elseif(count($argv)!==1)throw new RuntimeException('Unknown argument');
 Database::migrate(Database::connect('migrator'),__DIR__.'/../migrations');echo "Migration verified\n";
}catch(Throwable){fwrite(STDERR,"Migration failed\n");exit(1);}
