<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class ProfessionalPortal {
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $args=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($args);return $q;}
 private static function exact(array $a,array $keys):void{if(array_diff(array_keys($a),$keys)||array_diff($keys,array_keys($a)))throw new InvalidArgumentException();}
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>9007199254740991)throw new InvalidArgumentException();return $v;}
 private static function fail(int $c):array{return [$c,['error'=>match($c){401=>'Authentication required',403=>'Forbidden',404=>'Not found',409=>'Conflict',default=>'Invalid request'}]];}
 private function scope(int $owner):bool{$v=$this->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();return $v===false||(int)$v===$owner;}
 private function account(string $authorization):?array{
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return null;
  $r=$this->q("SELECT a.id,a.owner_id,a.team_id,s.id AS session_id FROM core.professional_sessions s JOIN core.professional_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id JOIN core.team_members t ON t.id=a.team_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND t.active AND NOT EXISTS(SELECT 1 FROM core.professional_revocations x WHERE x.account_id=a.id)",[hash('sha256','professional-session:'.$m[1])])->fetch();return $r?:null;
 }
 private function assignment(int $job,int $team):?array{
  $r=$this->q("SELECT j.id,j.client_id,j.status,a.id AS assignment_id,a.updated_at AS assignment_updated_at,s.id AS schedule_id,s.starts_at,s.ends_at,s.timezone FROM core.jobs j JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id JOIN core.schedules s ON s.job_id=j.id WHERE j.id=? AND a.team_id=? AND t.active AND j.status IN ('scheduled','active')",[$job,$team])->fetch();return $r?:null;
 }
 private static function fingerprint(array $r):string{return hash('sha256',json_encode([(int)$r['id'],(int)$r['assignment_id'],$r['assignment_updated_at'],(int)$r['schedule_id'],$r['starts_at'],$r['ends_at']],JSON_THROW_ON_ERROR));}
 private function window(array $r,int $at):bool{return $at>=strtotime($r['starts_at'])-3600&&$at<=strtotime($r['ends_at'])+3600;}
 private function state(array $r,int $owner,int $team):array{
  $args=[$owner,$team,$r['id'],$r['assignment_id'],$r['assignment_updated_at'],$r['schedule_id'],$r['starts_at'],$r['ends_at']];
  $where="owner_id=? AND team_id=? AND job_id=? AND assignment_id=? AND assignment_updated_at=? AND schedule_id=? AND starts_at=? AND ends_at=?";
  $last=$this->q("SELECT kind,observed_at FROM core.professional_events WHERE $where AND kind IN ('check_in','pause','resume','check_out') ORDER BY id DESC LIMIT 1",$args)->fetch();
  $consent=$this->q("SELECT kind FROM core.professional_events WHERE $where AND kind IN ('location_consent','location_withdraw') ORDER BY id DESC LIMIT 1",$args)->fetchColumn();
  $codes=$this->q("SELECT DISTINCT code FROM core.professional_events WHERE $where AND kind='checklist' ORDER BY code",$args)->fetchAll(PDO::FETCH_COLUMN);
  return ['state'=>$last['kind']??'not_started','last_at'=>$last?(int)$last['observed_at']:null,'location_consent'=>$consent==='location_consent','checklist'=>$codes];
 }
 private static function date(mixed $v):string{
  if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))throw new InvalidArgumentException();return $v;
 }
 private function admin(string $action,array $a,string $authorization):array{
  $actor=$this->auth->actor($authorization);if(!$actor)return self::fail(401);$owner=(int)$actor['id'];
  if($actor['role']!=='owner'||!$this->scope($owner))return self::fail(403);
  if($action==='issue'){
   self::exact($a,['team_id']);$team=self::id($a['team_id']);
   if(!$this->q('SELECT 1 FROM core.team_members WHERE id=? AND active',[$team])->fetchColumn())return self::fail(404);
   if($this->q('SELECT 1 FROM core.professional_accounts a WHERE team_id=? AND expires_at>now() AND NOT EXISTS(SELECT 1 FROM core.professional_revocations r WHERE r.account_id=a.id)',[$team])->fetchColumn())return self::fail(409);
   $key=bin2hex(random_bytes(32));$id=(int)$this->q("INSERT INTO core.professional_accounts(owner_id,team_id,credential_hash,expires_at) VALUES (?,?,?,now()+interval '7 days') RETURNING id",[$owner,$team,hash('sha256','professional-credential:'.$key)])->fetchColumn();$this->auth->audit($owner,'issue','professional_account',$id,'success');return [201,['account_id'=>$id,'credential'=>$key,'expires_in'=>604800]];
  }
  if($action==='revoke'){
   self::exact($a,['account_id']);$id=self::id($a['account_id']);if(!$this->q('SELECT 1 FROM core.professional_accounts WHERE id=? AND owner_id=?',[$id,$owner])->fetchColumn())return self::fail(404);
   $this->q('INSERT INTO core.professional_revocations(account_id,author_id) VALUES (?,?) ON CONFLICT DO NOTHING',[$id,$owner]);$this->auth->audit($owner,'revoke','professional_account',$id,'success');return [200,['revoked'=>true]];
  }
  if($action==='instructions'){
   self::exact($a,['job_id','team_id','property_id']);$job=self::id($a['job_id']);$team=self::id($a['team_id']);$pid=self::id($a['property_id']);
   $r=$this->assignment($job,$team);if(!$r)return self::fail(404);
   $this->q('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['home-dna:'.$pid]);
   $v=$this->q('SELECT max(r.revision) FROM core.home_properties p JOIN core.home_revisions r ON r.property_id=p.id WHERE p.id=? AND p.owner_id=? AND p.client_id=?',[$pid,$owner,$r['client_id']])->fetchColumn();if(!$v)return self::fail(404);
   $id=(int)$this->q('INSERT INTO core.professional_instructions(owner_id,job_id,team_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,property_id,property_revision) VALUES (?,?,?,?,?,?,?,?,?,?) RETURNING id',[$owner,$job,$team,$r['assignment_id'],$r['assignment_updated_at'],$r['schedule_id'],$r['starts_at'],$r['ends_at'],$pid,$v])->fetchColumn();
   $this->auth->audit($owner,'publish','professional_instruction',$id,'success');return [201,['id'=>$id]];
  }
  self::exact($a,['team_id','after_id','limit']);$team=self::id($a['team_id']);[$after,$limit]=self::page(['after_id'=>$a['after_id'],'limit'=>$a['limit']]);
  $items=$this->q("SELECT id,job_id,kind,observed_at,code,available_from,available_until,created_at FROM core.professional_events WHERE owner_id=? AND team_id=? AND id>? ORDER BY id LIMIT ".$limit,[$owner,$team,$after])->fetchAll();
  return [200,['items'=>$items,'payroll_authorized'=>false]];
 }
 private static function page(array $a):array{self::exact($a,['after_id','limit']);if(!is_int($a['after_id'])||$a['after_id']<0||$a['after_id']>9007199254740991||!is_int($a['limit'])||$a['limit']<1||$a['limit']>25)throw new InvalidArgumentException();return [$a['after_id'],$a['limit']];}
 private function login(array $a):array{
  self::exact($a,['credential']);$secret=$a['credential'];if(!is_string($secret)||!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new InvalidArgumentException();
  $r=$this->q("SELECT a.id,a.owner_id,a.team_id FROM core.professional_accounts a JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id JOIN core.team_members t ON t.id=a.team_id WHERE a.credential_hash=? AND a.expires_at>now() AND u.active AND r.name='owner' AND t.active AND NOT EXISTS(SELECT 1 FROM core.professional_revocations x WHERE x.account_id=a.id)",[hash('sha256','professional-credential:'.$secret)])->fetch();
  if(!$r||!$this->scope((int)$r['owner_id']))return self::fail(401);
  $this->q('UPDATE core.professional_sessions SET revoked_at=now() WHERE account_id=? AND revoked_at IS NULL',[$r['id']]);$token=bin2hex(random_bytes(32));
  $this->q("INSERT INTO core.professional_sessions(account_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')",[$r['id'],hash('sha256','professional-session:'.$token)]);
  $this->auth->audit(null,'login','professional_account',(int)$r['id'],'success');return [200,['token'=>$token,'account_id'=>(int)$r['id'],'expires_in'=>3600]];
 }
 private function schedule(array $a,int $team,int $owner):array{
  [$after,$limit]=self::page($a);
  $rows=$this->q("SELECT j.id,j.status,a.id AS assignment_id,a.updated_at AS assignment_updated_at,s.id AS schedule_id,s.starts_at,s.ends_at,s.timezone FROM core.jobs j JOIN core.job_assignments a ON a.job_id=j.id JOIN core.schedules s ON s.job_id=j.id WHERE a.team_id=? AND j.status IN ('scheduled','active') AND j.id>? AND s.ends_at>=now()-interval '24 hours' AND s.starts_at<=now()+interval '14 days' ORDER BY j.id LIMIT ".$limit,[$team,$after])->fetchAll();
  $out=[];foreach($rows as $r)$out[]=['id'=>(int)$r['id'],'status'=>$r['status'],'starts_at'=>$r['starts_at'],'ends_at'=>$r['ends_at'],'timezone'=>$r['timezone'],'assignment_version'=>self::fingerprint($r)]+$this->state($r,$owner,$team);
  return [200,['items'=>$out]];
 }
 private function instructions(array $a,int $team,int $owner):array{
  self::exact($a,['job_id']);$id=self::id($a['job_id']);$r=$this->assignment($id,$team);if(!$r)return self::fail(404);if(!$this->window($r,time()))return self::fail(409);
  $x=$this->q("SELECT i.property_id,i.property_revision,r.profile FROM core.professional_instructions i JOIN core.home_properties p ON p.id=i.property_id AND p.owner_id=i.owner_id JOIN core.home_revisions r ON r.property_id=i.property_id AND r.revision=i.property_revision WHERE i.job_id=? AND i.owner_id=? AND i.team_id=? AND i.assignment_id=? AND i.assignment_updated_at=? AND i.schedule_id=? AND i.starts_at=? AND i.ends_at=? AND p.client_id=? ORDER BY i.id DESC LIMIT 1",[$id,$owner,$team,$r['assignment_id'],$r['assignment_updated_at'],$r['schedule_id'],$r['starts_at'],$r['ends_at'],$r['client_id']])->fetch();
  if(!$x)return self::fail(404);
  if((int)$x['property_revision']!==(int)$this->q('SELECT max(revision) FROM core.home_revisions WHERE property_id=?',[$x['property_id']])->fetchColumn())return self::fail(409);
  $p=json_decode($x['profile'],true,16,JSON_THROW_ON_ERROR);
  return [200,['job_id'=>$id,'revision'=>(int)$x['property_revision'],'rooms'=>array_map(fn($v)=>['type'=>$v['type'],'floor'=>$v['floor'],'surfaces'=>$v['surfaces'],'delicate'=>$v['delicate']],$p['rooms']),'pets'=>$p['pets'],'restrictions'=>$p['restrictions'],'preferences'=>$p['preferences']]];
 }
 private function submit(array $a,array $actor):array{
  self::exact($a,['request_key','kind','job_id','assignment_version','observed_at','code','available_from','available_until']);
  $key=$a['request_key'];$kind=$a['kind'];$code=$a['code'];$at=$a['observed_at'];$from=$a['available_from'];$until=$a['available_until'];$job=$a['job_id'];$version=$a['assignment_version'];
  $team=(int)$actor['team_id'];$owner=(int)$actor['owner_id'];
  if(!is_string($key)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$key)||!is_int($at)||$at<1||!in_array($kind,['check_in','pause','resume','check_out','checklist','incident','availability','location_consent','location_withdraw'],true))throw new InvalidArgumentException();
  if($kind==='availability'){
   if($job!==null||$version!==null||!in_array($code,['available','unavailable'],true))throw new InvalidArgumentException();$from=self::date($from);$until=self::date($until);if($from>$until)throw new InvalidArgumentException();$r=null;
  }else{
   $job=self::id($job);if(!is_string($version)||!preg_match('/^[a-f0-9]{64}$/D',$version)||$from!==null||$until!==null)throw new InvalidArgumentException();
   if($kind==='checklist'){if(!in_array($code,['supplies_ready','rooms_cleaned','final_review'],true))throw new InvalidArgumentException();}
   elseif($kind==='incident'){if(!in_array($code,['access_problem','safety_issue','supply_shortage','damage_report','other'],true))throw new InvalidArgumentException();}
   elseif($code!==null)throw new InvalidArgumentException();
   $r=$this->assignment($job,$team);if(!$r)return self::fail(404);if(!hash_equals(self::fingerprint($r),$version))return self::fail(409);
  }
  // Revalidate current assignment even on replay; no stale or transferred work can be acknowledged.
  $hash=hash('sha256',json_encode([$kind,$job,$version,$at,$code,$from,$until],JSON_THROW_ON_ERROR));
  $old=$this->q('SELECT id,payload_hash FROM core.professional_events WHERE owner_id=? AND team_id=? AND request_key=?',[$owner,$team,$key])->fetch();
  if($old)return hash_equals(trim($old['payload_hash']),$hash)?[200,['id'=>(int)$old['id'],'status'=>'recorded_for_review','payroll_authorized'=>false]]:self::fail(409);
  if($at>time()+60||$at<time()-86400)return self::fail(409);
  if($r!==null){
   if(!$this->window($r,$at))return self::fail(409);
   $state=$this->state($r,$owner,$team);
   if($state['last_at']!==null&&$at<$state['last_at'])return self::fail(409);
   $transitions=['check_in'=>['not_started'],'pause'=>['check_in','resume'],'resume'=>['pause'],'check_out'=>['check_in','resume']];
   if(isset($transitions[$kind])&&!in_array($state['state'],$transitions[$kind],true))return self::fail(409);
   if($kind==='checklist'&&(!in_array($state['state'],['check_in','resume'],true)||in_array($code,$state['checklist'],true)))return self::fail(409);
   if(in_array($kind,['location_consent','location_withdraw'],true)&&($at<time()-60||!$this->window($r,time())))return self::fail(409);
  }else{
   $today=new \DateTimeImmutable('today',new \DateTimeZone('America/New_York'));
   if($from<$today->format('Y-m-d')||$until>$today->modify('+90 days')->format('Y-m-d'))return self::fail(409);
  }
  $id=(int)$this->q('INSERT INTO core.professional_events(account_id,owner_id,team_id,job_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,request_key,kind,observed_at,code,available_from,available_until,payload_hash) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id',[(int)$actor['id'],$owner,$team,$job,$r['assignment_id']??null,$r['assignment_updated_at']??null,$r['schedule_id']??null,$r['starts_at']??null,$r['ends_at']??null,$key,$kind,$at,$code,$from,$until,$hash])->fetchColumn();
  $this->auth->audit(null,'submit','professional_event',$id,'success');return [201,['id'=>$id,'status'=>'recorded_for_review','payroll_authorized'=>false]];
 }
 private function location(array $a,int $team,int $owner):array{
  self::exact($a,['job_id','lat','lon','accuracy_m','observed_at']);$r=$this->assignment(self::id($a['job_id']),$team);if(!$r)return self::fail(404);
  $at=$a['observed_at'];if(!is_int($at)||$at<time()-60||$at>time()+5||!$this->window($r,time()))return self::fail(409);
  foreach(['lat'=>[-90,90],'lon'=>[-180,180],'accuracy_m'=>[0,100]] as $k=>[$min,$max])if((!is_int($a[$k])&&!is_float($a[$k]))||!is_finite((float)$a[$k])||$a[$k]<$min||$a[$k]>$max)throw new InvalidArgumentException();
  if(!$this->state($r,$owner,$team)['location_consent'])return self::fail(409);
  $v=$this->q("SELECT dest_lat,dest_lon FROM core.tracking_sessions WHERE job_id=? AND owner_id=? AND team_id=? AND starts_at=? AND ends_at=? AND status IN ('scheduled','en_route','arrived','in_progress')",[$r['id'],$owner,$team,$r['starts_at'],$r['ends_at']])->fetch();if(!$v)return self::fail(409);
  return [200,['near_assigned_destination'=>LiveTracking::meters((float)$a['lat'],(float)$a['lon'],(float)$v['dest_lat'],(float)$v['dest_lon'])+$a['accuracy_m']<=200,'position_stored'=>false,'tracking_modified'=>false]];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin/)?professional-portal/([a-z]+)$~D',$path,$m))return self::fail(404);$admin=$m[1]!=='';$action=$m[2];
  if(!in_array($action,$admin?['issue','revoke','instructions','events']:['login','logout','me','schedule','instructions','submit','location'],true))return self::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return self::fail(400);
  if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];
  $obj=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
  if(getenv('CORE_LAB')!=='1')return [503,['error'=>'Private lab only']];
  return Database::transaction($this->p,function()use($admin,$action,$a,$authorization){
   $this->q("SELECT pg_advisory_xact_lock(hashtextextended('professional-portal:v1',0))");
   // Match Smart Booking ordering; existing assignment and scheduling writes serialize with authorization.
   $this->q('SELECT pg_advisory_xact_lock(881208)');$this->q('SELECT pg_advisory_xact_lock(881209)');
   if($admin)return $this->admin($action,$a,$authorization);if($action==='login')return $this->login($a);
   $actor=$this->account($authorization);if(!$actor||!$this->scope((int)$actor['owner_id']))return self::fail(401);
   $team=(int)$actor['team_id'];$owner=(int)$actor['owner_id'];
   if($action==='logout'){self::exact($a,[]);$this->q('UPDATE core.professional_sessions SET revoked_at=now() WHERE id=?',[$actor['session_id']]);$this->auth->audit(null,'logout','professional_account',(int)$actor['id'],'success');return [200,['success'=>true]];}
   if($action==='me'){self::exact($a,[]);return [200,['account_id'=>(int)$actor['id'],'team_id'=>$team,'payroll_authorized'=>false]];}
   if($action==='schedule')return $this->schedule($a,$team,$owner);
   if($action==='instructions')return $this->instructions($a,$team,$owner);
   if($action==='location')return $this->location($a,$team,$owner);
   return $this->submit($a,$actor);
  });
 }
}
