<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,QualityPolicy};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Quality: $label\n";}
function req(Api $api,string $path,array $data,string $token,int $expected,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$data,JSON_THROW_ON_ERROR));ck($s===$expected,$path." expected $expected got $s");return $r;
}
function uuidQ():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function quietQ(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function httpQ(string $url,string $path,array $data,string $token='',string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close'];if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$m=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$m['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$m['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$status,$v]=$api->handle('POST',$a['path'],[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$status,'event_id'=>$v['event_id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ck($owner>0,'synthetic service owner');
 $o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'quality-staff@example.invalid','staff',$pw);$staff=req($api,'/v1/auth/login',['email'=>'quality-staff@example.invalid','password'=>$pw],'',200)['token'];
 $teams=[];$clients=[];$jobs=[];$props=[];$pro=[];$cust=[];$ca=[];$pa=[];
 $profile=['label'=>'Synthetic quality property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'kitchen','size'=>'M','sqft'=>160,'floor'=>'tile','surfaces'=>['ceramic'],'delicate'=>true,'heavy'=>false],['key'=>2,'type'=>'bath','size'=>'S','sqft'=>60,'floor'=>'tile','surfaces'=>['glass'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 for($i=0;$i<2;$i++){
  $teams[]=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic quality professional $i','Contractor') RETURNING id")->fetchColumn();
  $clients[]=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic quality client $i') RETURNING id")->fetchColumn();
  $jobs[]=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES (".$clients[$i].",'scheduled') RETURNING id")->fetchColumn();
  $q=$m->prepare("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,now()-interval '20 minutes',now()+interval '2 hours','America/New_York')");$q->execute([$jobs[$i]]);
  $q=$m->prepare('INSERT INTO core.job_assignments(job_id,team_id) VALUES (?,?)');$q->execute([$jobs[$i],$teams[$i]]);
  $props[]=req($api,'/v1/admin/home-dna/create',['client_id'=>$clients[$i],'request_key'=>uuidQ(),'profile'=>$profile],$o,201)['id'];
  $pa[]=req($api,'/v1/admin/professional-portal/issue',['team_id'=>$teams[$i]],$o,201);$pro[]=req($api,'/v1/professional-portal/login',['credential'=>$pa[$i]['credential']],'',200)['token'];
  $ca[]=req($api,'/v1/admin/customer-portal/issue',['client_id'=>$clients[$i]],$o,201);$cust[]=req($api,'/v1/customer-portal/login',['credential'=>$ca[$i]['credential']],'',200)['token'];
 }
 $ad='/v1/admin/quality/';$pr='/v1/professional-portal/quality/';$cu='/v1/customer-portal/quality/';$page=['after_id'=>0,'limit'=>25];
 $create=['job_id'=>$jobs[0],'property_id'=>$props[0],'request_key'=>uuidQ()];
 req($api,$ad.'create',$create,$staff,403);req($api,$ad.'create',$create,$pro[0],401);req($api,$ad.'create',array_replace($create,['property_id'=>$props[1]]),$o,404);
 $id=req($api,$ad.'create',$create,$o,201)['id'];ck(req($api,$ad.'create',$create,$o,200)['id']===$id,'idempotent inspection create');req($api,$ad.'create',array_replace($create,['request_key'=>uuidQ()]),$o,409);
 $id2=req($api,$ad.'create',['job_id'=>$jobs[1],'property_id'=>$props[1],'request_key'=>uuidQ()],$o,201)['id'];
 $get=['inspection_id'=>$id];$ins=req($api,$ad.'get',$get,$o,200);$items=$ins['items'];ck($ins['policy_version']===1&&$ins['property_revision']===1&&count($items)>10,'frozen room-specific checklist');
 ck(in_array('room-1-delicate',array_column($items,'key'),true)&&in_array('room-2-toilet',array_column($items,'key'),true),'delicate and bathroom task rules');
 ck($ins['summary']['score']===null,'no premature quality score');
 $updatedProfile=$profile;$updatedProfile['rooms']=[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]];
 req($api,'/v1/admin/home-dna/revise',['id'=>$props[0],'expected_revision'=>1,'profile'=>$updatedProfile],$o,200);
 $frozen=req($api,$ad.'get',$get,$o,200);ck($frozen['property_revision']===1&&$frozen['items']===$items,'later Home DNA revision does not change frozen checklist');
 ck(array_column(req($api,$pr.'list',$page,$pro[0],200)['items'],'id')===[$id],'professional list isolated');
 ck(array_column(req($api,$cu.'list',$page,$cust[1],200)['items'],'id')===[$id2],'customer list isolated');
 req($api,$pr.'get',$get,$pro[1],404);req($api,$cu.'get',$get,$cust[1],404);req($api,$cu.'get',$get,$pro[0],401);req($api,$pr.'get',$get,$o,401);req($api,$ad.'get',$get,$staff,403);req($api,$ad.'get',$get,$o,405,'GET');req($api,$ad.'get',$get,$o,400,'POST',['x'=>1]);req($api,$ad.'get',$get,$o,415,'POST',[],'text/plain');
 $v=req($api,$cu.'get',$get,$cust[0],200);ck($v['phase']==='pending'&&!array_intersect(['items','score','team_id','evidence'],array_keys($v)),'unpublished private data hidden');
 $ev=fn(string $kind,?string $item=null,?string $result=null,?string $reason=null,?int $stars=null,int $iid=0)=>['inspection_id'=>$iid?:$id,'request_key'=>uuidQ(),'kind'=>$kind,'item_key'=>$item,'result'=>$result,'reason'=>$reason,'stars'=>$stars];
 $before=$m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn();
 req($api,$ad.'event',$ev('finalize'),$o,409);req($api,$pr.'event',$ev('assess','safety','pass'),$pro[0],403);req($api,$cu.'event',$ev('feedback',null,null,null,5),$cust[0],409);
 req($api,$pr.'event',$ev('self_check','safety','done'),$pro[1],404);
 $self=$ev('self_check','safety','done');$first=req($api,$pr.'event',$self,$pro[0],201);ck(req($api,$pr.'event',$self,$pro[0],200)===$first,'idempotent self-check');
 req($api,$pr.'event',array_replace($self,['result'=>'issue']),$pro[0],409);req($api,$pr.'event',$ev('self_check','safety','done'),$pro[0],409);
 req($api,$ad.'event',$ev('assess','safety','na','not_present'),$o,400);req($api,$ad.'event',$ev('assess','unknown','pass'),$o,404);
 req($api,$ad.'event',$ev('evidence','safety'),$o,409);
 req($api,$cu.'event',$ev('consent'),$cust[0],201);req($api,$cu.'event',$ev('consent'),$cust[0],409);
 $photo=req($api,$pr.'event',$ev('evidence','safety'),$pro[0],201)['event_id'];req($api,$ad.'event',$ev('evidence','safety'),$o,409);
 $photoReq=$get+['evidence_id'=>$photo];$png=req($api,$ad.'evidence',$photoReq,$o,200);$bytes=base64_decode($png['base64'],true);ck($png['synthetic']===true&&$png['mime']==='image/png'&&str_starts_with($bytes,"\x89PNG\r\n\x1a\n")&&hash('sha256',$bytes)===$png['sha256'],'private deterministic PNG and integrity');
 req($api,$ad.'evidence',$photoReq,$cust[0],401);req($api,$pr.'evidence',$photoReq,$pro[0],404);
 req($api,$cu.'event',$ev('withdraw'),$cust[0],201);req($api,$ad.'evidence',$photoReq,$o,410);
 $consent=req($api,$cu.'event',$ev('consent'),$cust[0],201)['event_id'];req($api,$ad.'evidence',$photoReq,$o,410);
 $newPhoto=req($api,$ad.'event',$ev('evidence','safety'),$o,201)['event_id'];req($api,$ad.'evidence',$get+['evidence_id'=>$newPhoto],$o,200);
 // A synthetic expired fixture is inserted by the disposable migration identity, never via public API.
 $q=$m->prepare("INSERT INTO core.quality_events(inspection_id,actor_kind,actor_id,request_key,kind,item_key,data,payload_hash) VALUES (?,'owner',?,?,'evidence','room-1-floor',CAST(? AS jsonb),?) RETURNING id");
 $q->execute([$id,$owner,uuidQ(),json_encode(['consent_id'=>$consent,'expires_at'=>time()-1,'sha256'=>hash('sha256',QualityPolicy::fixture()),'fixture'=>'synthetic-tile-v1'],JSON_THROW_ON_ERROR),str_repeat('a',64)]);$expired=(int)$q->fetchColumn();req($api,$ad.'evidence',$get+['evidence_id'=>$expired],$o,410);
 req($api,$ad.'event',$ev('assess','safety','fail','safety'),$o,201);
 $race=$ev('self_check','room-1-floor','done');
 $r->beginTransaction();$r->exec("SELECT pg_advisory_xact_lock(hashtextextended('quality-intelligence:v1',0))");$children=[];$results=[];
 try{for($j=0;$j<2;$j++){$p=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($p))throw new RuntimeException('race process unavailable');$children[]=[$p,$pipes];fwrite($pipes[0],json_encode(['path'=>$pr.'event','token'=>$pro[0],'body'=>$race],JSON_THROW_ON_ERROR));fclose($pipes[0]);ck(trim((string)fgets($pipes[1]))==='ready','independent event replay ready');}$r->commit();foreach($children as [$p,$pipes]){$line=fgets($pipes[1]);fclose($pipes[1]);$results[]=json_decode((string)$line,true,16,JSON_THROW_ON_ERROR);ck(proc_close($p)===0,'replay process exited');}}finally{if($r->inTransaction())$r->rollBack();}
 $statuses=array_column($results,'status');sort($statuses);ck($statuses===[200,201]&&$results[0]['event_id']===$results[1]['event_id'],'concurrent replay inserts one event');
 foreach($items as $item)if($item['key']!=='safety'){if($item['key']==='room-1-waste')req($api,$ad.'event',$ev('assess',$item['key'],'na','not_present'),$o,201);else req($api,$ad.'event',$ev('assess',$item['key'],'pass'),$o,201);}
 $v=req($api,$ad.'get',$get,$o,200);ck($v['summary']['score']<100&&$v['summary']['score']>0&&$v['summary']['not_applicable']===1&&$v['summary']['answered']===count($items),'weighted score excludes justified NA');
 $firstScore=$v['summary']['score'];$due=$v['items'][0]['correction']['due_at'];ck($due>=time()+86390&&$due<=time()+86400,'24h safety correction SLA');
 req($api,$ad.'event',$ev('finalize'),$o,201);req($api,$ad.'event',$ev('publish'),$o,409);
 req($api,$pr.'event',$ev('claim','safety'),$pro[0],201);req($api,$ad.'event',$ev('verify','safety','pass'),$o,409);
 req($api,$ad.'event',$ev('reopen',null,null,'correction_review'),$o,201);
 req($api,$ad.'event',$ev('verify','safety','fail','safety'),$o,201);
 $v=req($api,$ad.'get',$get,$o,200);ck($v['items'][0]['correction']['due_at']===$due,'failed verification preserves original SLA');
 req($api,$pr.'event',$ev('claim','safety'),$pro[0],201);req($api,$ad.'event',$ev('verify','safety','pass'),$o,201);req($api,$ad.'event',$ev('finalize'),$o,201);
 $v=req($api,$ad.'get',$get,$o,200);ck($v['first_final']['score']===$firstScore&&$v['last_final']['score']===100&&$v['round']===2&&$v['items'][0]['correction']['status']==='resolved','reinspection retains initial score and verified resolution');
 ck($before===$m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn(),'quality does not modify jobs');
 req($api,'/v1/admin/jobs/'.$jobs[0].'/transition',['expected_status'=>'scheduled','status'=>'active'],$o,200);
 req($api,'/v1/admin/jobs/'.$jobs[0].'/transition',['expected_status'=>'active','status'=>'completed'],$o,200);
 req($api,$ad.'event',$ev('publish'),$o,201);$v=req($api,$cu.'get',$get,$cust[0],200);ck($v['published']===true&&$v['score']===100&&!array_intersect(['items','evidence'],array_keys($v)),'only published customer score');
 req($api,$cu.'event',$ev('feedback',null,null,null,6),$cust[0],400);req($api,$cu.'event',$ev('feedback',null,null,null,5),$cust[0],201);req($api,$cu.'event',$ev('feedback',null,null,null,4),$cust[0],409);
 $metrics=req($api,$ad.'metrics',['days'=>30],$o,200);ck($metrics['inspections']===2&&$metrics['finalized']===1&&(float)$metrics['average_score']===100.0&&$metrics['rework_count']===1&&(float)$metrics['average_rating']===5.0&&$metrics['open_corrections']===0&&$metrics['disciplinary_authorized']===false,'dashboard measured denominators and rework history');

 $third=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES (".$clients[0].",'scheduled') RETURNING id")->fetchColumn();
 $q=$m->prepare("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,now()-interval '20 minutes',now()+interval '2 hours','America/New_York')");$q->execute([$third]);
 $q=$m->prepare('INSERT INTO core.job_assignments(job_id,team_id) VALUES (?,?)');$q->execute([$third,$teams[0]]);
 $id3=req($api,$ad.'create',['job_id'=>$third,'property_id'=>$props[0],'request_key'=>uuidQ()],$o,201)['id'];
 $v=req($api,$ad.'get',['inspection_id'=>$id3],$o,200);ck($v['property_revision']===2&&count($v['items'])<count($items),'new inspection uses current Home DNA revision');
 req($api,$ad.'event',$ev('assess','safety','fail','safety',null,$id3),$o,201);
 $repeat=req($api,$ad.'metrics',['days'=>90],$o,200);ck($repeat['inspections']===3&&$repeat['recurring_property_categories']===1&&$repeat['open_corrections']===1,'recurrence counts distinct inspections at same property');
 req($api,$ad.'metrics',['days'=>7],$o,400);req($api,$ad.'metrics',['days'=>30],$staff,403);
 // Reassignment removes old professional access rather than transferring the frozen checklist.
 req($api,'/v1/admin/governance/assignments',['job_id'=>$jobs[1],'team_id'=>$teams[0],'expected_team_id'=>$teams[1]],$o,200);
 req($api,$pr.'get',['inspection_id'=>$id2],$pro[1],404);req($api,$pr.'get',['inspection_id'=>$id2],$pro[0],404);req($api,$ad.'event',$ev('assess','safety','pass',null,null,$id2),$o,409);
 $gw=getenv('HOME_DNA_GATEWAY');ck(is_string($gw)&&$gw!=='','actual gateway configured');$url='http://'.$gw.':8080';
 ck(httpQ($url,'/api'.$ad.'get',$get,$o,'https://external.invalid')[0]===403,'gateway CSRF denied');
 ck(httpQ($url,'/api'.$cu.'get',$get,$cust[0])[0]===200,'gateway customer ACL');
 $h=httpQ($url,'/api'.$ad.'evidence',$get+['evidence_id'=>$newPhoto],$o);ck($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway private no-store evidence');
 req($api,'/v1/admin/customer-portal/revoke',['account_id'=>$ca[0]['account_id']],$o,200);req($api,$cu.'get',$get,$cust[0],401);
 req($api,'/v1/admin/professional-portal/revoke',['account_id'=>$pa[0]['account_id']],$o,200);req($api,$pr.'get',$get,$pro[0],401);
 foreach(["UPDATE core.quality_events SET kind='publish'","DELETE FROM core.quality_inspections"] as $sql){try{$r->exec($sql);throw new RuntimeException('runtime mutation allowed');}catch(PDOException $e){ck($e->getCode()==='42501','append-only runtime privileges');}}
 $tables=['quality_inspections','quality_events'];$hashes=[];foreach($tables as $table)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();
 ck((int)$backup->query('SELECT count(*) FROM core.quality_inspections')->fetchColumn()===3,'backup reads quality records');
 ck(quietQ(['php',__DIR__.'/../bin/backup.php','quality-intelligence.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated quality backup');
 $adminDb=Database::connect('admin');$adminDb->exec('DROP DATABASE core_restore WITH (FORCE)');$adminDb->exec('CREATE DATABASE core_restore');$adminDb->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ck(quietQ(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/quality-intelligence.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated quality restore');
 $rest=Database::connect('admin','core_restore');foreach($tables as $table)ck($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' digest');
 unlink('/lab-backups/quality-intelligence.dump');
 echo "$n quality intelligence assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Quality intelligence failure: ".$e->getMessage()."\n");exit(1);}
