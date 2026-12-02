<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
require_once __DIR__.'/AcademyPolicy.php';
require_once __DIR__.'/AcademyProgress.php';
final class AcademyIntelligence {
 private AcademyProgress $l;private Auth $auth;
 public function __construct(private PDO $p){$this->l=new AcademyProgress($p);$this->auth=new Auth($p);}
 private function scope(int $owner):bool{return (int)$this->l->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()===$owner;}
 private function professional(string $authorization):?array{
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$authorization,$m))return null;
  $r=$this->l->q("SELECT a.id,a.owner_id,a.team_id FROM core.professional_sessions s JOIN core.professional_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id JOIN core.roles r ON r.id=u.role_id JOIN core.team_members t ON t.id=a.team_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND u.active AND r.name='owner' AND t.active AND NOT EXISTS(SELECT 1 FROM core.professional_revocations x WHERE x.account_id=a.id)",[hash('sha256','professional-session:'.$m[1])])->fetch();return $r?:null;
 }
 private function request(string $action,array $a):array{return ['request_key'=>FinanceLedger::key($a['request_key']??null),'payload_hash'=>FinanceLedger::hash($action,$a)];}
 private function write(string $t,int $owner,array $key,array $data,?int $team=null):array{
  $id=$this->l->replay($t,$owner,$key['request_key'],$key['payload_hash'],$team);return $id!==null?[200,['id'=>$id]]:[201,['id'=>$this->l->insert($t,['owner_id'=>$owner]+$key+$data)]];
 }
 private function result(int $id,int $status=201):array{return [$status,['id'=>$id]];}
 private function catalog(int $owner,string $action,array $a):array{
  $key=$this->request($action,$a);
  if($action==='course'){
   FinanceLedger::exact($a,['request_key','code','title','skill']);
   return $this->write('courses',$owner,$key,['code'=>InventoryLedger::code($a['code'],'/^[A-Z][A-Z0-9-]{1,39}$/D'),'title'=>AcademyPolicy::str($a['title'],100),'skill'=>InventoryLedger::choice($a['skill'],AcademyPolicy::SKILLS)]);
  }
  if($action==='version'){
   FinanceLedger::exact($a,['request_key','course_id','lessons','questions','passing_score','validity_days','practical_required']);$cid=FinanceLedger::id($a['course_id']);$c=$this->l->row('courses',$owner,$cid);
   if(!is_bool($a['practical_required']))throw new InvalidArgumentException();[$lessons,$questions]=AcademyPolicy::curriculum($a['lessons'],$a['questions'],$c['skill']);
   return $this->write('versions',$owner,$key,['course_id'=>$cid,'version'=>(int)$this->l->q('SELECT COALESCE(max(version),0)+1 FROM core.academy_versions WHERE course_id=?',[$cid])->fetchColumn(),'lessons'=>AcademyProgress::json($lessons),'questions'=>AcademyProgress::json($questions),'passing_score'=>InventoryLedger::number($a['passing_score'],80,100),'validity_days'=>InventoryLedger::number($a['validity_days'],30,730),'practical_required'=>$a['practical_required']]);
  }
  FinanceLedger::exact($a,['request_key','code','title','version_ids','ordered']);
  if(!is_bool($a['ordered'])||!is_array($a['version_ids'])||!array_is_list($a['version_ids'])||count($a['version_ids'])<1||count($a['version_ids'])>10)throw new InvalidArgumentException();
  $ids=array_map([FinanceLedger::class,'id'],$a['version_ids']);if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException();foreach($ids as $id)$this->l->row('versions',$owner,$id);
  return $this->write('paths',$owner,$key,['code'=>InventoryLedger::code($a['code'],'/^[A-Z][A-Z0-9-]{1,39}$/D'),'title'=>AcademyPolicy::str($a['title'],100),'version_ids'=>AcademyProgress::json($ids),'ordered'=>$a['ordered']]);
 }
 private function seed(int $owner,array $a):array{
  FinanceLedger::exact($a,['confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  $ids=[];$created=0;$stable=fn($name)=>'00000000-0000-4000-a000-'.substr(hash('sha256','academy-starter:'.$name),0,12);
  foreach(AcademyPolicy::catalog() as $c){
   $cid=$this->l->q('SELECT id FROM core.academy_courses WHERE owner_id=? AND code=?',[$owner,$c['code']])->fetchColumn();
   if($cid===false){$cid=$this->l->insert('courses',['owner_id'=>$owner,'code'=>$c['code'],'title'=>$c['title'],'skill'=>$c['skill'],'request_key'=>$stable('course:'.$c['code']),'payload_hash'=>FinanceLedger::hash('starter-course',$c)]);$created++;}
   $course=$this->l->row('courses',$owner,(int)$cid);if($course['skill']!==$c['skill']||$course['title']!==$c['title'])throw new AcademyConflict();
   $vid=$this->l->q('SELECT id FROM core.academy_versions WHERE course_id=? AND version=1',[$cid])->fetchColumn();
   if($vid===false){$vid=$this->l->insert('versions',['owner_id'=>$owner,'course_id'=>$cid,'version'=>1,'lessons'=>AcademyProgress::json($c['lessons']),'questions'=>AcademyProgress::json($c['questions']),'passing_score'=>$c['passing_score'],'validity_days'=>$c['validity_days'],'practical_required'=>$c['practical_required'],'request_key'=>$stable('version:'.$c['code']),'payload_hash'=>FinanceLedger::hash('starter-version',$c)]);$created++;}
   $v=$this->l->row('versions',$owner,(int)$vid);if(trim($v['payload_hash'])!==FinanceLedger::hash('starter-version',$c))throw new AcademyConflict();
   $ids[$c['code']]=(int)$vid;
  }
  foreach(AcademyPolicy::paths() as $p){
   $versions=array_map(fn($code)=>$ids[$code],$p['codes']);$existing=$this->l->q('SELECT id FROM core.academy_paths WHERE owner_id=? AND code=?',[$owner,$p['code']])->fetchColumn();
   if($existing===false){$this->l->insert('paths',['owner_id'=>$owner,'code'=>$p['code'],'title'=>$p['title'],'version_ids'=>AcademyProgress::json($versions),'ordered'=>true,'request_key'=>$stable('path:'.$p['code']),'payload_hash'=>FinanceLedger::hash('starter-path',$p)]);$created++;}
   else if(trim($this->l->row('paths',$owner,(int)$existing)['payload_hash'])!==FinanceLedger::hash('starter-path',$p))throw new AcademyConflict();
  }
  return [200,['created_records'=>$created,'courses'=>count($ids),'paths'=>count(AcademyPolicy::paths())]];
 }
 private function enroll(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','team_id','version_id','path_id','prior_id','due_on','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  $team=FinanceLedger::id($a['team_id']);$key=$this->request('enroll',$a);if(($id=$this->l->replay('enrollments',$owner,$key['request_key'],$key['payload_hash'],$team))!==null)return $this->result($id,200);
  $v=$this->l->row('versions',$owner,FinanceLedger::id($a['version_id']));$prior=InventoryLedger::opt($a['prior_id']);$path=InventoryLedger::opt($a['path_id']);$due=FinanceLedger::date($a['due_on'],true);
  if($due<FinanceLedger::today())throw new InvalidArgumentException();
  $cycle=1;if($prior!==null){$e=$this->l->row('enrollments',$owner,$prior);if((int)$e['team_id']!==$team||(int)$e['course_id']!==(int)$v['course_id'])throw new AcademyConflict();$cycle=(int)$e['cycle']+1;}
  return $this->write('enrollments',$owner,$key,['team_id'=>$team,'course_id'=>$v['course_id'],'version_id'=>$v['id'],'path_id'=>$path,'prior_id'=>$prior,'due_on'=>$due,'cycle'=>$cycle],$team);
 }
 private function enrollPath(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','team_id','path_id','due_on','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  $key=FinanceLedger::key($a['request_key']);$team=FinanceLedger::id($a['team_id']);$p=$this->l->row('paths',$owner,FinanceLedger::id($a['path_id']));$ids=[];$created=0;
  foreach(AcademyProgress::decode($p['version_ids']) as $v){$h=hash('sha256','academy-path:'.$key.':'.$v);$derived=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,12,3).'-a'.substr($h,15,3).'-'.substr($h,18,12);
   $r=$this->enroll($owner,['request_key'=>$derived,'team_id'=>$team,'version_id'=>$v,'path_id'=>(int)$p['id'],'prior_id'=>null,'due_on'=>$a['due_on'],'confirmed'=>true]);$ids[]=$r[1]['id'];if($r[0]===201)$created++;
  }
  return [$created?201:200,['id'=>$ids[0],'enrollment_ids'=>$ids]];
 }
 private function curriculum(int $owner,array $a):array{
  FinanceLedger::exact($a,['version_id']);$v=$this->l->row('versions',$owner,FinanceLedger::id($a['version_id']));$out=AcademyProgress::safe($v);$out['questions']=AcademyPolicy::publicQuestions($out['questions']);return [200,$out];
 }
 private function practical(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','enrollment_id','rubric','evidence_code','confirmed']);if($a['confirmed']!==true||!is_object($a['rubric']))throw new InvalidArgumentException();$rubric=(array)$a['rubric'];FinanceLedger::exact($rubric,['procedure','safety','quality']);foreach($rubric as $v)if(!is_bool($v))throw new InvalidArgumentException();
  $key=$this->request('practical',$a);if(($id=$this->l->replay('practical_reviews',$owner,$key['request_key'],$key['payload_hash']))!==null)return $this->result($id,200);
  $e=$this->l->row('enrollments',$owner,FinanceLedger::id($a['enrollment_id']));$attempt=$this->l->q('SELECT id FROM core.academy_attempts WHERE enrollment_id=? AND passed',[$e['id']])->fetchColumn();if($attempt===false)throw new AcademyConflict();
  return $this->write('practical_reviews',$owner,$key,['team_id'=>$e['team_id'],'enrollment_id'=>$e['id'],'attempt_id'=>$attempt,'passed'=>!in_array(false,$rubric,true),'evidence_code'=>FinanceLedger::ref($a['evidence_code']),'rubric'=>AcademyProgress::json($rubric)]);
 }
 private function certify(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','enrollment_id','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();$key=$this->request('certify',$a);if(($id=$this->l->replay('certificates',$owner,$key['request_key'],$key['payload_hash']))!==null)return $this->result($id,200);
  $e=$this->l->row('enrollments',$owner,FinanceLedger::id($a['enrollment_id']));$view=$this->l->view($e);if($view['status']!=='ready_to_certify')throw new AcademyConflict();$v=$this->l->row('versions',$owner,(int)$e['version_id']);$attempt=end($view['attempts']);
  return $this->write('certificates',$owner,$key,['team_id'=>$e['team_id'],'enrollment_id'=>$e['id'],'version_id'=>$v['id'],'attempt_id'=>$attempt['id'],'code'=>'SYN-LRA-'.strtoupper(bin2hex(random_bytes(12))),'issued_on'=>FinanceLedger::today(),'expires_on'=>FinanceLedger::shift(FinanceLedger::today(),(int)$v['validity_days'])]);
 }
 private function revoke(int $owner,array $a):array{
  FinanceLedger::exact($a,['request_key','certificate_id','reason','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();
  $c=$this->l->row('certificates',$owner,FinanceLedger::id($a['certificate_id']));
  return $this->write('certificate_events',$owner,$this->request('revoke',$a),['certificate_id'=>$c['id'],'reason'=>InventoryLedger::choice($a['reason'],['issued_in_error','procedure_changed','assessment_invalid','other'])]);
 }
 private function learner(int $owner,int $team,int $account,string $action,array $a):array{
  if($action==='list'){FinanceLedger::exact($a,['after_id','limit']);$after=InventoryLedger::number($a['after_id'],0,9007199254740991);$limit=InventoryLedger::number($a['limit'],1,50);$rows=$this->l->q("SELECT * FROM core.academy_enrollments WHERE owner_id=? AND team_id=? AND id>? ORDER BY id LIMIT ".($limit+1),[$owner,$team,$after])->fetchAll();$more=count($rows)>$limit;if($more)array_pop($rows);$items=array_map(fn($r)=>$this->l->view($r),$rows);return [200,['items'=>$items,'has_more'=>$more,'next_after_id'=>$items?end($items)['id']:$after]];}
  $e=$this->l->row('enrollments',$owner,FinanceLedger::id($a['enrollment_id']??null));if((int)$e['team_id']!==$team)throw new AcademyConflict();
  if($action==='get'){FinanceLedger::exact($a,['enrollment_id']);return [200,$this->l->view($e,true)];}
  $key=$this->request($action,$a);$table=$action==='attempt'?'attempts':'progress_events';
  if(($old=$this->l->replay($table,$owner,$key['request_key'],$key['payload_hash'],$team))!==null)return [200,['id'=>$old,'enrollment'=>$this->l->view($e,true)]];
  $base=['team_id'=>$team,'enrollment_id'=>$e['id'],'account_id'=>$account];$view=$this->l->view($e);
  if($action==='lesson'){
   FinanceLedger::exact($a,['request_key','enrollment_id','lesson_key']);if(!in_array($view['status'],['learning','assessment_ready'],true)||$view['attempts'])throw new AcademyConflict();
   $data=['kind'=>'lesson','lesson_key'=>AcademyPolicy::key($a['lesson_key']),'attempt_number'=>0];
  }elseif($action==='review'){
   FinanceLedger::exact($a,['request_key','enrollment_id','confirmed']);if($a['confirmed']!==true)throw new InvalidArgumentException();if($view['status']!=='review_required')throw new AcademyConflict();
   $data=['kind'=>'review','lesson_key'=>null,'attempt_number'=>count($view['attempts'])];
  }else{
   FinanceLedger::exact($a,['request_key','enrollment_id','answers']);if($view['status']!=='assessment_ready')throw new AcademyConflict();
   $v=$this->l->row('versions',$owner,(int)$e['version_id']);$score=AcademyPolicy::score(AcademyProgress::decode($v['questions']),$a['answers'],(int)$v['passing_score']);
   $data=['number'=>count($view['attempts'])+1,'answers'=>AcademyProgress::json($a['answers'])]+$score;
  }
  $id=$this->l->insert($table,['owner_id'=>$owner]+$key+$base+$data);
  return [201,['id'=>$id,'enrollment'=>$this->l->view($e,true)]];
 }
 public function handle(string $method,string $path,array $query,string $authorization,string $type,string $raw):array{
  if(!preg_match('~^/v1/(admin|professional-portal)/academy/([a-z-]+)$~D',$path,$m))return FinanceLedger::fail(404);$admin=$m[1]==='admin';$action=$m[2];
  if(!in_array($action,$admin?['seed','course','version','path','enroll','enroll-path','curriculum','practical','certify','revoke','report','verify','get']:['list','get','lesson','review','attempt'],true))return FinanceLedger::fail(404);
  if($method!=='POST')return [405,['error'=>'Method not allowed']];if($query)return FinanceLedger::fail(400);if(strtolower(trim(explode(';',$type)[0]))!=='application/json')return [415,['error'=>'JSON required']];if(getenv('CORE_LAB')!=='1')return FinanceLedger::fail(503);
  $obj=json_decode($raw,false,32,JSON_THROW_ON_ERROR);if(!is_object($obj))throw new InvalidArgumentException();$a=(array)$obj;
  try{return Database::transaction($this->p,function()use($admin,$action,$a,$authorization){
   $this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('academy-intelligence:v1',0))");$this->l->q("SELECT pg_advisory_xact_lock(hashtextextended('professional-portal:v1',0))");$this->l->q('SELECT pg_advisory_xact_lock(881208)');
   if(!$admin){$actor=$this->professional($authorization);if(!$actor||!$this->scope((int)$actor['owner_id']))return FinanceLedger::fail(401);$owner=(int)$actor['owner_id'];$r=$this->learner($owner,(int)$actor['team_id'],(int)$actor['id'],$action,$a);}
   else{$actor=$this->auth->actor($authorization);if(!$actor)return FinanceLedger::fail(401);$owner=(int)$actor['id'];if($actor['role']!=='owner'||!$this->scope($owner))return FinanceLedger::fail(403);
    $r=match($action){'seed'=>$this->seed($owner,$a),'course','version','path'=>$this->catalog($owner,$action,$a),'enroll'=>$this->enroll($owner,$a),'enroll-path'=>$this->enrollPath($owner,$a),'curriculum'=>$this->curriculum($owner,$a),'practical'=>$this->practical($owner,$a),'certify'=>$this->certify($owner,$a),'revoke'=>$this->revoke($owner,$a),'report'=>$this->report($owner,$a),'verify'=>$this->verify($owner,$a),'get'=>$this->get($owner,$a)};
   }
   if($r[0]===201)$this->auth->audit($owner,$action,'academy',$r[1]['id'],'success');
   if(in_array($r[0],[200,201],true))$r[1]+=['synthetic'=>true,'internal_only'=>true,'employment_decisions_authorized'=>false];
   return $r;
  });}catch(AcademyConflict){return FinanceLedger::fail(409);}catch(\PDOException $e){if(in_array($e->getCode(),['23503','23505','23514'],true))return FinanceLedger::fail(409);throw $e;}
 }
 private function report(int $owner,array $a):array{FinanceLedger::exact($a,[]);return $this->l->report($owner);}
 private function get(int $owner,array $a):array{FinanceLedger::exact($a,['enrollment_id']);return [200,$this->l->view($this->l->row('enrollments',$owner,FinanceLedger::id($a['enrollment_id'])),true)];}
 private function verify(int $owner,array $a):array{FinanceLedger::exact($a,['code']);$code=InventoryLedger::code($a['code'],'/^SYN-LRA-[A-F0-9]{24}$/D');$r=$this->l->q('SELECT * FROM core.academy_certificates WHERE owner_id=? AND code=?',[$owner,$code])->fetch();return $r?[200,$this->l->certificate($r)]:FinanceLedger::fail(404);}
}
