<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
final class PlatformAuth{
 function __construct(private PDO $p){}
 static function email(mixed $v):string{if(!is_string($v)||strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$v))throw new \InvalidArgumentException();return strtolower($v);}
 static function password(mixed $v):string{if(!is_string($v)||strlen($v)<16||strlen($v)>72||str_contains($v,"\0"))throw new \InvalidArgumentException();return $v;}
 function audit(?int $id,string $action,string $entity='platform'):void{PlatformDatabase::q($this->p,'INSERT INTO platform.platform_audit_events(actor_id,action,entity) VALUES (?,?,?)',[$id,$action,$entity]);}
 function login(array $a):array{
  PlatformPolicy::exact($a,['email','password']);$email=self::email($a['email']);$pw=self::password($a['password']);$hash=hash('sha256','platform-login:'.$email);
  return PlatformDatabase::tx($this->p,function()use($email,$pw,$hash){
   PlatformDatabase::q($this->p,'SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[$hash]);
   PlatformDatabase::q($this->p,'INSERT INTO platform.platform_login_attempts(account_hash,failures) VALUES (?,0) ON CONFLICT DO NOTHING',[$hash]);
   PlatformDatabase::q($this->p,"UPDATE platform.platform_login_attempts SET failures=0,window_start=now() WHERE account_hash=? AND window_start<now()-interval '10 minutes'",[$hash]);
   if((int)PlatformDatabase::q($this->p,'SELECT failures FROM platform.platform_login_attempts WHERE account_hash=?',[$hash])->fetchColumn()>=5)return [429,['error'=>'Try again later']];
   $u=PlatformDatabase::q($this->p,'SELECT id,password_hash FROM platform.platform_users WHERE email=? AND active',[$email])->fetch();
   $h=$u?$u['password_hash']:password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);
   if(!password_verify($pw,$h)||!$u){PlatformDatabase::q($this->p,'UPDATE platform.platform_login_attempts SET failures=failures+1 WHERE account_hash=?',[$hash]);$this->audit(null,'login-denied');return [401,['error'=>'Invalid credentials']];}
   PlatformDatabase::q($this->p,'UPDATE platform.platform_login_attempts SET failures=0,window_start=now() WHERE account_hash=?',[$hash]);
   $t=bin2hex(random_bytes(32));PlatformDatabase::q($this->p,"INSERT INTO platform.platform_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')",[(int)$u['id'],hash('sha256','platform-session:'.$t)]);$this->audit((int)$u['id'],'login');return [200,['token'=>$t,'expires_in'=>3600]];
  });
 }
 function actor(string $authorization):array{$h=PlatformPolicy::token($authorization,'platform-session:');$u=PlatformDatabase::q($this->p,'SELECT u.id,u.role,s.id session_id FROM platform.platform_users u JOIN platform.platform_sessions s ON s.user_id=u.id WHERE u.active AND s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now()',[$h])->fetch();if(!$u)throw new PlatformFault(401);return ['id'=>(int)$u['id'],'role'=>$u['role'],'session_id'=>(int)$u['session_id']];}
 function logout(array $a):void{PlatformDatabase::q($this->p,'UPDATE platform.platform_sessions SET revoked_at=now() WHERE id=?',[$a['session_id']]);$this->audit($a['id'],'logout');}
}
