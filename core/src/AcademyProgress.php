<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
use InvalidArgumentException;
final class AcademyProgress {
 public const TABLES=['courses','versions','paths','enrollments','progress_events','attempts','practical_reviews','certificates','certificate_events'];
 public function __construct(private PDO $p){}
 public function q(string $sql,array $args=[]):\PDOStatement{$s=$this->p->prepare($sql);$s->execute($args);return $s;}
 public static function json(mixed $v):string{return json_encode($v,JSON_THROW_ON_ERROR);}
 public static function decode(string $v):array{return json_decode($v,true,32,JSON_THROW_ON_ERROR);}
 public function row(string $t,int $owner,int $id):array{
  if(!in_array($t,self::TABLES,true))throw new InvalidArgumentException();
  $r=$this->q("SELECT * FROM core.academy_$t WHERE owner_id=? AND id=?",[$owner,$id])->fetch();if(!$r)throw new AcademyConflict();return $r;
 }
 public function replay(string $t,int $owner,string $key,string $hash,?int $team=null):?int{
  if(!in_array($t,self::TABLES,true))throw new InvalidArgumentException();$sql="SELECT id,payload_hash FROM core.academy_$t WHERE owner_id=? AND request_key=?";$args=[$owner,$key];if($team!==null){$sql.=' AND team_id=?';$args[]=$team;}$r=$this->q($sql,$args)->fetch();if(!$r)return null;if(!hash_equals(trim($r['payload_hash']),$hash))throw new AcademyConflict();return (int)$r['id'];
 }
 public function insert(string $t,array $a):int{
  if(!in_array($t,self::TABLES,true))throw new InvalidArgumentException();foreach(array_keys($a) as $k)if(!preg_match('/^[a-z_]+$/D',$k))throw new InvalidArgumentException();
  return (int)$this->q("INSERT INTO core.academy_$t(".implode(',',array_keys($a)).') VALUES ('.implode(',',array_fill(0,count($a),'?')).') RETURNING id',array_map(fn($v)=>is_bool($v)?($v?'true':'false'):$v,array_values($a)))->fetchColumn();
 }
 public static function safe(array $r):array{
  unset($r['owner_id'],$r['account_id'],$r['request_key'],$r['payload_hash'],$r['answers']);
  foreach($r as $k=>$v){if($v===null)continue;if(in_array($k,['lessons','questions','version_ids','rubric'],true))$r[$k]=self::decode($v);elseif($k==='id'||str_ends_with($k,'_id')||in_array($k,['version','cycle','number','score','passing_score','validity_days','attempt_number'],true))$r[$k]=(int)$v;}
  return $r;
 }
 public function certificate(array $c):array{
  $v=self::safe($c);$v['status']=$this->q('SELECT 1 FROM core.academy_certificate_events WHERE certificate_id=?',[$c['id']])->fetchColumn()!==false?'revoked':($c['expires_on']<FinanceLedger::today()?'expired':'valid');
  $v['days_remaining']=(int)(new \DateTimeImmutable(FinanceLedger::today()))->diff(new \DateTimeImmutable($c['expires_on']))->format('%r%a');return $v;
 }
 public function unlocked(array $e):bool{
  if($e['path_id']===null)return true;$p=$this->row('paths',(int)$e['owner_id'],(int)$e['path_id']);if(!$p['ordered'])return true;
  foreach(self::decode($p['version_ids']) as $v){if($v===(int)$e['version_id'])return true;if(!$this->q("SELECT 1 FROM core.academy_certificates c WHERE c.owner_id=? AND c.team_id=? AND c.version_id=? AND c.expires_on>=? AND NOT EXISTS(SELECT 1 FROM core.academy_certificate_events x WHERE x.certificate_id=c.id)",[$e['owner_id'],$e['team_id'],$v,FinanceLedger::today()])->fetchColumn())return false;}return false;
 }
 public function view(array $e,bool $detail=false):array{
  $owner=(int)$e['owner_id'];$v=$this->row('versions',$owner,(int)$e['version_id']);$course=$this->row('courses',$owner,(int)$e['course_id']);$id=$e['id'];
  $lessons=self::decode($v['lessons']);$done=$this->q("SELECT lesson_key FROM core.academy_progress_events WHERE enrollment_id=? AND kind='lesson' ORDER BY id",[$id])->fetchAll(PDO::FETCH_COLUMN);
  $attempts=array_map([self::class,'safe'],$this->q('SELECT id,number,score,safety_passed,passed,created_at FROM core.academy_attempts WHERE enrollment_id=? ORDER BY number',[$id])->fetchAll());$last=$attempts?end($attempts):null;
  $reviewed=$last!==null&&$this->q("SELECT 1 FROM core.academy_progress_events WHERE enrollment_id=? AND kind='review' AND attempt_number=?",[$id,$last['number']])->fetchColumn()!==false;
  $practical=$this->q('SELECT id,passed FROM core.academy_practical_reviews WHERE enrollment_id=? ORDER BY id DESC LIMIT 1',[$id])->fetch()?:null;
  $cert=$this->q('SELECT * FROM core.academy_certificates WHERE enrollment_id=?',[$id])->fetch()?:null;
  $superseded=$this->q('SELECT 1 FROM core.academy_enrollments WHERE prior_id=?',[$id])->fetchColumn()!==false;
  $unlocked=$this->unlocked($e);$status=match(true){$superseded=>'superseded',$cert!==null=>'certified',!$unlocked=>'locked',$last!==null&&$last['passed']=>($v['practical_required']&&!($practical['passed']??false)?'practical_pending':'ready_to_certify'),count($attempts)>=3=>'attempts_exhausted',$last!==null&&!$reviewed=>'review_required',count($done)===count($lessons)=>'assessment_ready',default=>'learning'};
  $out=self::safe($e)+['title'=>$course['title'],'skill'=>$course['skill'],'version'=>(int)$v['version'],'status'=>$status,'completed_lessons'=>$done,'lesson_count'=>count($lessons),'progress_percent'=>intdiv(count($done)*100,count($lessons)),'attempts'=>$attempts,'practical_required'=>(bool)$v['practical_required'],'practical_passed'=>(bool)($practical['passed']??false),'certificate'=>$cert?$this->certificate($cert):null,'overdue'=>$e['due_on']<FinanceLedger::today()&&!in_array($status,['certified','superseded'],true)];
  if($detail&&$unlocked){$out['lessons']=$lessons;$out['questions']=$status==='assessment_ready'?AcademyPolicy::publicQuestions(self::decode($v['questions'])):[];}
  return $out;
 }
 public function report(int $owner):array{
  $rows=$this->q('SELECT * FROM core.academy_enrollments WHERE owner_id=? ORDER BY id LIMIT 501',[$owner])->fetchAll();
  $teams=$this->q('SELECT id,display_name,work_role FROM core.team_members WHERE active ORDER BY id LIMIT 201')->fetchAll();
  $courses=$this->q('SELECT * FROM core.academy_courses WHERE owner_id=? ORDER BY id LIMIT 101',[$owner])->fetchAll();
  $paths=$this->q('SELECT * FROM core.academy_paths WHERE owner_id=? ORDER BY id LIMIT 101',[$owner])->fetchAll();
  $versions=$this->q('SELECT id,course_id,version,passing_score,validity_days,practical_required FROM core.academy_versions WHERE owner_id=? ORDER BY id LIMIT 301',[$owner])->fetchAll();
  if(count($rows)>500||count($teams)>200||count($courses)>100||count($paths)>100||count($versions)>300)return FinanceLedger::fail(503);
  $items=[];$matrix=[];$valid=0;$expiring=0;$completed=0;$scores=[];$alerts=[];$learners=[];$cycles=0;
  foreach($rows as $e){$v=$this->view($e);$items[]=$v;if($v['status']!=='superseded'){$cycles++;$learners[$v['team_id']]=true;if($v['status']==='certified')$completed++;if($v['overdue'])$alerts[]=['code'=>'overdue_training','enrollment_id'=>$v['id']];}
   foreach($v['attempts'] as $a)$scores[]=$a['score'];
   if($c=$v['certificate']){if($c['status']==='valid'){$valid++;if($c['days_remaining']<=30){$expiring++;$alerts[]=['code'=>'certificate_expiring','certificate_id'=>$c['id'],'days_remaining'=>$c['days_remaining'],'window'=>$c['days_remaining']<=7?7:($c['days_remaining']<=15?15:30)];}}elseif($c['status']==='expired')$alerts[]=['code'=>'certificate_expired','certificate_id'=>$c['id']];}
   $k=$v['team_id'].':'.$v['skill'];$m=['team_id'=>$v['team_id'],'skill'=>$v['skill'],'enrollment_id'=>$v['id'],'status'=>$v['status'],'certificate_status'=>$v['certificate']['status']??null,'progress_percent'=>$v['progress_percent']];
   if(!isset($matrix[$k])||$m['certificate_status']==='valid'||$matrix[$k]['certificate_status']!=='valid')$matrix[$k]=$m;
  }
  $recommend=$this->recommend($owner);if($recommend===null)return FinanceLedger::fail(503);
  $out=['courses'=>array_map([self::class,'safe'],$courses),'versions'=>array_map([self::class,'safe'],$versions),'paths'=>array_map([self::class,'safe'],$paths),'teams'=>array_map([self::class,'safe'],$teams),'enrollments'=>$items,'skills_matrix'=>array_values($matrix),'recommendations'=>$recommend,'alerts'=>$alerts,'metrics'=>['courses'=>count($courses),'enrolled_professionals'=>count($learners),'completion_percent'=>$cycles?intdiv($completed*100,$cycles):0,'average_score'=>$scores?round(array_sum($scores)/count($scores),2):null,'valid_certificates'=>$valid,'expiring_certificates'=>$expiring,'practical_pending'=>count(array_filter($items,fn($v)=>$v['status']==='practical_pending'))],'internal_only'=>true,'employment_decisions_authorized'=>false];
  return strlen(self::json($out))>800000?FinanceLedger::fail(503):[200,$out];
 }
 private function recommend(int $owner):?array{
  $rows=$this->q("SELECT i.id AS inspection_id,i.team_id,i.checklist,e.item_key,e.data FROM core.quality_inspections i JOIN core.quality_events e ON e.inspection_id=i.id JOIN core.team_members t ON t.id=i.team_id WHERE i.owner_id=? AND t.active AND e.actor_kind='owner' AND e.kind IN ('assess','verify') AND e.data->>'result'='fail' AND e.created_at>=now()-interval '90 days' ORDER BY e.id LIMIT 3001",[$owner])->fetchAll();if(count($rows)>3000)return null;
  $groups=[];foreach($rows as $r){$items=array_column(self::decode($r['checklist']),null,'key');$category=$items[$r['item_key']]['category']??'other';$data=self::decode($r['data']);$skill=AcademyPolicy::qualitySkill($category,$data['reason']??'other');$key=$r['team_id'].':'.$skill;$groups[$key]??=['team_id'=>(int)$r['team_id'],'skill'=>$skill,'sources'=>[],'categories'=>[]];$groups[$key]['sources'][(int)$r['inspection_id']]=true;$groups[$key]['categories'][$category]=true;}
  $out=[];foreach($groups as $g){$count=count($g['sources']);if($count<2&&$g['skill']!=='chemical_safety')continue;$course=$this->q('SELECT c.id,v.id AS version_id FROM core.academy_courses c JOIN core.academy_versions v ON v.course_id=c.id WHERE c.owner_id=? AND c.skill=? ORDER BY v.id DESC LIMIT 1',[$owner,$g['skill']])->fetch();$out[]=['team_id'=>$g['team_id'],'skill'=>$g['skill'],'distinct_inspections'=>$count,'categories'=>array_keys($g['categories']),'course_id'=>$course?(int)$course['id']:null,'version_id'=>$course?(int)$course['version_id']:null,'requires_owner_review'=>true];}return $out;
 }
}
final class AcademyConflict extends \RuntimeException {}
