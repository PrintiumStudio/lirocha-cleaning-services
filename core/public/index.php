<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Api;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try{
 $body=file_get_contents('php://input',false,null,0,16385);
 [$code,$data]=(new Api(Database::connect()))->handle($_SERVER['REQUEST_METHOD']??'',parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/',$_GET,$_SERVER['HTTP_AUTHORIZATION']??'',$_SERVER['CONTENT_TYPE']??'',$body===false?'':$body);
}catch(Throwable){$code=503;$data=['error'=>'Temporarily unavailable'];}
http_response_code($code);echo json_encode($data,JSON_THROW_ON_ERROR);
