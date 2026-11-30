<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
final class AdminGovernance {
 private const READ=[
 'billing'=>['billing_drafts','id,estimate_id,client_id,total_cents,currency,status,recorded_reason,void_reason,created_at,updated_at'],
 'team'=>['team_members','id,display_name,work_role,active,created_at,updated_at'],
 'assignments'=>['job_assignments','id,job_id,team_id,created_at,updated_at'],
 'content'=>['content_drafts','id,slot,revision,title,body,status,created_at,discarded_at'],
 'consents'=>['consent_events','id,client_id,channel,decision,reason,created_at'],
 'notifications'=>['notification_drafts','id,client_id,channel,consent_id,body,status,created_at,cancelled_at']];
 private Auth $auth;
 public function __construct(private PDO $p){$this->auth=new Auth($p);}
 private function q(string $sql,array $params=[]):\PDOStatement{
  $q=$this->p->prepare($sql);
  foreach(array_values($params) as $i=>$v)$q->bindValue($i+1,$v,$v===null?PDO::PARAM_NULL:(is_bool($v)?PDO::PARAM_BOOL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)));
  $q->execute();return $q;
 }
 private function row(string $sql,array $params=[]):array{$r=$this->q($sql,$params)->fetch();if(!$r)throw new AdminMissing();return $r;}
 private static function obj(string $raw,array $keys):array{
  $v=json_decode($raw,false,16,JSON_THROW_ON_ERROR);if(!is_object($v))throw new InvalidArgumentException();
  $a=(array)$v;if(array_diff($keys,array_keys($a))||array_diff(array_keys($a),$keys))throw new InvalidArgumentException();return $a;
 }
 private static function id(mixed $v):int{if(!is_int($v)||$v<1||$v>999999999999999999)throw new InvalidArgumentException();return $v;}
 private static function choice(mixed $v,array $allowed):string{if(!is_string($v)||!in_array($v,$allowed,true))throw new InvalidArgumentException();return $v;}
 private static function plain(mixed $v,int $max):string{
  if(!is_string($v)||strlen($v)>$max||trim($v)===''||!preg_match('//u',$v)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f<>]/u',$v)||preg_match('~(?:https?://|www\.|javascript:|data:|[^\s@]+@[^\s@]+|\+?\d[\d ()-]{7,}\d)~iu',$v))throw new InvalidArgumentException();
  return trim($v);
 }
 private static function page(array $q):array{
  if(array_diff(array_keys($q),['limit','offset']))throw new InvalidArgumentException();
  $l=$q['limit']??'25';$o=$q['offset']??'0';
  if(!is_string($l)||!is_string($o)||!preg_match('/^[1-9][0-9]?$/D',$l)||!preg_match('/^(0|[1-9][0-9]{0,4})$/D',$o)||(int)$l>50)throw new InvalidArgumentException();return [(int)$l,(int)$o];
 }
 private function audit(array $actor,string $action,string $entity,int $id):void{$this->auth->audit((int)$actor['id'],$action,$entity,$id,'success');}
 private function lock(int $key):void{$this->q('SELECT pg_advisory_xact_lock(?)',[$key]);}
 private function billing(array $a,array $actor):array{
  $eid=self::id($a['estimate_id']);
  return Database::transaction($this->p,function()use($eid,$actor){
   $e=$this->row('SELECT id,lead_id,client_id,total_cents,status FROM core.estimates WHERE id=? FOR UPDATE',[$eid]);
   if($e['status']!=='accepted'||$e['client_id']===null||$e['lead_id']===null)throw new AdminConflict();
   $l=$this->row('SELECT status,client_id FROM core.leads WHERE id=? FOR UPDATE',[$e['lead_id']]);
   if($l['status']!=='converted'||(int)$l['client_id']!==(int)$e['client_id'])throw new AdminConflict();
   $id=(int)$this->q('INSERT INTO core.billing_drafts(estimate_id,client_id,total_cents) VALUES (?,?,?) RETURNING id',[$eid,$e['client_id'],$e['total_cents']])->fetchColumn();
   $this->audit($actor,'create','billing_draft',$id);return [201,['id'=>$id,'status'=>'draft','total_cents'=>(int)$e['total_cents'],'currency'=>'USD']];
  });
 }
 private function billingChange(int $id,array $a,array $actor):array{
  $expected=self::choice($a['expected_status'],['draft','recorded','void']);$status=self::choice($a['status'],['recorded','void']);$reason=self::plain($a['reason'],240);
  return Database::transaction($this->p,function()use($id,$expected,$status,$reason,$actor){
   $r=$this->row('SELECT status FROM core.billing_drafts WHERE id=? FOR UPDATE',[$id]);
   if($r['status']!==$expected||!in_array($status,['draft'=>['recorded','void'],'recorded'=>['void']][$expected]??[],true))throw new AdminConflict();
   $col=$status==='recorded'?'recorded_reason':'void_reason';
   $this->q('UPDATE core.billing_drafts SET status=?,'.$col.'=?,updated_at=now() WHERE id=?',[$status,$reason,$id]);
   $this->audit($actor,$status,'billing_draft',$id);return [200,['id'=>$id,'status'=>$status]];
  });
 }
 private function team(array $a,array $actor,?int $id):array{
  $name=self::plain($a['display_name'],120);$role=self::plain($a['work_role'],80);
  if($id!==null&&(!is_bool($a['active'])||!is_bool($a['expected_active'])))throw new InvalidArgumentException();
  return Database::transaction($this->p,function()use($a,$actor,$id,$name,$role){
   $this->lock(881209);
   if($id===null){$id=(int)$this->q('INSERT INTO core.team_members(display_name,work_role) VALUES (?,?) RETURNING id',[$name,$role])->fetchColumn();$this->audit($actor,'create','team_member',$id);return [201,['id'=>$id,'active'=>true]];}
   $r=$this->row('SELECT active FROM core.team_members WHERE id=? FOR UPDATE',[$id]);
   if($r['active']!==$a['expected_active'])throw new AdminConflict();
   if(!$a['active']&&$this->q("SELECT j.id FROM core.job_assignments a JOIN core.jobs j ON j.id=a.job_id WHERE a.team_id=? AND j.status IN ('pending','scheduled','active') LIMIT 1",[$id])->fetchColumn()!==false)throw new AdminConflict();
   $this->q('UPDATE core.team_members SET display_name=?,work_role=?,active=?,updated_at=now() WHERE id=?',[$name,$role,$a['active'],$id]);
   $this->audit($actor,'update','team_member',$id);return [200,['id'=>$id,'active'=>$a['active']]];
  });
 }
 private function assign(array $a,array $actor):array{
  $jid=self::id($a['job_id']);$tid=self::id($a['team_id']);$expected=$a['expected_team_id']===null?null:self::id($a['expected_team_id']);
  return Database::transaction($this->p,function()use($jid,$tid,$expected,$actor){
   $this->lock(881209);
   $j=$this->row('SELECT status FROM core.jobs WHERE id=? FOR UPDATE',[$jid]);
   $t=$this->row('SELECT active FROM core.team_members WHERE id=? FOR UPDATE',[$tid]);
   if(!in_array($j['status'],['pending','scheduled'],true)||$t['active']!==true)throw new AdminConflict();
   $old=$this->q('SELECT id,team_id FROM core.job_assignments WHERE job_id=? FOR UPDATE',[$jid])->fetch();
   if(($old?(int)$old['team_id']:null)!==$expected||($old&&(int)$old['team_id']===$tid))throw new AdminConflict();
   if($old){$id=(int)$old['id'];$this->q('UPDATE core.job_assignments SET team_id=?,updated_at=now() WHERE id=?',[$tid,$id]);}
   else $id=(int)$this->q('INSERT INTO core.job_assignments(job_id,team_id) VALUES (?,?) RETURNING id',[$jid,$tid])->fetchColumn();
   $this->audit($actor,'assign','job_assignment',$id);return [$old?200:201,['id'=>$id,'job_id'=>$jid,'team_id'=>$tid]];
  });
 }
 private function content(array $a,array $actor):array{
  $slot=self::choice($a['slot'],['home','about','service','contact']);$title=self::plain($a['title'],120);$body=self::plain($a['body'],2000);
  return Database::transaction($this->p,function()use($slot,$title,$body,$actor){
   $this->lock(881210);$rev=(int)$this->q('SELECT coalesce(max(revision),0)+1 FROM core.content_drafts WHERE slot=?',[$slot])->fetchColumn();
   $id=(int)$this->q('INSERT INTO core.content_drafts(slot,revision,title,body) VALUES (?,?,?,?) RETURNING id',[$slot,$rev,$title,$body])->fetchColumn();
   $this->audit($actor,'create','content_draft',$id);return [201,['id'=>$id,'revision'=>$rev,'status'=>'draft']];
  });
 }
 private function discard(int $id,array $a,array $actor):array{
  $expected=self::choice($a['expected_status'],['draft','discarded']);
  return Database::transaction($this->p,function()use($id,$expected,$actor){
   $r=$this->row('SELECT status FROM core.content_drafts WHERE id=? FOR UPDATE',[$id]);
   if($expected!=='draft'||$r['status']!=='draft')throw new AdminConflict();
   $this->q("UPDATE core.content_drafts SET status='discarded',discarded_at=now() WHERE id=?",[$id]);$this->audit($actor,'discard','content_draft',$id);return [200,['id'=>$id,'status'=>'discarded']];
  });
 }
 private function consentLock(int $client):void{
  // Namespace the lock; all consent/draft mutations for this client serialize.
  $this->q("SELECT pg_advisory_xact_lock(hashtextextended(?,0))",['governance-consent:'.$client]);
  $this->row('SELECT id FROM core.clients WHERE id=?',[$client]);
 }
 private function consent(array $a,array $actor):array{
  $client=self::id($a['client_id']);$channel=self::choice($a['channel'],['email','sms']);$decision=self::choice($a['decision'],['opt_in','withdraw']);$reason=self::plain($a['reason'],240);
  return Database::transaction($this->p,function()use($client,$channel,$decision,$reason,$actor){
   $this->consentLock($client);
   $id=(int)$this->q('INSERT INTO core.consent_events(client_id,channel,decision,reason) VALUES (?,?,?,?) RETURNING id',[$client,$channel,$decision,$reason])->fetchColumn();
   $cancelled=0;
   if($decision==='withdraw'){
    $ids=$this->q("UPDATE core.notification_drafts SET status='cancelled',cancelled_at=now() WHERE client_id=? AND channel=? AND status='draft' RETURNING id",[$client,$channel])->fetchAll(PDO::FETCH_COLUMN);
    foreach($ids as $nid){$this->audit($actor,'cancel','notification_draft',(int)$nid);$cancelled++;}
   }
   $this->audit($actor,$decision,'consent_event',$id);return [201,['id'=>$id,'decision'=>$decision,'cancelled'=>$cancelled]];
  });
 }
 private function notification(array $a,array $actor):array{
  $client=self::id($a['client_id']);$channel=self::choice($a['channel'],['email','sms']);$body=self::plain($a['body'],500);
  return Database::transaction($this->p,function()use($client,$channel,$body,$actor){
   $this->consentLock($client);$c=$this->q('SELECT id,decision FROM core.consent_events WHERE client_id=? AND channel=? ORDER BY id DESC LIMIT 1',[$client,$channel])->fetch();
   if(!$c||$c['decision']!=='opt_in')throw new AdminConflict();
   $id=(int)$this->q('INSERT INTO core.notification_drafts(client_id,channel,consent_id,body) VALUES (?,?,?,?) RETURNING id',[$client,$channel,$c['id'],$body])->fetchColumn();
   $this->audit($actor,'create','notification_draft',$id);return [201,['id'=>$id,'status'=>'draft']];
  });
 }
 private function cancel(int $id,array $a,array $actor):array{
  $expected=self::choice($a['expected_status'],['draft','cancelled']);
  return Database::transaction($this->p,function()use($id,$expected,$actor){
   $n=$this->row('SELECT client_id FROM core.notification_drafts WHERE id=?',[$id]);$this->consentLock((int)$n['client_id']);
   $r=$this->row('SELECT status FROM core.notification_drafts WHERE id=? FOR UPDATE',[$id]);
   if($expected!=='draft'||$r['status']!=='draft')throw new AdminConflict();
   $this->q("UPDATE core.notification_drafts SET status='cancelled',cancelled_at=now() WHERE id=?",[$id]);$this->audit($actor,'cancel','notification_draft',$id);return [200,['id'=>$id,'status'=>'cancelled']];
  });
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $contentType,string $raw):array{
  try{
   $prefix='/v1/admin/governance/';$sub=substr($path,strlen($prefix));$id=null;$action=null;
   if(preg_match('~^(billing|team|assignments|content|consents|notifications|catalog|billing-summary)$~D',$sub,$m)){$entity=$m[1];$allowed=in_array($entity,['catalog','billing-summary'],true)?['GET']:['GET','POST'];}
   elseif(preg_match('~^(billing|team|content)/([1-9][0-9]{0,17})$~D',$sub,$m)){$entity=$m[1];$id=(int)$m[2];$allowed=['GET'];}
   elseif(preg_match('~^(billing|team|content|notifications)/([1-9][0-9]{0,17})/(transition|update|discard|cancel)$~D',$sub,$m)){
    $entity=$m[1];$id=(int)$m[2];$action=$m[3];if($action!==['billing'=>'transition','team'=>'update','content'=>'discard','notifications'=>'cancel'][$entity])return [404,['error'=>'Not found']];$allowed=['POST'];
   }else return [404,['error'=>'Not found']];
   if(!in_array($method,$allowed,true))return [405,['error'=>'Method not allowed']];
   if($method==='POST'&&strtolower(trim(explode(';',$contentType)[0]))!=='application/json')return [415,['error'=>'JSON required']];
   $actor=$this->auth->actor($authorization);
   if(!$actor){$this->auth->audit(null,'authenticate','request',null,'denied');return [401,['error'=>'Authentication required']];}
   $role=$actor['role'];$owner=in_array($entity,['billing','billing-summary','content'],true)||($entity==='team'&&$method==='POST');
   $denied=!in_array($role,['owner','staff','viewer'],true)||($owner&&$role!=='owner')||($role==='viewer'&&($method==='POST'||in_array($entity,['consents','notifications'],true)));
   if($denied){$this->auth->audit((int)$actor['id'],'authorize','request',null,'denied');return [403,['error'=>'Forbidden']];}
   if($method==='GET'){
    if($entity==='catalog'){if($query)throw new InvalidArgumentException();$c=json_decode((string)file_get_contents(__DIR__.'/../estimator-config.json'),true,16,JSON_THROW_ON_ERROR);return [200,$c];}
    if($entity==='billing-summary'){if($query)throw new InvalidArgumentException();$out=[];foreach($this->q('SELECT status,count(*) AS count,coalesce(sum(total_cents),0) AS total_cents FROM core.billing_drafts GROUP BY status')->fetchAll() as $r)$out[$r['status']]=['count'=>(int)$r['count'],'total_cents'=>(int)$r['total_cents']];return [200,['currency'=>'USD','statuses'=>$out]];}
    [$table,$cols]=self::READ[$entity];
    if($entity==='team'&&$role==='viewer')$cols='id,display_name,active';
    if($id!==null){if($query)throw new InvalidArgumentException();return [200,$this->row('SELECT '.$cols.' FROM core.'.$table.' WHERE id=?',[$id])];}
    [$limit,$offset]=self::page($query);return [200,['items'=>$this->q('SELECT '.$cols.' FROM core.'.$table.' ORDER BY id LIMIT ? OFFSET ?',[$limit,$offset])->fetchAll()]];
   }
   if($query)throw new InvalidArgumentException();
   return match($entity){
    'billing'=>$id===null?$this->billing(self::obj($raw,['estimate_id']),$actor):$this->billingChange($id,self::obj($raw,['expected_status','status','reason']),$actor),
    'team'=>$this->team(self::obj($raw,$id===null?['display_name','work_role']:['expected_active','display_name','work_role','active']),$actor,$id),
    'assignments'=>$this->assign(self::obj($raw,['job_id','team_id','expected_team_id']),$actor),
    'content'=>$id===null?$this->content(self::obj($raw,['slot','title','body']),$actor):$this->discard($id,self::obj($raw,['expected_status']),$actor),
    'consents'=>$this->consent(self::obj($raw,['client_id','channel','decision','reason']),$actor),
    'notifications'=>$id===null?$this->notification(self::obj($raw,['client_id','channel','body']),$actor):$this->cancel($id,self::obj($raw,['expected_status']),$actor),
    default=>[404,['error'=>'Not found']]};
  }catch(InvalidArgumentException|JsonException){return [400,['error'=>'Invalid request']];}
  catch(AdminMissing){return [404,['error'=>'Not found']];}
  catch(AdminConflict){return [409,['error'=>'State conflict']];}
  catch(\PDOException $e){return match($e->getCode()){'23505'=>[409,['error'=>'Conflict']],'55P03','57014','40001','40P01'=>[503,['error'=>'Temporarily unavailable']],default=>[500,['error'=>'Internal error']]};}
  catch(\Throwable){return [500,['error'=>'Internal error']];}
 }
}
