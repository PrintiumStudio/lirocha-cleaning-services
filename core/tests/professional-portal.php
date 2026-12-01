<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Professional: $label\n";}
function req(Api $api,string $action,array $data,string $token,int $expected,string $method='POST',array $query=[],string $type='application/json'):array{
 $path=str_starts_with($action,'/')?$action:'/v1/professional-portal/'.$action;
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$data,JSON_THROW_ON_ERROR));ck($s===$expected,$action." expected $expected got $s");return $r;
}
function uuidF():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function quietF(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function httpF(string $url,string $path,array $data,string $token='',string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close'];if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$m=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$m['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,16,JSON_THROW_ON_ERROR),$m['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$status,$v]=$api->handle('POST','/v1/professional-portal/submit',[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$status,'id'=>$v['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ck($owner>0,'synthetic service owner');
 $o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'professional-staff@example.invalid','staff',$pw);$staff=req($api,'/v1/auth/login',['email'=>'professional-staff@example.invalid','password'=>$pw],'',200)['token'];
 $teams=[];$clients=[];$jobs=[];$properties=[];
 for($i=0;$i<2;$i++){
  $teams[]=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic professional $i','Contractor') RETURNING id")->fetchColumn();
  $clients[]=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic professional client $i') RETURNING id")->fetchColumn();
  $jobs[]=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES (".$clients[$i].",'scheduled') RETURNING id")->fetchColumn();
  $q=$m->prepare("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,now()-interval '20 minutes',now()+interval '2 hours','America/New_York')");$q->execute([$jobs[$i]]);
  $q=$m->prepare('INSERT INTO core.job_assignments(job_id,team_id) VALUES (?,?)');$q->execute([$jobs[$i],$teams[$i]]);
  $profile=['label'=>'Professional home '.$i,'sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>['cat'],'restrictions'=>['no_bleach'],'preferences'=>['shoes_off']];
  $properties[]=req($api,'/v1/admin/home-dna/create',['client_id'=>$clients[$i],'request_key'=>uuidF(),'profile'=>$profile],$o,201)['id'];
 }
 $admin='/v1/admin/professional-portal/';$page=['after_id'=>0,'limit'=>25];
 req($api,$admin.'issue',['team_id'=>$teams[0]],$staff,403);req($api,$admin.'issue',['team_id'=>$teams[0]],'',401);
 $aa=req($api,$admin.'issue',['team_id'=>$teams[0]],$o,201);$bb=req($api,$admin.'issue',['team_id'=>$teams[1]],$o,201);req($api,$admin.'issue',['team_id'=>$teams[0]],$o,409);
 $ta=req($api,'login',['credential'=>$aa['credential']],'',200)['token'];$tb=req($api,'login',['credential'=>$bb['credential']],'',200)['token'];
 req($api,'login',['credential'=>str_repeat('0',64)],'',401);req($api,'login',['credential'=>$o],'',401);req($api,'me',[],$o,401);req($api,'/v1/me',[],$ta,401,'GET');req($api,'/v1/customer-portal/me',[],$ta,401);
 ck(req($api,'me',[],$ta,200)['team_id']===$teams[0],'explicit professional binding');
 $a=req($api,'schedule',$page,$ta,200)['items'];$b=req($api,'schedule',$page,$tb,200)['items'];ck(count($a)===1&&$a[0]['id']===$jobs[0]&&count($b)===1&&$b[0]['id']===$jobs[1],'exclusive assignment ACL');
 ck(!array_key_exists('client_id',$a[0])&&!array_key_exists('team_id',$a[0]),'minimal schedule projection');
 req($api,'schedule',$page+['team_id'=>$teams[1]],$ta,400);req($api,'schedule',['after_id'=>0,'limit'=>26],$ta,400);req($api,'schedule',$page,$ta,405,'GET');req($api,'schedule',$page,$ta,400,'POST',['x'=>1]);req($api,'schedule',$page,$ta,415,'POST',[],'text/plain');
 req($api,'instructions',['job_id'=>$jobs[0]],$ta,404);req($api,$admin.'instructions',['job_id'=>$jobs[0],'team_id'=>$teams[0],'property_id'=>$properties[1]],$o,404);
 req($api,$admin.'instructions',['job_id'=>$jobs[0],'team_id'=>$teams[0],'property_id'=>$properties[0]],$o,201);
 $ins=req($api,'instructions',['job_id'=>$jobs[0]],$ta,200);ck(array_keys($ins)===['job_id','revision','rooms','pets','restrictions','preferences']&&$ins['restrictions']===['no_bleach'],'authorized safe instructions only');
 req($api,'instructions',['job_id'=>$jobs[0]],$tb,404);
 $base=['request_key'=>uuidF(),'kind'=>'check_in','job_id'=>$jobs[0],'assignment_version'=>$a[0]['assignment_version'],'observed_at'=>time()-120,'code'=>null,'available_from'=>null,'available_until'=>null];
 req($api,'submit',$base,$tb,404);req($api,'submit',array_replace($base,['assignment_version'=>str_repeat('0',64)]),$ta,409);
 req($api,'submit',array_replace($base,['kind'=>'pause','request_key'=>uuidF()]),$ta,409);
 $before=$m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn();
 $out=req($api,'submit',$base,$ta,201);ck($out['payroll_authorized']===false&&$out['status']==='recorded_for_review','time record pending review');ck(req($api,'submit',$base,$ta,200)===$out,'exact idempotent replay');
 req($api,'submit',array_replace($base,['kind'=>'pause']),$ta,409);
 req($api,'submit',array_replace($base,['request_key'=>uuidF()]),$ta,409);
 $event=fn(string $kind,int $offset,?string $code=null)=>array_replace($base,['request_key'=>uuidF(),'kind'=>$kind,'observed_at'=>time()+$offset,'code'=>$code]);
 req($api,'submit',$event('pause',-110),$ta,201);req($api,'submit',$event('check_out',-105),$ta,409);req($api,'submit',$event('resume',-100),$ta,201);
 req($api,'submit',$event('checklist',-90,'supplies_ready'),$ta,201);req($api,'submit',$event('checklist',-89,'supplies_ready'),$ta,409);
 req($api,'submit',$event('incident',-80,'supply_shortage'),$ta,201);req($api,'submit',$event('incident',-79,'<script>'),$ta,400);
 req($api,'submit',$event('check_out',-70),$ta,201);
 $state=req($api,'schedule',$page,$ta,200)['items'][0];ck($state['state']==='check_out'&&$state['checklist']===['supplies_ready'],'valid journey and checklist');
 $loc=['job_id'=>$jobs[0],'lat'=>42.9956,'lon'=>-71.4548,'accuracy_m'=>10,'observed_at'=>time()];
 req($api,'location',$loc,$ta,409);
 $tracking=req($api,'/v1/tracking/issue',['job_id'=>$jobs[0],'dest_lat'=>42.9956,'dest_lon'=>-71.4548],$o,201);
 $trackingBefore=$m->query("SELECT md5(to_jsonb(t)::text) FROM core.tracking_sessions t WHERE job_id=".$jobs[0])->fetchColumn();
 req($api,'submit',$event('location_consent',0),$ta,201);$v=req($api,'location',$loc,$ta,200);ck($v===['near_assigned_destination'=>true,'position_stored'=>false,'tracking_modified'=>false],'online proximity without storing coordinates');
 req($api,'location',array_replace($loc,['observed_at'=>time()-90]),$ta,409);req($api,'location',$loc,$tb,404);
 req($api,'submit',$event('location_withdraw',0),$ta,201);req($api,'location',$loc,$ta,409);
 ck($trackingBefore===$m->query("SELECT md5(to_jsonb(t)::text) FROM core.tracking_sessions t WHERE job_id=".$jobs[0])->fetchColumn(),'legacy tracking unchanged');
 $date=(new DateTimeImmutable('today',new DateTimeZone('America/New_York')))->modify('+1 day')->format('Y-m-d');
 $avail=['request_key'=>uuidF(),'kind'=>'availability','job_id'=>null,'assignment_version'=>null,'observed_at'=>time(),'code'=>'available','available_from'=>$date,'available_until'=>$date];
 req($api,'submit',$avail,$ta,201);req($api,'submit',array_replace($avail,['request_key'=>uuidF(),'available_until'=>'2020-01-01']),$ta,400);
 req($api,'submit',array_replace($avail,['request_key'=>uuidF(),'observed_at'=>time()-90000]),$ta,409);
 $race=array_replace($avail,['request_key'=>uuidF(),'code'=>'unavailable']);
 $r->beginTransaction();$r->exec("SELECT pg_advisory_xact_lock(hashtextextended('professional-portal:v1',0))");$children=[];$results=[];
 try{for($i=0;$i<2;$i++){$p=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($p))throw new RuntimeException('race process unavailable');$children[]=[$p,$pipes];fwrite($pipes[0],json_encode(['token'=>$ta,'body'=>$race],JSON_THROW_ON_ERROR));fclose($pipes[0]);ck(trim((string)fgets($pipes[1]))==='ready','independent replay ready');}$r->commit();foreach($children as [$p,$pipes]){$line=fgets($pipes[1]);fclose($pipes[1]);$results[]=json_decode((string)$line,true,16,JSON_THROW_ON_ERROR);ck(proc_close($p)===0,'replay process exited');}}finally{if($r->inTransaction())$r->rollBack();}
 $statuses=array_column($results,'status');sort($statuses);ck($statuses===[200,201]&&$results[0]['id']===$results[1]['id'],'concurrent replay only one event');
 ck($before===$m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn(),'legacy job status untouched');
 req($api,$admin.'events',['team_id'=>$teams[0]]+$page,$staff,403);$queue=req($api,$admin.'events',['team_id'=>$teams[0]]+$page,$o,200);ck(count($queue['items'])===10&&$queue['payroll_authorized']===false,'owner review only');
 // Reassignment invalidates the old fingerprint and instruction publication, even on replay.
 req($api,'/v1/admin/governance/assignments',['job_id'=>$jobs[0],'team_id'=>$teams[1],'expected_team_id'=>$teams[0]],$o,200);
 req($api,'submit',$base,$ta,404);req($api,'instructions',['job_id'=>$jobs[0]],$ta,404);
 req($api,'instructions',['job_id'=>$jobs[0]],$tb,404);
 req($api,'submit',array_replace($base,['request_key'=>uuidF()]),$tb,409);
 $ta2=req($api,'login',['credential'=>$aa['credential']],'',200)['token'];req($api,'me',[],$ta,401);req($api,'me',[],$ta2,200);
 $gw=getenv('HOME_DNA_GATEWAY');ck(is_string($gw)&&$gw!=='','actual gateway configured');$url='http://'.$gw.':8080';$path='/api/v1/professional-portal/';
 ck(httpF($url,$path.'me',[],$ta2,'https://external.invalid')[0]===403,'CSRF rejected');
 ck(httpF($url,$path.'me',[],$ta2)[0]===200,'gateway authenticated');ck(httpF($url,$path.'me',[],$o)[0]===401,'gateway identity separation');
 req($api,'logout',[],$ta2,200);req($api,'me',[],$ta2,401);
 req($api,$admin.'revoke',['account_id'=>$bb['account_id']],$o,200);req($api,'me',[],$tb,401);req($api,'login',['credential'=>$bb['credential']],'',401);
 $new=req($api,$admin.'issue',['team_id'=>$teams[1]],$o,201);$t=req($api,'login',['credential'=>$new['credential']],'',200)['token'];$m->exec("UPDATE core.professional_sessions SET expires_at=now()-interval '1 second' WHERE account_id=".(int)$new['account_id']);req($api,'me',[],$t,401);
 foreach(["UPDATE core.professional_events SET code='Changed'","DELETE FROM core.professional_accounts","UPDATE core.professional_instructions SET team_id=".$teams[1]] as $sql){try{$r->exec($sql);throw new RuntimeException('runtime mutation allowed');}catch(PDOException $e){ck($e->getCode()==='42501','runtime append-only privileges');}}
 $tables=['professional_accounts'=>'id','professional_revocations'=>'account_id','professional_sessions'=>'id','professional_instructions'=>'id','professional_events'=>'id'];$hashes=[];
 foreach($tables as $table=>$order)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn();
 ck((int)$backup->query('SELECT count(*) FROM core.professional_events')->fetchColumn()===10,'backup reads evidence');
 ck(quietF(['php',__DIR__.'/../bin/backup.php','professional-portal.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated professional backup');
 $adminDb=Database::connect('admin');$adminDb->exec('DROP DATABASE core_restore WITH (FORCE)');$adminDb->exec('CREATE DATABASE core_restore');$adminDb->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ck(quietF(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/professional-portal.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated professional restore');
 $rest=Database::connect('admin','core_restore');foreach($tables as $table=>$order)ck($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' digest');
 unlink('/lab-backups/professional-portal.dump');
 echo "$n professional portal assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Professional portal failure: ".$e->getMessage()."\n");exit(1);}
