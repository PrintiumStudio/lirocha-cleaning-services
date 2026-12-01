<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class CustomerPortal {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 private static function exact(array $a,array $keys):void{if(array_diff(array_keys($a),$keys)||array_diff($keys,array_keys($a)))throw new InvalidArgumentException();}
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>9007199254740991)throw new InvalidArgumentException();return $v;}
 private function lock(string $s):void{$this->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[$s]);}
 private static function fail(int $c):array{return [$c,['error'=>match($c){401=>'Authentication required',403=>'Forbidden',404=>'Not found',409=>'Conflict',default=>'Invalid request'}]];}
 private function scope(int $owner):bool{$v=$this->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();return $v===false||(int)$v===$owner;}
 private function account(string $auth):?array{
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$auth,$m))return null;
  $r=$this->q("SELECT a.id,a.owner_id,a.client_id,s.id AS session_id FROM core.portal_sessions s JOIN core.portal_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND NOT EXISTS(SELECT 1 FROM core.portal_revocations x WHERE x.account_id=a.id)",[hash('sha256','portal-session:'.$m[1])])->fetch();
  return $r?:null;
 }
 private function quote(int $id,int $client,int $owner,bool $published):?array{
  $sql="SELECT q.id,q.property_id,q.property_revision,q.policy_version,q.result,q.decision FROM core.smart_quotes q JOIN core.home_properties p ON p.id=q.property_id AND p.owner_id=q.owner_id WHERE q.id=? AND p.client_id=? AND q.owner_id=?";
  if($published)$sql.=" AND EXISTS(SELECT 1 FROM core.portal_publications x WHERE x.quote_id=q.id AND x.client_id=p.client_id AND x.owner_id=q.owner_id)";
  $r=$this->q($sql,[$id,$client,$owner])->fetch();if(!$r)return null;
  $this->lock('profit-policy:'.$owner);$this->lock('home-dna:'.$r['property_id']);
  $r['current']=$r['decision']==='eligible_for_review'&&(int)$r['policy_version']===(int)$this->q('SELECT max(version) FROM core.profit_policies WHERE owner_id=?',[$owner])->fetchColumn()&&(int)$r['property_revision']===(int)$this->q('SELECT max(revision) FROM core.home_revisions WHERE property_id=?',[$r['property_id']])->fetchColumn();
  return $r;
 }
 private static function page(array $a):array{
  self::exact($a,['after_id','limit']);if(!is_int($a['after_id'])||$a['after_id']<0||$a['after_id']>9007199254740991||!is_int($a['limit'])||$a['limit']<1||$a['limit']>25)throw new InvalidArgumentException();
  return [$a['after_id'],$a['limit']];
 }
 private function safe(array $v):array{return ['id'=>(int)$v['id'],'kind'=>$v['kind'],'target_id'=>$v['target_id']===null?null:(int)$v['target_id'],'label'=>$v['label'],'desired_date'=>$v['desired_date'],'created_at'=>$v['created_at'],'status'=>'pending_review','booking_authorized'=>false];}
 private function requests(int $client,int $owner,int $after,int $limit):array{
  $r=$this->q("SELECT id,kind,target_id,label,desired_date,created_at FROM core.portal_requests WHERE client_id=? AND owner_id=? AND id>? ORDER BY id LIMIT ".$limit,[$client,$owner,$after])->fetchAll();return array_map(fn($v)=>$this->safe($v),$r);
 }
 private function admin(string $action,array $a,string $authorization):array{
  $actor=$this->auth->actor($authorization);if(!$actor)return self::fail(401);$owner=(int)$actor['id'];
  if($actor['role']!=='owner'||!$this->scope($owner))return self::fail(403);
  if($action==='issue'){
   self::exact($a,['client_id']);$cid=self::id($a['client_id']);if(!$this->q('SELECT 1 FROM core.clients WHERE id=?',[$cid])->fetchColumn())return self::fail(404);
   if($this->q('SELECT 1 FROM core.portal_accounts a WHERE client_id=? AND expires_at>now() AND NOT EXISTS(SELECT 1 FROM core.portal_revocations r WHERE r.account_id=a.id)',[$cid])->fetchColumn())return self::fail(409);
   $secret=bin2hex(random_bytes(32));$id=(int)$this->q("INSERT INTO core.portal_accounts(owner_id,client_id,credential_hash,expires_at) VALUES (?,?,?,now()+interval '7 days') RETURNING id",[$owner,$cid,hash('sha256','portal-credential:'.$secret)])->fetchColumn();
   $this->auth->audit($owner,'issue','portal_account',$id,'success');return [201,['account_id'=>$id,'credential'=>$secret,'expires_in'=>604800]];
  }
  if($action==='revoke'){
   self::exact($a,['account_id']);$id=self::id($a['account_id']);if(!$this->q('SELECT 1 FROM core.portal_accounts WHERE id=? AND owner_id=?',[$id,$owner])->fetchColumn())return self::fail(404);
   $this->q('INSERT INTO core.portal_revocations(account_id,author_id) VALUES (?,?) ON CONFLICT DO NOTHING',[$id,$owner]);$this->auth->audit($owner,'revoke','portal_account',$id,'success');return [200,['revoked'=>true]];
  }
  if($action==='publish'){
   self::exact($a,['client_id','quote_id']);$cid=self::id($a['client_id']);$id=self::id($a['quote_id']);$r=$this->quote($id,$cid,$owner,false);if(!$r)return self::fail(404);if(!$r['current'])return self::fail(409);
   $price=json_decode($r['result'],true,16,JSON_THROW_ON_ERROR);if(!is_int($price['proposed_price_cents']??null)||$price['proposed_price_cents']<1||($price['currency']??null)!=='USD')return self::fail(409);
   $n=$this->q('INSERT INTO core.portal_publications(quote_id,client_id,owner_id) VALUES (?,?,?) ON CONFLICT DO NOTHING',[$id,$cid,$owner])->rowCount();
   if($n)$this->auth->audit($owner,'publish','portal_quote',$id,'success');return [$n?201:200,['quote_id'=>$id,'published'=>true]];
  }
  self::exact($a,['client_id','after_id','limit']);$cid=self::id($a['client_id']);[$after,$limit]=self::page(['after_id'=>$a['after_id'],'limit'=>$a['limit']]);return [200,['items'=>$this->requests($cid,$owner,$after,$limit)]];
 }
 private function login(array $a):array{
  self::exact($a,['credential']);$secret=$a['credential'];if(!is_string($secret)||!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new InvalidArgumentException();
  $r=$this->q("SELECT a.id,a.owner_id FROM core.portal_accounts a JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id WHERE a.credential_hash=? AND a.expires_at>now() AND u.active AND r.name='owner' AND NOT EXISTS(SELECT 1 FROM core.portal_revocations x WHERE x.account_id=a.id)",[hash('sha256','portal-credential:'.$secret)])->fetch();
  if(!$r||!$this->scope((int)$r['owner_id']))return self::fail(401);
  $this->q('UPDATE core.portal_sessions SET revoked_at=now() WHERE account_id=? AND revoked_at IS NULL',[$r['id']]);$token=bin2hex(random_bytes(32));
  $this->q("INSERT INTO core.portal_sessions(account_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')",[$r['id'],hash('sha256','portal-session:'.$token)]);
  $this->auth->audit(null,'login','portal_account',(int)$r['id'],'success');return [200,['token'=>$token,'expires_in'=>3600]];
 }
 private function list(string $action,array $a,int $client,int $owner):array{
  [$after,$limit]=self::page($a);if($action==='requests')return [200,['items'=>$this->requests($client,$owner,$after,$limit)]];
  if($action==='properties'){
   $rows=$this->q("SELECT p.id,r.revision,r.profile->>'label' AS label FROM core.home_properties p CROSS JOIN LATERAL (SELECT revision,profile FROM core.home_revisions WHERE property_id=p.id ORDER BY revision DESC LIMIT 1) r WHERE p.client_id=? AND p.owner_id=? AND p.id>? ORDER BY p.id LIMIT ".$limit,[$client,$owner,$after])->fetchAll();
   return [200,['items'=>array_map(fn($v)=>['id'=>(int)$v['id'],'revision'=>(int)$v['revision'],'label'=>$v['label']],$rows)]];
  }
  if($action==='quotes'){
   $rows=$this->q("SELECT q.id,q.property_id,q.inputs->>'service' AS service,q.inputs->>'frequency' AS frequency,q.result->>'proposed_price_cents' AS total_cents,x.created_at,(q.decision='eligible_for_review' AND q.property_revision=(SELECT max(revision) FROM core.home_revisions WHERE property_id=q.property_id) AND q.policy_version=(SELECT max(version) FROM core.profit_policies WHERE owner_id=q.owner_id)) AS current,EXISTS(SELECT 1 FROM core.portal_requests r WHERE r.owner_id=x.owner_id AND r.client_id=x.client_id AND r.kind='quote_approval' AND r.target_id=q.id) AS approval_requested FROM core.portal_publications x JOIN core.smart_quotes q ON q.id=x.quote_id AND q.owner_id=x.owner_id JOIN core.home_properties p ON p.id=q.property_id AND p.client_id=x.client_id AND p.owner_id=x.owner_id WHERE x.client_id=? AND x.owner_id=? AND q.id>? ORDER BY q.id LIMIT ".$limit,[$client,$owner,$after])->fetchAll();
   return [200,['items'=>array_map(fn($v)=>['id'=>(int)$v['id'],'property_id'=>(int)$v['property_id'],'service'=>$v['service'],'frequency'=>$v['frequency'],'total_cents'=>(int)$v['total_cents'],'currency'=>'USD','published_at'=>$v['created_at'],'current'=>$v['current']===true,'approval_requested'=>$v['approval_requested']===true],$rows)]];
  }
  $rows=$this->q("SELECT j.id,j.status,s.starts_at,s.ends_at,s.timezone FROM core.jobs j LEFT JOIN LATERAL (SELECT starts_at,ends_at,timezone FROM core.schedules WHERE job_id=j.id ORDER BY id DESC LIMIT 1) s ON true WHERE j.client_id=? AND j.id>? ORDER BY j.id LIMIT ".$limit,[$client,$after])->fetchAll();
  return [200,['items'=>array_map(fn($v)=>['id'=>(int)$v['id'],'status'=>$v['status'],'starts_at'=>$v['starts_at'],'ends_at'=>$v['ends_at'],'timezone'=>$v['timezone']],$rows)]];
 }
 private function submit(array $a,array $actor):array{
  self::exact($a,['kind','target_id','label','desired_date','request_key']);$client=(int)$actor['client_id'];$owner=(int)$actor['owner_id'];$key=$a['request_key'];$kind=$a['kind'];$label=$a['label'];$date=$a['desired_date'];$target=$a['target_id'];
  if(!is_string($key)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$key)||!in_array($kind,['property','quote_approval','booking','cancellation'],true))throw new InvalidArgumentException();
  if($kind==='property'){
   if($target!==null||$date!==null||!is_string($label)||!preg_match('/^[A-Za-z][A-Za-z0-9 -]{0,59}$/D',$label)||trim($label)!==$label||preg_match('/[0-9]{3}/',$label))throw new InvalidArgumentException();
  }else{
   $target=self::id($target);if($label!==null)throw new InvalidArgumentException();
   if($kind==='booking'){if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))throw new InvalidArgumentException();}
   elseif($date!==null)throw new InvalidArgumentException();
  }
  $old=$this->q('SELECT id,kind,target_id,label,desired_date,created_at FROM core.portal_requests WHERE owner_id=? AND client_id=? AND request_key=?',[$owner,$client,$key])->fetch();
  if($old){$o=$this->safe($old);return $o['kind']===$kind&&$o['target_id']===$target&&$o['label']===$label&&$o['desired_date']===$date?[200,$o]:self::fail(409);}
  if($kind==='booking'){
   $now=new \DateTimeImmutable('today',new \DateTimeZone('America/New_York'));if($date<$now->format('Y-m-d')||$date>$now->modify('+365 days')->format('Y-m-d'))throw new InvalidArgumentException();
  }
  if(in_array($kind,['quote_approval','booking'],true)){
   $q=$this->quote($target,$client,$owner,true);if(!$q)return self::fail(404);if(!$q['current'])return self::fail(409);
   if($kind==='booking'&&!$this->q("SELECT 1 FROM core.portal_requests WHERE owner_id=? AND client_id=? AND kind='quote_approval' AND target_id=?",[$owner,$client,$target])->fetchColumn())return self::fail(409);
  }
  if($kind==='cancellation'){
   $this->q('SELECT pg_advisory_xact_lock(881208)');$s=$this->q('SELECT status FROM core.jobs WHERE id=? AND client_id=?',[$target,$client])->fetchColumn();if($s===false)return self::fail(404);if(!in_array($s,['pending','scheduled'],true))return self::fail(409);
  }
  if($target!==null&&$this->q('SELECT 1 FROM core.portal_requests WHERE owner_id=? AND client_id=? AND kind=? AND target_id=?',[$owner,$client,$kind,$target])->fetchColumn())return self::fail(409);
  $r=$this->q('INSERT INTO core.portal_requests(account_id,client_id,owner_id,request_key,kind,target_id,label,desired_date) VALUES (?,?,?,?,?,?,?,?) RETURNING id,kind,target_id,label,desired_date,created_at',[(int)$actor['id'],$client,$owner,$key,$kind,$target,$label,$date])->fetch();
  $this->auth->audit(null,'submit','portal_request',(int)$r['id'],'success');return [201,$this->safe($r)];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin/)?customer-portal/([a-z]+)$~D',$path,$m))return self::fail(404);$admin=$m[1]!=='';$action=$m[2];
  if(!in_array($action,$admin?['issue','revoke','publish','requests']:['login','logout','me','properties','quotes','services','requests','submit'],true))return self::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return self::fail(400);
  if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
  if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
  return Database::transaction($this->p,function()use($admin,$action,$a,$authorization){
   $this->lock('customer-portal:v1');if($admin)return $this->admin($action,$a,$authorization);if($action==='login')return $this->login($a);
   $actor=$this->account($authorization);if(!$actor||!$this->scope((int)$actor['owner_id']))return self::fail(401);
   if($action==='logout'){self::exact($a,[]);$this->q('UPDATE core.portal_sessions SET revoked_at=now() WHERE id=?',[$actor['session_id']]);$this->auth->audit(null,'logout','portal_account',(int)$actor['id'],'success');return [200,['success'=>true]];}
   if($action==='me'){self::exact($a,[]);return [200,['authenticated'=>true,'client_id'=>(int)$actor['client_id'],'booking_authorized'=>false]];}
   if($action==='submit')return $this->submit($a,$actor);
   return $this->list($action,$a,(int)$actor['client_id'],(int)$actor['owner_id']);
  });
 }
}
