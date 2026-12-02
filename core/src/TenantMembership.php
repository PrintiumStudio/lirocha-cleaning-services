<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
require_once __DIR__.'/TenantGuard.php';
final class TenantMembership{
 function __construct(private PDO $p){}
 function handle(string $path,string $method,array $query,string $auth,string $type,string $raw,array $ctx):array{
  try{
   if($query)throw new PlatformFault(400);
   if($path==='/v1/tenant/context'){if($method!=='GET')throw new PlatformFault(405);return [200,TenantGuard::publicContext($ctx)];}
   if($method!=='POST')throw new PlatformFault(405);if(strlen($raw)>16384)throw new PlatformFault(413);if(strtolower(trim(explode(';',$type,2)[0]))!=='application/json')throw new PlatformFault(415);
   $a=PlatformPolicy::object($raw);$op=substr($path,19);$seats=PlatformPolicy::number($ctx['seats'],1,250);$q=fn($sql,$params=[])=>PlatformDatabase::q($this->p,$sql,$params);
   if($op==='redeem'){PlatformPolicy::exact($a,['invitation','password','confirmed','request_key']);PlatformPolicy::confirmed($a);if(!is_string($a['invitation'])||!preg_match('/^[a-f0-9]{64}$/D',$a['invitation']))throw new PlatformFault(401);$pw=password_hash(PlatformAuth::password($a['password']),PASSWORD_BCRYPT);$id=$q('SELECT core.tenant_redeem(CAST(? AS char(64)),?,CAST(? AS uuid),?)',[hash('sha256','tenant-invite:'.$ctx['organization_id'].':'.$a['invitation']),$pw,$a['request_key'],$seats])->fetchColumn();return [201,['id'=>(int)$id]];}
   $h=PlatformPolicy::token($auth);$actor=(new Auth($this->p))->actor($auth);if(!$actor)throw new PlatformFault(401);if($actor['role']!=='owner')throw new PlatformFault(403);
   if($op==='list'){PlatformPolicy::exact($a,[]);$v=$q('SELECT core.tenant_members(CAST(? AS char(64)))',[$h])->fetchColumn();return [200,json_decode($v,true,16,JSON_THROW_ON_ERROR)+['seat_limit'=>$seats]];}
   if($op==='invite'){PlatformPolicy::exact($a,['email','role','confirmed','request_key']);PlatformPolicy::confirmed($a);$t=bin2hex(random_bytes(32));$id=$q('SELECT core.tenant_invite(CAST(? AS char(64)),?,?,CAST(? AS char(64)),CAST(? AS uuid),?)',[$h,PlatformAuth::email($a['email']),PlatformPolicy::choice($a['role'],['staff','viewer']),hash('sha256','tenant-invite:'.$ctx['organization_id'].':'.$t),$a['request_key'],$seats])->fetchColumn();return [201,['id'=>(int)$id,'invitation'=>$t,'expires_in'=>86400]];}
   if(in_array($op,['revoke-invite','deactivate'],true)){PlatformPolicy::exact($a,['id','confirmed','request_key']);PlatformPolicy::confirmed($a);$id=$q('SELECT core.tenant_member_event(CAST(? AS char(64)),?,?,CAST(? AS uuid))',[$h,PlatformPolicy::number($a['id']),$op==='deactivate'?'deactivated':'revoked',$a['request_key']])->fetchColumn();return [201,['id'=>(int)$id]];}
   throw new PlatformFault(404);
  }catch(PlatformFault $e){return [$e->status,['error'=>'Tenant request rejected']];}catch(\InvalidArgumentException|\JsonException){return [400,['error'=>'Invalid request']];}catch(\PDOException $e){return [$e->getCode()==='42501'?403:(in_array($e->getCode(),['23503','23505','23514'],true)?409:503),['error'=>'Tenant request rejected']];}
 }
}
