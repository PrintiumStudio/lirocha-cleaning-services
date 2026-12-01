<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Portal: $label\n";}
function req(Api $api,string $action,array $data,string $token,int $expected,string $method='POST',array $query=[],string $type='application/json'):array{
 $path=str_starts_with($action,'/')?$action:'/v1/customer-portal/'.$action;
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$data,JSON_THROW_ON_ERROR));ck($s===$expected,$action." expected $expected got $s");return $r;
}
function uuidP():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function httpP(string $url,string $path,array $data,string $token='',string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close'];if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$m=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$m['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,16,JSON_THROW_ON_ERROR),$m['wrapper_data']];
}
function quietP(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$status,$v]=$api->handle('POST','/v1/customer-portal/submit',[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$status,'id'=>$v['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ck($owner>0,'synthetic service owner');
 $o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'portal-staff@example.invalid','staff',$pw);$staff=req($api,'/v1/auth/login',['email'=>'portal-staff@example.invalid','password'=>$pw],'',200)['token'];
 $a=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic portal A') RETURNING id")->fetchColumn();$b=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic portal B') RETURNING id")->fetchColumn();
 $job=(int)$m->query("INSERT INTO core.jobs(client_id) VALUES ($a) RETURNING id")->fetchColumn();$otherJob=(int)$m->query("INSERT INTO core.jobs(client_id) VALUES ($b) RETURNING id")->fetchColumn();
 $home=['label'=>'Portal home A','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>[],'preferences'=>[]];
 $pids=[];foreach([$a,$b] as $client){$home['label']=$client===$a?'Portal home A':'Portal home B';$pids[]=req($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidP(),'profile'=>$home],$o,201)['id'];}
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();ck($policy>0,'existing synthetic policy');
 $quotes=[];foreach($pids as $pid){$in=['property_id'=>$pid,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null,'request_key'=>uuidP()];$x=req($api,'/v1/admin/smart-quote/save',$in,$o,201);ck($x['result']['decision']==='eligible_for_review','eligible quote fixture');$quotes[]=$x['id'];}
 $admin='/v1/admin/customer-portal/';$page=['after_id'=>0,'limit'=>25];
 req($api,$admin.'issue',['client_id'=>$a],$staff,403);req($api,$admin.'issue',['client_id'=>$a],'',401);
 $aa=req($api,$admin.'issue',['client_id'=>$a],$o,201);$bb=req($api,$admin.'issue',['client_id'=>$b],$o,201);req($api,$admin.'issue',['client_id'=>$a],$o,409);
 ck(strlen($aa['credential'])===64&&$aa['credential']!==$bb['credential'],'distinct random credentials');
 $ta=req($api,'login',['credential'=>$aa['credential']],'',200)['token'];$tb=req($api,'login',['credential'=>$bb['credential']],'',200)['token'];
 req($api,'login',['credential'=>str_repeat('0',64)],'',401);req($api,'login',['credential'=>$o],'',401);req($api,'me',[],$o,401);req($api,'/v1/me',[],$ta,401,'GET');req($api,$admin.'issue',['client_id'=>$b],$ta,401);
 ck(req($api,'me',[],$ta,200)['client_id']===$a,'explicit identity binding');
 ck(req($api,'properties',$page,$ta,200)['items']===[['id'=>$pids[0],'revision'=>1,'label'=>'Portal home A']],'only own property');
 ck(req($api,'properties',$page,$tb,200)['items'][0]['id']===$pids[1],'second account only own property');
 req($api,'properties',$page+['client_id'=>$b],$ta,400);req($api,'properties',['after_id'=>0,'limit'=>26],$ta,400);req($api,'properties',$page,$ta,405,'GET');req($api,'properties',$page,$ta,400,'POST',['client_id'=>$b]);req($api,'properties',$page,$ta,415,'POST',[],'text/plain');
 ck(req($api,'quotes',$page,$ta,200)['items']===[],'draft quote hidden');
 req($api,$admin.'publish',['client_id'=>$a,'quote_id'=>$quotes[1]],$o,404);
 req($api,$admin.'publish',['client_id'=>$a,'quote_id'=>$quotes[0]],$o,201);req($api,$admin.'publish',['client_id'=>$b,'quote_id'=>$quotes[1]],$o,201);req($api,$admin.'publish',['client_id'=>$a,'quote_id'=>$quotes[0]],$o,200);
 $x=req($api,'quotes',$page,$ta,200)['items'];ck(count($x)===1&&$x[0]['id']===$quotes[0]&&$x[0]['currency']==='USD'&&$x[0]['total_cents']>0&&$x[0]['current']===true,'only published own quote');
 ck(array_keys($x[0])===['id','property_id','service','frequency','total_cents','currency','published_at','current','approval_requested'],'strict safe price projection');
 ck(req($api,'services',$page,$ta,200)['items'][0]['id']===$job,'only own service');
 $before=$m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn();
 $base=['kind'=>'quote_approval','target_id'=>$quotes[1],'label'=>null,'desired_date'=>null,'request_key'=>uuidP()];
 req($api,'submit',$base,$ta,404);$base['target_id']=$quotes[0];
 $date=(new DateTimeImmutable('today',new DateTimeZone('America/New_York')))->modify('+7 days')->format('Y-m-d');
 $book=array_replace($base,['kind'=>'booking','desired_date'=>$date,'request_key'=>uuidP()]);req($api,'submit',$book,$ta,409);
 $saved=req($api,'submit',$base,$ta,201);ck($saved['status']==='pending_review'&&$saved['booking_authorized']===false,'approval is pending only');ck(req($api,'submit',$base,$ta,200)===$saved,'same key replay idempotent');req($api,'submit',array_replace($base,['request_key'=>uuidP()]),$ta,409);
 req($api,'submit',$book,$ta,201);req($api,'submit',array_replace($book,['desired_date'=>'2020-01-01','request_key'=>uuidP()]),$ta,400);
 $cancel=['kind'=>'cancellation','target_id'=>$otherJob,'label'=>null,'desired_date'=>null,'request_key'=>uuidP()];req($api,'submit',$cancel,$ta,404);$cancel['target_id']=$job;req($api,'submit',$cancel,$ta,201);
 $prop=['kind'=>'property','target_id'=>null,'label'=>'Vacation home','desired_date'=>null,'request_key'=>uuidP()];req($api,'submit',array_replace($prop,['label'=>'<script>alert(1)</script>']),$ta,400);req($api,'submit',array_replace($prop,['label'=>"Home 1234"]),$ta,400);req($api,'submit',$prop,$ta,201);
 ck(count(req($api,'requests',$page,$ta,200)['items'])===4,'four own pending requests');ck(req($api,'requests',$page,$tb,200)['items']===[],'cross client requests hidden');ck(count(req($api,$admin.'requests',['client_id'=>$a]+$page,$o,200)['items'])===4,'owner review queue');
 ck($m->query("SELECT md5(string_agg(to_jsonb(j)::text,',' ORDER BY id)) FROM core.jobs j")->fetchColumn()===$before,'legacy jobs byte-equivalent');ck((int)$m->query("SELECT count(*) FROM core.home_properties WHERE client_id=$a")->fetchColumn()===1,'property registration is request only');
 ck((int)$backup->query('SELECT count(*) FROM core.portal_requests')->fetchColumn()>=4,'backup can read new tables');
 // Two independent PostgreSQL connections replay the same UUID while a third holds the portal lock.
 $race=array_replace($prop,['label'=>'Concurrent home','request_key'=>uuidP()]);
 $r->beginTransaction();$r->exec("SELECT pg_advisory_xact_lock(hashtextextended('customer-portal:v1',0))");
 $children=[];$result=[];
 try{
  for($i=0;$i<2;$i++){
   $p=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
   if(!is_resource($p))throw new RuntimeException('race process unavailable');
   $children[]=[$p,$pipes];fwrite($pipes[0],json_encode(['token'=>$ta,'body'=>$race],JSON_THROW_ON_ERROR));fclose($pipes[0]);
   ck(trim((string)fgets($pipes[1]))==='ready','independent request ready');
  }
  $r->commit();
  foreach($children as [$p,$pipes]){$line=fgets($pipes[1]);fclose($pipes[1]);$result[]=json_decode((string)$line,true,16,JSON_THROW_ON_ERROR);ck(proc_close($p)===0,'race process exited');}
 }finally{if($r->inTransaction())$r->rollBack();}
 $statuses=array_column($result,'status');sort($statuses);ck($statuses===[200,201]&&$result[0]['id']===$result[1]['id'],'concurrent replay exactly one request');
 ck((int)$m->query("SELECT count(*) FROM core.portal_requests WHERE client_id=$a")->fetchColumn()===5,'concurrent request inserted once');
 req($api,'submit',array_replace($race,['label'=>'Different home']),$ta,409);
 req($api,'submit',array_replace($cancel,['target_id'=>"1 OR 1=1",'request_key'=>uuidP()]),$ta,400);
 foreach(["UPDATE core.portal_requests SET label='Changed'","DELETE FROM core.portal_accounts","UPDATE core.portal_publications SET client_id=$b"] as $sql){try{$r->exec($sql);throw new RuntimeException('runtime mutation allowed');}catch(PDOException $e){ck($e->getCode()==='42501','runtime immutable privilege');}}
 $ta2=req($api,'login',['credential'=>$aa['credential']],'',200)['token'];req($api,'me',[],$ta,401);req($api,'me',[],$ta2,200);
 $gw=getenv('HOME_DNA_GATEWAY');ck(is_string($gw)&&$gw!=='','actual private gateway configured');$url='http://'.$gw.':8080';$path='/api/v1/customer-portal/';
 ck(httpP($url,$path.'me',[],$ta2,'https://external.invalid')[0]===403,'gateway rejects CSRF origin');
 ck(httpP($url,$path.'me',[],$ta2)[0]===200,'actual customer gateway');ck(httpP($url,$path.'me',[],$o)[0]===401,'actual gateway role separation');
 $hr=httpP($url,$path.'login',['credential'=>$bb['credential']]);ck($hr[0]===200&&in_array('Cache-Control: no-store',$hr[2],true),'actual login no-store');
 req($api,'logout',[],$ta2,200);req($api,'me',[],$ta2,401);
 req($api,$admin.'revoke',['account_id'=>$bb['account_id']],$o,200);req($api,'me',[],$hr[1]['token'],401);req($api,'login',['credential'=>$bb['credential']],'',401);
 $new=req($api,$admin.'issue',['client_id'=>$b],$o,201);ck($new['account_id']!==$bb['account_id'],'reissue new identity');
 $t=req($api,'login',['credential'=>$new['credential']],'',200)['token'];$m->exec("UPDATE core.portal_sessions SET expires_at=now()-interval '1 second' WHERE account_id=".(int)$new['account_id']);req($api,'me',[],$t,401);
 // Verify populated customer tables through actual pg_dump and pg_restore, not a mock.
 $tables=['portal_accounts'=>'id','portal_revocations'=>'account_id','portal_sessions'=>'id','portal_publications'=>'quote_id','portal_requests'=>'id'];$hashes=[];
 foreach($tables as $t=>$order)$hashes[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$t x")->fetchColumn();
 ck(quietP(['php',__DIR__.'/../bin/backup.php','customer-portal.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'backup populated portal');
 $adminDb=Database::connect('admin');$adminDb->exec('DROP DATABASE core_restore WITH (FORCE)');$adminDb->exec('CREATE DATABASE core_restore');$adminDb->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ck(quietP(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/customer-portal.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'restore populated portal');
 $rest=Database::connect('admin','core_restore');foreach($tables as $t=>$order)ck($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$t x")->fetchColumn()===$hashes[$t],'restored '.$t.' digest');
 ck((int)$rest->query("SELECT count(*) FROM pg_indexes WHERE schemaname='core' AND indexname='portal_once_target'")->fetchColumn()===1,'restored duplicate target constraint');
 unlink('/lab-backups/customer-portal.dump');
 echo "$n customer portal assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Customer portal failure: ".$e->getMessage()."\n");exit(1);}
