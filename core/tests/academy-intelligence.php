<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger,InventoryLedger,AcademyProgress,AcademyPolicy};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckA(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;echo "PASS Academy: $s\n";}
function uuidA():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function reqA(Api $api,string $path,array $a,string $token,int $status=201,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$v]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$a,JSON_THROW_ON_ERROR));ckA($s===$status,$path." expected $status got $s");return $v;
}
function quietA(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function httpA(string $url,string $path,array $data,string $token,string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close','Authorization: Bearer '.$token];$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$meta['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$status,$v]=$api->handle('POST',$a['path'],[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$status,'id'=>$v['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$l=new AcademyProgress($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckA($owner>0,'canonical synthetic owner');$token=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$token)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'academy-staff@example.invalid','staff',$pw);Auth::bootstrap($m,'academy-other@example.invalid','owner',$pw);
 $staff=reqA($api,'/v1/auth/login',['email'=>'academy-staff@example.invalid','password'=>$pw],'',200)['token'];$other=reqA($api,'/v1/auth/login',['email'=>'academy-other@example.invalid','password'=>$pw],'',200)['token'];
 $ad='/v1/admin/academy/';$pr='/v1/professional-portal/academy/';$today=FinanceLedger::today();$due=FinanceLedger::shift($today,20);
 $call=fn($action,$a,$status=201)=>reqA($api,$ad.$action,$a,$token,$status);$report=fn()=>$call('report',[],200);
 ckA($report()['metrics']['courses']===0,'empty academy');
 reqA($api,$ad.'report',[],'',401);reqA($api,$ad.'report',[],$staff,403);reqA($api,$ad.'report',[],$other,403);reqA($api,$ad.'report',[],$token,405,'GET');reqA($api,$ad.'report',[],$token,400,'POST',['bad'=>1]);reqA($api,$ad.'report',[],$token,415,'POST',[],'text/plain');
 $team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic academy learner','Contractor') RETURNING id")->fetchColumn();$team2=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic academy other learner','Contractor') RETURNING id")->fetchColumn();
 $issue=fn($t)=>reqA($api,'/v1/admin/professional-portal/issue',['team_id'=>$t],$token);
 $login=fn($a)=>reqA($api,'/v1/professional-portal/login',['credential'=>$a['credential']],'',200)['token'];
 $acct=$issue($team);$pro=$login($acct);$otherAcct=$issue($team2);$pro2=$login($otherAcct);
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic academy client') RETURNING id")->fetchColumn();
 $customerAcct=reqA($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$token);$customer=reqA($api,'/v1/customer-portal/login',['credential'=>$customerAcct['credential']],'',200)['token'];
 reqA($api,$ad.'report',[],$pro,401);reqA($api,$pr.'list',['after_id'=>0,'limit'=>10],$customer,401);reqA($api,$pr.'list',['after_id'=>0,'limit'=>10],$token,401);
 // Real prior quality evidence, intentionally no client detail in recommendations.
 $job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();$m->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($job,now()-interval '20 minutes',now()+interval '2 hours','America/New_York'); INSERT INTO core.job_assignments(job_id,team_id) VALUES ($job,$team)");
 $profile=['label'=>'Synthetic academy property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $property=reqA($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidA(),'profile'=>$profile],$token)['id'];
 $inspection=reqA($api,'/v1/admin/quality/create',['job_id'=>$job,'property_id'=>$property,'request_key'=>uuidA()],$token)['id'];
 reqA($api,'/v1/admin/quality/event',['inspection_id'=>$inspection,'request_key'=>uuidA(),'kind'=>'assess','item_key'=>'safety','result'=>'fail','reason'=>'safety','stars'=>null],$token);
 $legacy=[];foreach(['quality_inspections','quality_events','inventory_moves','inventory_orders','finance_entries','smart_quotes','professional_events','booking_series','home_revisions'] as $t){$sort=$t==='home_revisions'?'property_id,revision':'id';$legacy[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$t x")->fetchColumn();}
 ckA($call('seed',['confirmed'=>true],200)['created_records']===23,'ten starter courses and three paths');ckA($call('seed',['confirmed'=>true],200)['created_records']===0,'seed idempotent');
 $rep=$report();$courses=array_column($rep['courses'],null,'code');$versions=array_column($rep['versions'],null,'course_id');$paths=array_column($rep['paths'],null,'code');ckA(count($courses)===10&&count($paths)===3,'catalog and path count');
 $fund=$versions[$courses['FUNDAMENTALS']['id']]['id'];$chem=$versions[$courses['CHEMICAL-SAFETY']['id']]['id'];$path=$paths['CLEANING-PRO']['id'];
 $recs=array_values(array_filter($rep['recommendations'],fn($v)=>$v['team_id']===$team));ckA(count($recs)===1&&$recs[0]['skill']==='chemical_safety'&&$recs[0]['version_id']===$chem&&$recs[0]['requires_owner_review']&&!isset($recs[0]['client_id']),'read-only quality recommendation');
 $assign=['request_key'=>uuidA(),'team_id'=>$team,'path_id'=>$path,'due_on'=>$due,'confirmed'=>true];$pathResult=$call('enroll-path',$assign);$ids=$pathResult['enrollment_ids'];ckA(count($ids)===5&&$call('enroll-path',$assign,200)['enrollment_ids']===$ids,'atomic path enrollment and replay');
 $call('enroll-path',array_replace($assign,['due_on'=>FinanceLedger::shift($due,1)]),409);
 $e=$ids[0];$c=$ids[1];$get=fn($id,$tok=null,$status=200)=>reqA($api,$pr.'get',['enrollment_id'=>$id],$tok??$pro,$status);$learn=fn($action,$data,$status=201,$tok=null)=>reqA($api,$pr.$action,$data,$tok??$pro,$status);
 ckA($get($c)['status']==='locked'&&!isset($get($c)['lessons']),'ordered prerequisite gates content');$get($e,$pro2,409);
 $learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$c,'lesson_key'=>'intro'],409);
 $learn('attempt',['request_key'=>uuidA(),'enrollment_id'=>$e,'answers'=>(object)['q1'=>0,'q2'=>1]],409);
 $les=['request_key'=>uuidA(),'enrollment_id'=>$e,'lesson_key'=>'intro'];$v=$learn('lesson',$les);ckA($v['enrollment']['progress_percent']===50,'lesson progress');ckA($learn('lesson',$les,200)['id']===$v['id'],'lesson replay');$learn('lesson',array_replace($les,['lesson_key'=>'practice']),409);
 $learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$e,'lesson_key'=>'practice']);$v=$get($e);ckA($v['status']==='assessment_ready'&&count($v['questions'])===2&&!isset($v['questions'][0]['correct']),'answer keys not returned');
 $learn('attempt',['request_key'=>uuidA(),'enrollment_id'=>$e,'answers'=>(object)['q1'=>0]],400);
 $bad=['request_key'=>uuidA(),'enrollment_id'=>$e,'answers'=>(object)['q1'=>1,'q2'=>0]];$a=$learn('attempt',$bad);ckA($a['enrollment']['attempts'][0]['score']===0&&$a['enrollment']['status']==='review_required','failed assessment scored by server');ckA($learn('attempt',$bad,200)['id']===$a['id'],'attempt replay');
 $good=['request_key'=>uuidA(),'enrollment_id'=>$e,'answers'=>(object)['q1'=>0,'q2'=>1]];$learn('attempt',$good,409);$learn('review',['request_key'=>uuidA(),'enrollment_id'=>$e,'confirmed'=>false],400);
 $learn('review',['request_key'=>uuidA(),'enrollment_id'=>$e,'confirmed'=>true]);$a=$learn('attempt',$good);ckA($a['enrollment']['status']==='ready_to_certify'&&$a['enrollment']['attempts'][1]['score']===100,'review and passing second attempt');
 $certify=fn($id)=>['request_key'=>uuidA(),'enrollment_id'=>$id,'confirmed'=>true];$payload=$certify($e);$cid=$call('certify',$payload)['id'];ckA($call('certify',$payload,200)['id']===$cid,'certificate issuance replay');$cert=$get($e)['certificate'];ckA($cert['status']==='valid'&&$cert['days_remaining']===365,'valid internal credential');ckA($call('verify',['code'=>$cert['code']],200)['id']===$cid,'private verification');
 ckA($get($c)['status']==='learning','prerequisite unlocked');
 foreach(['intro','practice'] as $key)$learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$c,'lesson_key'=>$key]);
 $learn('attempt',['request_key'=>uuidA(),'enrollment_id'=>$c,'answers'=>(object)['q1'=>0,'q2'=>1]]);
 $call('certify',$certify($c),409);
 $practical=['request_key'=>uuidA(),'enrollment_id'=>$c,'rubric'=>(object)['procedure'=>true,'safety'=>false,'quality'=>true],'evidence_code'=>'SYN-PRACTICE-1','confirmed'=>true];
 $call('practical',$practical);ckA($get($c)['status']==='practical_pending','failed practical blocks certificate');$call('certify',$certify($c),409);
 $call('practical',array_replace($practical,['request_key'=>uuidA(),'rubric'=>(object)['procedure'=>true,'safety'=>true,'quality'=>true]]));$certC=$call('certify',$certify($c))['id'];ckA($get($c)['certificate']['id']===$certC,'passed practical enables credential');
 $rev=['request_key'=>uuidA(),'certificate_id'=>$cid,'reason'=>'procedure_changed','confirmed'=>true];$call('revoke',$rev);$call('revoke',$rev,200);ckA($call('verify',['code'=>$cert['code']],200)['status']==='revoked','revoked credential verification');ckA($get($ids[2])['status']==='locked','revoked prerequisite relocks later course');
 $renew=['request_key'=>uuidA(),'team_id'=>$team,'version_id'=>$fund,'path_id'=>$path,'prior_id'=>$e,'due_on'=>$due,'confirmed'=>true];$renewId=$call('enroll',$renew)['id'];ckA($get($renewId)['cycle']===2&&$get($e)['status']==='superseded','renewal preserves previous cycle');
 $enroll=fn($t,$v)=>['request_key'=>uuidA(),'team_id'=>$t,'version_id'=>$v,'path_id'=>null,'prior_id'=>null,'due_on'=>$due,'confirmed'=>true];
 $course=$call('course',['request_key'=>uuidA(),'code'=>'SYN-SAFETY-EXAM','title'=>'Synthetic safety exam','skill'=>'chemical_safety'])['id'];
 $lessons=[(object)['key'=>'intro','title'=>'Synthetic lesson','body'=>'Follow approved instructions and stop if uncertain.']];
 $questions=[];for($i=1;$i<=5;$i++)$questions[]=(object)['key'=>'q'.$i,'prompt'=>'Synthetic question '.$i,'options'=>['Approved action','Unapproved action'],'correct'=>0,'safety'=>$i===5];
 $publish=['request_key'=>uuidA(),'course_id'=>$course,'lessons'=>$lessons,'questions'=>$questions,'passing_score'=>80,'validity_days'=>30,'practical_required'=>false];$ver=$call('version',$publish)['id'];$call('version',$publish,200);
 $v2=$call('version',array_replace($publish,['request_key'=>uuidA(),'validity_days'=>365]))['id'];ckA($call('curriculum',['version_id'=>$v2],200)['version']===2,'immutable sequential revisions');
 $x=$call('enroll',$enroll($team2,$ver))['id'];$learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$x,'lesson_key'=>'intro'],201,$pro2);
 $ans=(object)['q1'=>0,'q2'=>0,'q3'=>0,'q4'=>0,'q5'=>1];$bad2=['request_key'=>uuidA(),'enrollment_id'=>$x,'answers'=>$ans];$v=$learn('attempt',$bad2,201,$pro2);ckA($v['enrollment']['attempts'][0]['score']===80&&!$v['enrollment']['attempts'][0]['passed']&&!$v['enrollment']['attempts'][0]['safety_passed'],'80 percent cannot bypass safety question');
 for($i=2;$i<=3;$i++){$learn('review',['request_key'=>uuidA(),'enrollment_id'=>$x,'confirmed'=>true],201,$pro2);$learn('attempt',array_replace($bad2,['request_key'=>uuidA()]),201,$pro2);}
 ckA($get($x,$pro2)['status']==='attempts_exhausted','three attempt ceiling');$learn('review',['request_key'=>uuidA(),'enrollment_id'=>$x,'confirmed'=>true],409,$pro2);
 $x2=$call('enroll',array_replace($enroll($team2,$ver),['prior_id'=>$x]))['id'];$learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$x2,'lesson_key'=>'intro'],201,$pro2);
 // Parallel submissions: one successful assessment, the other conflicts.
 $children=[];foreach([1,2] as $_){$body=['request_key'=>uuidA(),'enrollment_id'=>$x2,'answers'=>(object)['q1'=>0,'q2'=>0,'q3'=>0,'q4'=>0,'q5'=>0]];$proc=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('race child');fwrite($pipes[0],json_encode(['path'=>$pr.'attempt','token'=>$pro2,'body'=>$body],JSON_THROW_ON_ERROR));fclose($pipes[0]);$children[]=[$proc,$pipes[1]];}
 $statuses=[];foreach($children as [$proc,$out]){ckA(trim((string)fgets($out))==='ready','parallel contender ready');$v=json_decode(trim((string)fgets($out)),true,16,JSON_THROW_ON_ERROR);$statuses[]=$v['status'];fclose($out);ckA(proc_close($proc)===0,'parallel process complete');}sort($statuses);ckA($statuses===[201,409],'parallel attempt serialization');
 $short=$call('certify',$certify($x2))['id'];$rep=$report();ckA(in_array($short,array_column($rep['alerts'],'certificate_id'),true),'30-day expiration warning');
 $renewShort=$call('enroll',array_replace($enroll($team2,$v2),['prior_id'=>$x2]))['id'];ckA($get($renewShort,$pro2)['version']===2,'new revision renewal');
 reqA($api,'/v1/admin/professional-portal/revoke',['account_id'=>$acct['account_id']],$token,200);$get($renewId,$pro,401);$new=$issue($team);$pro=$login($new);ckA($get($renewId,$pro)['cycle']===2,'credential renewal preserves learner history');
 $learn('lesson',['request_key'=>uuidA(),'enrollment_id'=>$renewShort,'lesson_key'=>'intro'],201,$pro2);
 // Runtime cannot fabricate a passing grade.
 try{$l->insert('attempts',['owner_id'=>$owner,'team_id'=>$team2,'enrollment_id'=>$renewShort,'account_id'=>$otherAcct['account_id'],'number'=>1,'answers'=>'{"q1":0,"q2":0,"q3":0,"q4":0,"q5":1}','score'=>100,'safety_passed'=>true,'passed'=>true,'request_key'=>uuidA(),'payload_hash'=>str_repeat('a',64)]);throw new RuntimeException('forged attempt accepted');}catch(PDOException $ex){ckA($ex->getCode()==='23514','independent DB rejects forged safety score');}
 foreach(AcademyProgress::TABLES as $t){try{$r->exec("DELETE FROM core.academy_$t");throw new RuntimeException('runtime delete allowed');}catch(PDOException $ex){ckA($ex->getCode()==='42501','append-only privilege '.$t);}}
 foreach($legacy as $t=>$h){$sort=$t==='home_revisions'?'property_id,revision':'id';ckA($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$t x")->fetchColumn()===$h,'prior '.$t.' unchanged');}
 $gw=getenv('HOME_DNA_GATEWAY');ckA(is_string($gw)&&$gw!=='','private gateway configured');$url='http://'.$gw.':8080';ckA(httpA($url,'/api'.$ad.'report',[],$token,'https://external.invalid')[0]===403,'gateway CSRF');$h=httpA($url,'/api'.$ad.'report',[],$token);ckA($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway private no-store');
 $hashes=[];foreach(AcademyProgress::TABLES as $t){$table='academy_'.$t;$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();ckA((int)$backup->query("SELECT count(*) FROM core.$table")->fetchColumn()>0,'backup reads populated '.$table);}
 ckA(quietA(['php',__DIR__.'/../bin/backup.php','academy-intelligence.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated academy backup');
 $admin=Database::connect('admin');$admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckA(quietA(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/academy-intelligence.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated academy restore');
 $rest=Database::connect('admin','core_restore');foreach($hashes as $table=>$h)ckA($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$h,'restored '.$table.' digest');unlink('/lab-backups/academy-intelligence.dump');echo "$n academy intelligence assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Academy intelligence failure: ".$e->getMessage()."\n");exit(1);}
