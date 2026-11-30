<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
use LiRocha\Core\Api;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
$n=0;
function ok(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS admin ".$label."\n";}
function denied(callable $fn,string $label):void{try{$fn();}catch(Throwable){ok(true,$label);return;}ok(false,$label);}
function req(Api $api,string $method,string $path,array $data=[],string $token='',array $query=[]):array{
 return $api->handle($method,$path,$query,$token?'Bearer '.$token:'','application/json',json_encode((object)$data,JSON_THROW_ON_ERROR));
}
function expectCode(Api $api,string $method,string $path,array $data,string $token,int $code,string $label):array{
 [$actual,$r]=req($api,$method,$path,$data,$token);ok($actual===$code,$label." expected $code actual $actual");return $r;
}
function execQuiet(array $cmd,array $env):int{
 $p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);
 return is_resource($p)?proc_close($p):1;
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$a=Database::connect('admin');$api=new Api($r);$tokens=[];$pw=bin2hex(random_bytes(24));
 foreach(['owner','staff','viewer'] as $role){$email='ops-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=expectCode($api,'POST','/v1/auth/login',['email'=>$email,'password'=>$pw],'',200,$role.' login')['token'];}
 $o=$tokens['owner'];$s=$tokens['staff'];$v=$tokens['viewer'];$root='/v1/admin';
 $lead=['name'=>"Synthetic <b>O'Reilly</b>",'email'=>'ops@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning','message'=>'Synthetic only'];
 $makeLead=fn()=>expectCode($api,'POST','/v1/leads',$lead,$s,201,'new lead')['id'];
 $id=$makeLead();$room=(object)['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0];
 $input=['lead_id'=>$id,'version'=>1,'rooms'=>[$room],'service'=>'residential','frequency'=>'onetime','city'=>'Manchester','estimated_price'=>120];
 $trans=['expected_status'=>'new','status'=>'contacted'];$convert=['expected_status'=>'contacted'];
 foreach(['leads/'.$id.'/transition'=>$trans,'leads/'.$id.'/convert'=>$convert,'estimates'=>$input,'estimates/1/transition'=>['expected_status'=>'draft','status'=>'requested'],'jobs'=>['estimate_id'=>1],'jobs/1/schedule'=>['expected_status'=>'pending','starts_at'=>'2027-01-10T09:00:00-05:00','ends_at'=>'2027-01-10T10:00:00-05:00','timezone'=>'America/New_York'],'jobs/1/transition'=>['expected_status'=>'pending','status'=>'cancelled']] as $p=>$body)expectCode($api,'POST',$root.'/'.$p,$body,$v,403,'viewer denied '.$p);
 expectCode($api,'GET',$root.'/overview',[],'',401,'anonymous overview denied');
 expectCode($api,'GET',$root.'/audit',[],$s,403,'staff audit denied');
 expectCode($api,'GET',$root.'/audit',[],$v,403,'viewer audit denied');
 expectCode($api,'POST',$root.'/leads/'.$id.'/convert',$convert,$o,409,'conversion before contact denied');
 expectCode($api,'POST',$root.'/leads/'.$id.'/transition',$trans+['extra'=>1],$s,400,'unknown field denied');
 expectCode($api,'POST',$root.'/leads/'.$id.'/transition',$trans,$s,200,'contact lead');
 expectCode($api,'POST',$root.'/leads/'.$id.'/transition',$trans,$s,409,'stale transition denied');
 // Existing initial tests seeded a synthetic draft v1 and published v2;
 // prove mismatch, then replace the lab-only draft before publishing real v1.
 expectCode($api,'POST',$root.'/estimates',$input,$o,409,'missing canonical published price');
 $raw=file_get_contents(__DIR__.'/../estimator-config.json');
 $m->exec("DELETE FROM core.pricing_versions WHERE version=1 AND status='draft'");
 $q=$m->prepare("INSERT INTO core.pricing_versions(version,config_json,checksum,status,published_at) VALUES (1,?,?, 'published',now()) RETURNING id");
 $q->execute([$raw,hash('sha256',$raw)]);$pid=(int)$q->fetchColumn();
 expectCode($api,'POST',$root.'/estimates',array_replace($input,['estimated_price'=>1]),$o,400,'tampered price denied');
 expectCode($api,'POST',$root.'/estimates',array_replace($input,['city'=>'Nashua']),$o,409,'lead city mismatch');
 expectCode($api,'POST',$root.'/estimates',array_replace($input,['rooms'=>[]]),$o,400,'empty rooms');
 $saved=expectCode($api,'POST',$root.'/estimates',$input,$s,201,'save estimate before conversion');$eid=$saved['id'];
 $e=expectCode($api,'GET',$root.'/estimates/'.$eid,[],$v,200,'viewer saved estimate');
 ok((int)$e['total_cents']===12000&&(float)$e['labor_minutes']===25.0&&count($e['rooms'])===1&&(int)$e['pricing_version_id']===$pid,'persisted cents/minutes/room/version');
 $converted=expectCode($api,'POST',$root.'/leads/'.$id.'/convert',$convert,$s,201,'atomic lead conversion');$cid=$converted['client_id'];
 expectCode($api,'POST',$root.'/leads/'.$id.'/convert',$convert,$s,409,'duplicate conversion denied');
 $c=expectCode($api,'GET',$root.'/clients/'.$cid,[],$v,200,'client read');ok($c['name']===$lead['name'],'client original text preserved');
 expectCode($api,'POST',$root.'/jobs',['estimate_id'=>$eid],$s,409,'draft cannot create job');
 $accept=function(int $eid)use($api,$root,$s){expectCode($api,'POST',$root.'/estimates/'.$eid.'/transition',['expected_status'=>'draft','status'=>'requested'],$s,200,'request estimate');expectCode($api,'POST',$root.'/estimates/'.$eid.'/transition',['expected_status'=>'requested','status'=>'accepted'],$s,200,'manual lab acceptance');};
 $accept($eid);$j=expectCode($api,'POST',$root.'/jobs',['estimate_id'=>$eid],$s,201,'job from accepted converted estimate')['id'];
 expectCode($api,'POST',$root.'/jobs',['estimate_id'=>$eid],$s,409,'duplicate job denied');
 $e=expectCode($api,'GET',$root.'/estimates/'.$eid,[],$v,200,'estimate linked');ok((int)$e['client_id']===$cid,'client linkage once');
 $when=['expected_status'=>'pending','starts_at'=>'2027-01-10T09:00:00-05:00','ends_at'=>'2027-01-10T10:00:00-05:00','timezone'=>'America/New_York'];
 expectCode($api,'POST',$root.'/jobs/'.$j.'/schedule',array_replace($when,['starts_at'=>'2027-03-14T02:30:00-05:00','ends_at'=>'2027-03-14T04:00:00-04:00']),$s,400,'DST gap denied');
 expectCode($api,'POST',$root.'/jobs/'.$j.'/schedule',$when,$s,200,'schedule job');
 $e2=expectCode($api,'POST',$root.'/estimates',$input,$s,201,'second estimate')['id'];$accept($e2);
 $j2=expectCode($api,'POST',$root.'/jobs',['estimate_id'=>$e2],$s,201,'second job')['id'];
 expectCode($api,'POST',$root.'/jobs/'.$j2.'/schedule',$when,$s,409,'overlap denied');
 $jrow=expectCode($api,'GET',$root.'/jobs/'.$j2,[],$v,200,'job state after conflict');ok($jrow['status']==='pending'&&$jrow['schedule']===null,'conflict rollback');
 // Independent connection holds the schedule lock; API must fail bounded.
 $other=Database::connect();$other->beginTransaction();$other->exec('SELECT pg_advisory_xact_lock(881208)');
 try{expectCode($api,'POST',$root.'/jobs/'.$j2.'/schedule',$when,$s,503,'concurrent scheduling lock bounded');}finally{$other->rollBack();}
 expectCode($api,'POST',$root.'/jobs/'.$j.'/transition',['expected_status'=>'scheduled','status'=>'active'],$s,200,'activate job');
 expectCode($api,'POST',$root.'/jobs/'.$j.'/transition',['expected_status'=>'active','status'=>'completed'],$s,200,'complete job');
 expectCode($api,'POST',$root.'/jobs/'.$j.'/transition',['expected_status'=>'completed','status'=>'active'],$s,409,'terminal job cannot reopen');
 expectCode($api,'POST',$root.'/jobs/'.$j2.'/schedule',array_replace($when,['starts_at'=>'2027-01-10T10:00:00-05:00','ends_at'=>'2027-01-10T11:00:00-05:00']),$s,200,'adjacent allowed');
 // Preserve all nonempty canonical vectors in actual saved records.
 $vectors=json_decode(file_get_contents(__DIR__.'/estimator-vectors.json'),false,32,JSON_THROW_ON_ERROR);
 $map=['residential'=>'Residential Cleaning','deep'=>'Deep Cleaning','move'=>'Move In / Move Out','commercial'=>'Commercial Cleaning'];
 foreach($vectors as $vector){
  $i=(array)$vector->input;if(!count($i['rooms']))continue;
  $l=expectCode($api,'POST','/v1/leads',array_replace($lead,['city'=>$i['city'],'service'=>$map[$i['service']]]),$s,201,'vector lead')['id'];
  $saved=expectCode($api,'POST',$root.'/estimates',$i+['lead_id'=>$l,'version'=>1,'estimated_price'=>$vector->expected->price],$s,201,'vector '.$vector->name);
  $detail=expectCode($api,'GET',$root.'/estimates/'.$saved['id'],[],$v,200,'vector read');
  ok((int)$detail['total_cents']===$vector->expected->price*100&&$saved['time']===$vector->expected->time&&abs((float)$detail['labor_minutes']-$vector->expected->laborMin)<0.000000001&&count($detail['rooms'])===count($i['rooms']),'vector persistence '.$vector->name);
 }
 $overview=expectCode($api,'GET',$root.'/overview',[],$v,200,'aggregate overview');ok($overview['clients']>=1&&$overview['jobs']['completed']>=1,'actual aggregates');
 $audit=expectCode($api,'GET',$root.'/audit',[],$o,200,'owner audit list');ok(!str_contains(json_encode($audit),$lead['email'])&&!str_contains(json_encode($audit),$pw)&&!str_contains(json_encode($audit),'safe_metadata'),'safe audit projection');
 foreach(['clients','estimates','jobs','schedules'] as $table){expectCode($api,'GET',$root.'/'.$table,[],$v,200,'viewer list '.$table);denied(fn()=>$r->exec('DELETE FROM core.'.$table),'no runtime delete '.$table);}
 denied(fn()=>$r->exec("UPDATE core.audit_events SET outcome='success'"),'audit immutable to runtime');
 denied(fn()=>$r->exec('CREATE TABLE core.forbidden_ops(id int)'),'no runtime DDL');
 denied(fn()=>$r->exec("UPDATE core.pricing_versions SET status='draft'"),'no runtime price update');
 denied(fn()=>$r->query('SELECT safe_metadata FROM core.audit_events'),'no raw audit metadata');
 $tables=['leads','clients','estimates','estimate_rooms','jobs','schedules'];$hashes=[];
 foreach($tables as $table)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];
 ok(execQuiet(['php',__DIR__.'/../bin/backup.php','admin-ops.dump'],$env)===0,'ops backup');
 // Existing legacy tests already used core_restore; replace only this disposable test DB.
 $a->exec('DROP DATABASE core_restore WITH (FORCE)');$a->exec('CREATE DATABASE core_restore');$a->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 $restoreEnv=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 ok(execQuiet(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/admin-ops.dump'],$restoreEnv)===0,'ops fresh restore');
 $rest=Database::connect('admin','core_restore');
 foreach($tables as $table)ok($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' hash');
 unlink('/lab-backups/admin-ops.dump');echo "Admin operations: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,"Admin operations failed after $n assertions: ".$e->getMessage()."\n");exit(1);}
