<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
const ROOT='/v1/admin/home-dna/';
$n=0;
function checkD(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Home DNA: $label\n";}
function reqD(Api $api,string $action,array $body,string $token,int $expected,string $method='POST',string $type='application/json',array $query=[]):array{
 [$s,$r]=$api->handle($method,ROOT.$action,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$body,JSON_THROW_ON_ERROR));checkD($s===$expected,$action." expected $expected got $s");return $r;
}
function rejectD(callable $f,string $state,string $label):void{try{$f();}catch(PDOException $e){checkD($e->getCode()===$state,$label);return;}throw new RuntimeException($label.' unexpectedly succeeded');}
function quietD(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function profileD(string $name='Main Home'):array{return ['label'=>$name,'sqft'=>1600,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood','glass'],'delicate'=>true,'heavy'=>false],['key'=>2,'type'=>'bath','size'=>'S','sqft'=>70,'floor'=>'tile','surfaces'=>['ceramic'],'delicate'=>false,'heavy'=>false]],'pets'=>['cat'],'restrictions'=>['no_bleach'],'preferences'=>['shoes_off']];}
function uuidD():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function httpD(string $url,string $method='GET',?array $body=null,string $token='',?string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Connection: close'];if($origin!==null)$headers[]='Origin: '.$origin;if($body!==null)$headers[]='Content-Type: application/json';if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body===null?'':json_encode((object)$body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>12]]);
 $f=@fopen($url,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f,1048577);fclose($f);
 if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$m)||!is_string($raw)||strlen($raw)>1048576)throw new RuntimeException('Bad gateway response');
 return [(int)$m[1],$raw,$meta['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$s,$r]=$api->handle('POST',ROOT.'revise',[],'Bearer '.$a['token'],'application/json',json_encode((object)$a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$s,'revision'=>$r['revision']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$admin=Database::connect('admin');$backup=Database::connect('backup');$api=new Api($r);$pw=bin2hex(random_bytes(24));$tokens=[];$ids=[];
 foreach(['owner','owner','staff','staff','viewer'] as $i=>$role){
  $email="dna-$i@example.invalid";Auth::bootstrap($m,$email,$role,$pw);[$c,$a]=$api->handle('POST','/v1/auth/login',[],'','application/json',json_encode(['email'=>$email,'password'=>$pw]));checkD($c===200,'login '.$role);$tokens[]=$a['token'];$q=$m->prepare('SELECT id FROM core.users WHERE email=?');$q->execute([$email]);$ids[]=(int)$q->fetchColumn();
 }
 [$o,$other,$s,$stranger,$v]=$tokens;[$oid,$otherid,$sid,$stid,$vid]=$ids;
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Home DNA synthetic client') RETURNING id")->fetchColumn();
 $client2=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Home DNA second client') RETURNING id")->fetchColumn();
 $body=['client_id'=>$client,'request_key'=>uuidD(),'profile'=>profileD()];$list=['client_id'=>$client,'after_id'=>0,'limit'=>25];
 reqD($api,'create',$body,'',401);reqD($api,'create',$body,$v,403);reqD($api,'create',$body,$s,403);
 reqD($api,'create',$body,$o,405,'GET');reqD($api,'create',$body,$o,415,'POST','text/plain');reqD($api,'create',$body,$o,400,'POST','application/json',['bad'=>'1']);
 reqD($api,'create',array_replace($body,['client_id'=>9007199254740991]),$o,404);
 reqD($api,'create',array_replace($body,['request_key'=>'not-a-uuid']),$o,400);
 $bad=profileD();$bad['access_code']='1234';reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD('<script>');reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD('Door 1234');reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['sqft']=100;reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['rooms'][1]['key']=1;reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['rooms'][0]['floor']='unknown';reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['rooms'][0]['heavy']='false';reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['preferences']=['shoes_off','shoes_off'];reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $bad=profileD();$bad['rooms']=[];reqD($api,'create',array_replace($body,['profile'=>$bad]),$o,400);
 $a=reqD($api,'create',$body,$o,201);$id=$a['id'];checkD($a['revision']===1,'initial revision');
 reqD($api,'create',$body,$o,409);
 $b=reqD($api,'create',['client_id'=>$client,'request_key'=>uuidD(),'profile'=>profileD('Second Home')],$o,201)['id'];
 $c=reqD($api,'create',['client_id'=>$client2,'request_key'=>uuidD(),'profile'=>profileD('Other Property')],$o,201)['id'];
 $d=reqD($api,'create',['client_id'=>$client,'request_key'=>uuidD(),'profile'=>profileD('Other Owner')],$other,201)['id'];
 $p=reqD($api,'list',array_replace($list,['limit'=>1]),$o,200);checkD(count($p['items'])===1&&$p['items'][0]['id']===$id&&$p['next_after_id']===$id,'owner scoped first page');
 $p=reqD($api,'list',array_replace($list,['after_id'=>$id,'limit'=>1]),$o,200);checkD(count($p['items'])===1&&$p['items'][0]['id']===$b&&$p['next_after_id']===null,'owner scoped next page');
 checkD(reqD($api,'list',$list,$other,200)['items'][0]['id']===$d,'second owner distinct namespace');
 checkD(reqD($api,'list',$list,$s,200)['items']===[],'staff unassigned list empty');
 reqD($api,'list',$list,$v,403);reqD($api,'list',array_replace($list,['limit'=>26]),$o,400);
 reqD($api,'get',['id'=>$id],$other,404);reqD($api,'get',['id'=>$id],$s,404);reqD($api,'get',['id'=>$id],$v,403);
 $hist=['id'=>$id,'before_revision'=>1000001,'limit'=>10];reqD($api,'history',$hist,$other,404);
 $grant=['id'=>$id,'staff_id'=>$sid,'expected_revision'=>0,'allowed'=>true];
 reqD($api,'access',$grant,$s,403);reqD($api,'access',$grant,$other,404);reqD($api,'access',array_replace($grant,['staff_id'=>$vid]),$o,404);
 reqD($api,'access',array_replace($grant,['staff_id'=>$otherid]),$o,404);
 $state=['id'=>$id,'staff_id'=>$sid];$a=reqD($api,'access-state',$state,$o,200);checkD($a['revision']===0&&$a['allowed']===false,'initial ACL state');
 reqD($api,'access-state',$state,$s,403);reqD($api,'access-state',$state,$other,404);
 checkD(reqD($api,'access',$grant,$o,200)['revision']===1,'initial grant');
 reqD($api,'access',$grant,$o,409);
 $a=reqD($api,'access-state',$state,$o,200);checkD($a['revision']===1&&$a['allowed']===true,'granted ACL state');
 checkD(reqD($api,'list',$list,$s,200)['items'][0]['id']===$id,'staff only granted property');
 reqD($api,'get',['id'=>$b],$s,404);reqD($api,'get',['id'=>$id],$stranger,404);
 $old=reqD($api,'get',['id'=>$id],$s,200);checkD($old['profile']['label']==='Main Home'&&$old['revision']===1,'canonical profile roundtrip');
 $update=['id'=>$id,'expected_revision'=>1,'profile'=>profileD('Revised Home')];
 reqD($api,'revise',$update,$other,404);reqD($api,'revise',$update,$v,403);
 checkD(reqD($api,'revise',$update,$s,200)['revision']===2,'staff revision');reqD($api,'revise',$update,$o,409);
 $h=reqD($api,'history',array_replace($hist,['limit'=>1]),$o,200);checkD($h['items'][0]['revision']===2&&$h['next_before_revision']===2,'history pagination');
 $h=reqD($api,'history',array_replace($hist,['before_revision'=>2]),$s,200);checkD($h['items'][0]['profile']['label']==='Main Home'&&$h['items'][0]['revision']===1,'prior immutable snapshot');
 $revoke=array_replace($grant,['expected_revision'=>1,'allowed'=>false]);checkD(reqD($api,'access',$revoke,$o,200)['revision']===2,'revoke');
 reqD($api,'get',['id'=>$id],$s,404);reqD($api,'history',$hist,$s,404);reqD($api,'revise',array_replace($update,['expected_revision'=>2]),$s,404);
 checkD(reqD($api,'list',$list,$s,200)['items']===[],'revocation reflected in list');
 checkD(reqD($api,'access',array_replace($grant,['expected_revision'=>2]),$o,200)['revision']===3,'regrant');
 $m->exec('UPDATE core.users SET active=false WHERE id='.$sid);reqD($api,'get',['id'=>$id],$s,401);
 reqD($api,'access',array_replace($grant,['expected_revision'=>3]),$o,404);
 reqD($api,'access',array_replace($revoke,['expected_revision'=>3]),$o,200);
 // Two independent processes contend for the same expected revision.
 $m->beginTransaction();$q=$m->prepare("SELECT pg_advisory_xact_lock(hashtextextended(?,0))");$q->execute(['home-dna:'.$id]);$children=[];
 try{
  foreach(['Race Alpha','Race Beta'] as $label){
   $p=proc_open([PHP_BINARY,__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
   if(!is_resource($p))throw new RuntimeException('Race process unavailable');
   $children[]=[$p,$pipes[1]];fwrite($pipes[0],json_encode(['token'=>$o,'body'=>['id'=>$id,'expected_revision'=>2,'profile'=>profileD($label)]],JSON_THROW_ON_ERROR));fclose($pipes[0]);stream_set_timeout($pipes[1],5);
  }
  foreach($children as [$p,$out])checkD(fgets($out)==="ready\n",'independent contender ready');
 }finally{if($m->inTransaction())$m->commit();}
 $statuses=[];foreach($children as [$p,$out]){$result=json_decode((string)fgets($out),true,16,JSON_THROW_ON_ERROR);fclose($out);checkD(proc_close($p)===0,'contender exited');$statuses[]=$result['status'];}sort($statuses);checkD($statuses===[200,409],'exactly one concurrent revision committed');
 checkD((int)$m->query('SELECT count(*) FROM core.home_revisions WHERE property_id='.$id)->fetchColumn()===3,'no orphan or duplicate revision');
 foreach(['home_properties','home_revisions','home_access_events'] as $table){
  rejectD(fn()=>$r->exec('DELETE FROM core.'.$table),'42501','runtime cannot delete '.$table);
  rejectD(fn()=>$backup->exec('DELETE FROM core.'.$table),'42501','backup cannot delete '.$table);
 }
 rejectD(fn()=>$r->exec('UPDATE core.home_revisions SET profile=profile'),'42501','runtime cannot overwrite history');
 rejectD(fn()=>$m->exec('UPDATE core.home_revisions SET profile=profile'),'P0001','immutable trigger blocks privileged overwrite');
 rejectD(fn()=>$m->exec('DELETE FROM core.home_access_events'),'P0001','immutable trigger blocks privileged delete');
 rejectD(fn()=>$r->exec('UPDATE core.home_properties SET client_id='.$client2),'42501','identity cannot be moved');
 rejectD(fn()=>$r->exec("INSERT INTO core.home_revisions(property_id,revision,author_id,profile) VALUES (9007199254740991,1,$oid,'{}')"),'23503','property foreign key');
 checkD((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='home_dna' AND safe_metadata<>'{}'::jsonb")->fetchColumn()===0,'no profile or secret in audit metadata');
 checkD((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='home_dna' AND action='home_revise' AND outcome='success' AND entity_id=".$id)->fetchColumn()===2,'success audit atomic with both committed revisions');
 $gateway=getenv('HOME_DNA_GATEWAY');if(!is_string($gateway)||!preg_match('/^lirocha-core-lab-[a-f0-9]{12}-home-dna$/D',$gateway))throw new RuntimeException('Missing isolated gateway');
 $url='http://'.$gateway.':8080';
 for($i=0;$i<20;$i++){try{if(httpD($url.'/home-dna')[0]===200)break;}catch(Throwable){}usleep(250000);}
 [$status,$html,$headers]=httpD($url.'/home-dna');checkD($status===200&&str_contains($html,'Property profiles')&&str_contains($html,'/home-dna.js'),'actual private HTML');
 checkD((bool)array_filter($headers,fn($x)=>str_starts_with(strtolower($x),'content-security-policy:')),'existing CSP retained');
 [$status,$script]=httpD($url.'/home-dna.js');checkD($status===200&&str_contains($script,'home-dna/')&&!str_contains($script,'localStorage'),'actual private script without persistent token');
 checkD(httpD($url.'/api'.ROOT.'get','POST',['id'=>$id])[0]===401,'gateway anonymous denied');
 checkD(httpD($url.'/api'.ROOT.'get','POST',['id'=>$id],$o,'https://example.invalid')[0]===403,'gateway foreign origin denied');
 checkD(httpD($url.'/api'.ROOT.'get','POST',['id'=>$id],$o,null)[0]===403,'gateway missing origin denied');
 [$status,$raw]=httpD($url.'/api'.ROOT.'get','POST',['id'=>$id],$o);checkD($status===200&&json_decode($raw,true)['revision']===3,'gateway real owner reads current revision');
 checkD(httpD($url.'/api'.ROOT.'get','POST',['id'=>$id],$other)[0]===404,'gateway object authorization');
 checkD(httpD($url.'/api'.ROOT.'unknown','POST',[],$o)[0]===404,'gateway exact allowlist');
 checkD(httpD($url.'/api'.ROOT.'get','GET',null,$o)[0]===405,'gateway method denied');
 // Fresh synthetic logical restore: ordered row digests, constraints and triggers.
 $tables=['home_properties'=>'id','home_revisions'=>'property_id,revision','home_access_events'=>'property_id,staff_id,revision'];
 $hashes=[];foreach($tables as $table=>$order)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn();
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];checkD(quietD(['php',__DIR__.'/../bin/backup.php','home-dna.dump'],$env)===0,'synthetic backup including Home DNA');
 $admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 checkD(quietD(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/home-dna.dump'],$env)===0,'fresh restore');
 $rest=Database::connect('admin','core_restore');
 foreach($tables as $table=>$order)checkD($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' digest');
 rejectD(fn()=>$rest->exec('UPDATE core.home_revisions SET profile=profile'),'P0001','restored immutability trigger');
 rejectD(fn()=>$rest->exec("INSERT INTO core.home_revisions(property_id,revision,author_id,profile) VALUES (9007199254740991,1,$oid,'{}')"),'23503','restored foreign key');
 checkD((int)$rest->query("SELECT count(*) FROM pg_indexes WHERE schemaname='core' AND indexname='home_access_staff'")->fetchColumn()===1,'restored access index');
 unlink('/lab-backups/home-dna.dump');echo "Home DNA: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,'Home DNA failure: '.$e->getMessage()."\n");exit(1);}
