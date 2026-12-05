<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Api;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
require __DIR__.'/../src/TenantMembership.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try{
 $body=file_get_contents('php://input',false,null,0,16385);
 $p=Database::connect();$method=$_SERVER['REQUEST_METHOD']??'';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??'/';$auth=$_SERVER['HTTP_AUTHORIZATION']??'';$type=$_SERVER['CONTENT_TYPE']??'';$raw=$body===false?'':$body;
 $guard=new \LiRocha\Core\TenantGuard($p);$tenant=$guard->configured();
 if($tenant){if(strlen($raw)>16384)throw new \LiRocha\Core\PlatformFault(413);$ctx=$guard->authorize($path,$method);}
 if($tenant&&$path==='/v1/admin/helena/command-center'){
  require_once __DIR__.'/../src/HelenaCommandPreview.php';
  [$code,$data]=\LiRocha\Core\HelenaCommandPreview::read(new \LiRocha\Core\Auth($p),$ctx,$auth,$_GET,$raw);
 }
 elseif($tenant&&str_starts_with($path,'/v1/tenant/'))[$code,$data]=(new \LiRocha\Core\TenantMembership($p))->handle($path,$method,$_GET,$auth,$type,$raw,$ctx);
 else [$code,$data]=(new Api($p))->handle($method,$path,$_GET,$auth,$type,$raw);
}catch(\LiRocha\Core\PlatformFault $e){$code=$e->status;$data=['error'=>'Tenant request rejected'];}catch(Throwable){$code=503;$data=['error'=>'Temporarily unavailable'];}
http_response_code($code);echo json_encode($data,JSON_THROW_ON_ERROR);
