<?php
declare(strict_types=1);
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
function reply(int $s,array $v):never{http_response_code($s);header('Content-Type: application/json; charset=utf-8');echo json_encode($v,JSON_THROW_ON_ERROR);exit;}
if(getenv('CORE_LAB')!=='1'||getenv('SYNMERON_MODE')!=='platform')reply(503,['error'=>'Private platform lab only']);
$host=$_SERVER['HTTP_HOST']??'';if(!preg_match('/^127\.0\.0\.1:[0-9]{1,5}$/D',$host))reply(403,['error'=>'Loopback required']);
$uri=$_SERVER['REQUEST_URI']??'/';$path=parse_url($uri,PHP_URL_PATH);$method=$_SERVER['REQUEST_METHOD']??'';if(!is_string($path)||parse_url($uri,PHP_URL_QUERY)!==null)reply(400,['error'=>'Invalid path']);
$files=['/'=>['platform.html','text/html'],'/platform.js'=>['platform.js','text/javascript'],'/style.css'=>['style.css','text/css']];
if(isset($files[$path])){if($method!=='GET')reply(405,['error'=>'Method not allowed']);header('Content-Type: '.$files[$path][1].'; charset=utf-8');readfile(__DIR__.'/'.$files[$path][0]);exit;}
if(!preg_match('~^/api/v1/platform/(auth/(login|logout)|me|organizations/(create|list|get|event)|plans/(create|version|list|get)|licenses/(issue|event|list|get)|branding/(revise|get)|modules/(event|get)|provision/status|audit/list|dashboard|catalog)$~D',$path))reply(404,['error'=>'Not found']);
if($method!=='POST')reply(405,['error'=>'Method not allowed']);if(($_SERVER['HTTP_ORIGIN']??'')!=='http://'.$host||($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')==='cross-site')reply(403,['error'=>'Origin denied']);
if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))!=='application/json')reply(415,['error'=>'JSON required']);
$auth=$_SERVER['HTTP_AUTHORIZATION']??'';$headers=['Content-Type: application/json','Accept: application/json','Connection: close'];
if($path!=='/api/v1/platform/auth/login'){if(!preg_match('/^Bearer [a-f0-9]{64}$/D',$auth))reply(401,['error'=>'Authentication required']);$headers[]='Authorization: '.$auth;}
$raw=file_get_contents('php://input',false,null,0,16385);if(!is_string($raw)||strlen($raw)>16384)reply(413,['error'=>'Request too large']);
$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$raw,'timeout'=>12,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0]]);
$f=@fopen('http://platform-api:8080'.substr($path,4),'rb',false,$ctx);if(!$f)reply(503,['error'=>'Control plane unavailable']);$meta=stream_get_meta_data($f);$response=stream_get_contents($f,1048577);fclose($f);
if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})\b~',$meta['wrapper_data'][0]??'',$m)||!is_string($response)||strlen($response)>1048576)reply(502,['error'=>'Invalid response']);
try{$v=json_decode($response,false,32,JSON_THROW_ON_ERROR);if(!$v instanceof stdClass)throw new RuntimeException();reply((int)$m[1],(array)$v);}catch(Throwable){reply(502,['error'=>'Invalid response']);}
