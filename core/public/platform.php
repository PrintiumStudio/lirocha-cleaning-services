<?php
declare(strict_types=1);
use LiRocha\Core\{PlatformDatabase,PlatformIntelligence};
require __DIR__.'/../src/PlatformIntelligence.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{$raw=file_get_contents('php://input',false,null,0,16385);[$code,$data]=(new PlatformIntelligence(PlatformDatabase::connect()))->handle($_SERVER['REQUEST_METHOD']??'',parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/',$_GET,$_SERVER['HTTP_AUTHORIZATION']??'',$_SERVER['CONTENT_TYPE']??'',$raw===false?'':$raw);}catch(Throwable){$code=503;$data=['error'=>'Control plane unavailable'];}
http_response_code($code);echo json_encode($data,JSON_THROW_ON_ERROR);
