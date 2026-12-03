<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class Auth {
 public function __construct(private PDO $p){}
 public static function email(mixed $v):string{
  if(!is_string($v)||strlen($v)>254||str_contains($v,"\r")||str_contains($v,"\n"))throw new InvalidArgumentException('Invalid email');
  $v=strtolower(trim($v));if(!filter_var($v,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Invalid email');return $v;
 }
 public static function bootstrap(PDO $p,string $email,string $role,string $password):void{
  if(!in_array($role,['owner','staff','viewer'],true)||strlen($password)<16||strlen($password)>72||str_contains($password,"\0"))throw new InvalidArgumentException('Invalid bootstrap input');
  $q=$p->prepare("INSERT INTO core.users(email,role_id,password_hash) SELECT ?,id,? FROM core.roles WHERE name=?");$q->execute([self::email($email),password_hash($password,PASSWORD_DEFAULT),$role]);
 }
 public function audit(?int $actor,string $action,string $entity,?int $id,string $outcome):void{
  $q=$this->p->prepare("INSERT INTO core.audit_events(actor_id,action,entity_type,entity_id,outcome) VALUES (?,?,?,?,?)");$q->execute([$actor,$action,$entity,$id,$outcome]);
 }
 public function login(string $email,string $password):array{
  $email=self::email($email);$key=hash('sha256',$email);
  return Database::transaction($this->p,function()use($email,$password,$key){
   $q=$this->p->prepare("SELECT pg_advisory_xact_lock(hashtextextended(?,0))");$q->execute([$key]);
   $q=$this->p->prepare("INSERT INTO core.login_attempts(account_hash,failures) VALUES (?,0) ON CONFLICT DO NOTHING");$q->execute([$key]);
   $q=$this->p->prepare("UPDATE core.login_attempts SET failures=0,window_start=now() WHERE account_hash=? AND window_start<now()-interval '10 minutes'");$q->execute([$key]);
   $q=$this->p->prepare("SELECT failures FROM core.login_attempts WHERE account_hash=?");$q->execute([$key]);
   if((int)$q->fetchColumn()>=5){$this->audit(null,'login','session',null,'denied');return [429,['error'=>'Try again later']];}
   $q=$this->p->prepare("SELECT id,password_hash FROM core.users WHERE email=? AND active");$q->execute([$email]);$u=$q->fetch();
   // Unknown users also perform password verification; uniform timing requires separate review.
   $hash=$u?$u['password_hash']:password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);
   $valid=strlen($password)<=72&&!str_contains($password,"\0")&&password_verify($password,$hash);
   if(!$u||!$valid){$q=$this->p->prepare("UPDATE core.login_attempts SET failures=failures+1 WHERE account_hash=?");$q->execute([$key]);$this->audit(null,'login','session',null,'denied');return [401,['error'=>'Invalid credentials']];}
   $q=$this->p->prepare("UPDATE core.login_attempts SET failures=0,window_start=now() WHERE account_hash=?");$q->execute([$key]);
   $token=bin2hex(random_bytes(32));$q=$this->p->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$u['id'],hash('sha256',$token)]);
   $this->audit((int)$u['id'],'login','session',null,'success');return [200,['token'=>$token,'expires_in'=>3600]];
  });
 }
 public function actor(string $authorization):?array{
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return null;
  $q=$this->p->prepare("SELECT u.id,r.name AS role,s.id AS session_id FROM core.auth_sessions s JOIN core.users u ON u.id=s.user_id JOIN core.roles r ON r.id=u.role_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND u.active");$q->execute([hash('sha256',$m[1])]);$a=$q->fetch();return $a?:null;
 }
 public function logout(array $actor):void{
  Database::transaction($this->p,function()use($actor){$q=$this->p->prepare("UPDATE core.auth_sessions SET revoked_at=now() WHERE id=?");$q->execute([$actor['session_id']]);$this->audit((int)$actor['id'],'logout','session',null,'success');});
 }
}
