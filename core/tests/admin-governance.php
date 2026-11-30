<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
use LiRocha\Core\Api;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
$n=0;
function ok(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS governance ".$label."\n";}
function denied(callable $fn,string $label):void{try{$fn();}catch(Throwable){ok(true,$label);return;}ok(false,$label);}
function req(Api $api,string $method,string $path,array $data=[],string $token='',array $query=[]):array{
 return $api->handle($method,$path,$query,$token?'Bearer '.$token:'','application/json',json_encode((object)$data,JSON_THROW_ON_ERROR));
}
function code(Api $api,string $method,string $path,array $data,string $token,int $expected,string $label):array{
 [$actual,$r]=req($api,$method,$path,$data,$token);ok($actual===$expected,$label." expected $expected actual $actual");return $r;
}
function quiet(array $cmd,array $env):int{
 $p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$a=Database::connect('admin');$api=new Api($r);$tokens=[];$pw=bin2hex(random_bytes(24));
 foreach(['owner','staff','viewer'] as $role){$email='gov-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=code($api,'POST','/v1/auth/login',['email'=>$email,'password'=>$pw],'',200,$role.' login')['token'];}
 $o=$tokens['owner'];$s=$tokens['staff'];$v=$tokens['viewer'];$g='/v1/admin/governance';
 $job=$m->query("SELECT j.id,j.estimate_id,j.client_id FROM core.jobs j WHERE j.status='scheduled' ORDER BY j.id LIMIT 1")->fetch();ok(is_array($job),'existing synthetic scheduled job');
 $jid=(int)$job['id'];$eid=(int)$job['estimate_id'];$cid=(int)$job['client_id'];
 $bill=['estimate_id'=>$eid];$team=['display_name'=>'Lab Crew A','work_role'=>'Cleaner'];$content=['slot'=>'about','title'=>'Lab preview','body'=>'Synthetic company description.'];
 $consent=['client_id'=>$cid,'channel'=>'email','decision'=>'opt_in','reason'=>'Synthetic opt in'];$notice=['client_id'=>$cid,'channel'=>'email','body'=>'Synthetic reminder draft.'];
 $ownerMutations=['billing'=>$bill,'billing/1/transition'=>['expected_status'=>'draft','status'=>'recorded','reason'=>'Synthetic record'],'team'=>$team,'team/1/update'=>['expected_active'=>true,'active'=>false]+$team,'content'=>$content,'content/1/discard'=>['expected_status'=>'draft']];
 foreach($ownerMutations as $path=>$body)foreach([$s,$v] as $token)code($api,'POST',$g.'/'.$path,$body,$token,403,'owner-only '.$path);
 foreach(['assignments'=>['job_id'=>$jid,'team_id'=>1,'expected_team_id'=>null],'consents'=>$consent,'notifications'=>$notice,'notifications/1/cancel'=>['expected_status'=>'draft']] as $path=>$body)code($api,'POST',$g.'/'.$path,$body,$v,403,'viewer write denied '.$path);
 foreach(['billing','billing/1','billing-summary','content','content/1'] as $path)foreach([$s,$v] as $token)code($api,'GET',$g.'/'.$path,[],$token,403,'owner read denied '.$path);
 foreach(['consents','notifications'] as $path)code($api,'GET',$g.'/'.$path,[],$v,403,'viewer sensitive read denied '.$path);
 foreach(['team','assignments','catalog'] as $path)code($api,'GET',$g.'/'.$path,[],$v,200,'viewer safe read '.$path);
 code($api,'GET',$g.'/catalog',[],'',401,'anonymous denied');
 code($api,'GET',$g.'/unknown',[],$o,404,'unknown route');
 code($api,'POST',$g.'/catalog',[],$o,405,'wrong method');
 code($api,'POST',$g.'/billing',$bill+['total_cents'=>1],$o,400,'client amount rejected');
 $draft=(int)$m->query("SELECT id FROM core.estimates WHERE status='draft' ORDER BY id LIMIT 1")->fetchColumn();
 code($api,'POST',$g.'/billing',['estimate_id'=>$draft],$o,409,'draft estimate denied');
 $br=code($api,'POST',$g.'/billing',$bill,$o,201,'create USD billing draft');$bid=$br['id'];
 ok($br['currency']==='USD'&&$br['total_cents']===(int)$m->query('SELECT total_cents FROM core.estimates WHERE id='.$eid)->fetchColumn(),'immutable estimate snapshot');
 code($api,'POST',$g.'/billing',$bill,$o,409,'duplicate billing denied');
 code($api,'POST',$g.'/billing/'.$bid.'/transition',['expected_status'=>'draft','status'=>'recorded','reason'=>''],$o,400,'reason required');
 code($api,'POST',$g.'/billing/'.$bid.'/transition',['expected_status'=>'draft','status'=>'recorded','reason'=>'Synthetic record confirmed'],$o,200,'record draft');
 code($api,'POST',$g.'/billing/'.$bid.'/transition',['expected_status'=>'draft','status'=>'void','reason'=>'Stale change'],$o,409,'stale billing transition');
 $summary=code($api,'GET',$g.'/billing-summary',[],$o,200,'billing summary');
 ok($summary['statuses']['recorded']['total_cents']===$br['total_cents'],'recorded totals separate');
 code($api,'POST',$g.'/billing/'.$bid.'/transition',['expected_status'=>'recorded','status'=>'void','reason'=>'Synthetic void confirmed'],$o,200,'void recorded');
 $b=code($api,'GET',$g.'/billing/'.$bid,[],$o,200,'billing detail');
 ok($b['recorded_reason']==='Synthetic record confirmed'&&$b['void_reason']==='Synthetic void confirmed'&&(int)$b['total_cents']===$br['total_cents'],'reasons and amount retained');
 code($api,'POST',$g.'/billing/'.$bid.'/transition',['expected_status'=>'void','status'=>'recorded','reason'=>'Reopen'],$o,409,'terminal billing');
 $t=code($api,'POST',$g.'/team',$team,$o,201,'create member')['id'];
 $t2=code($api,'POST',$g.'/team',['display_name'=>'Lab Crew B','work_role'=>'Lead cleaner'],$o,201,'second member')['id'];
 $projection=code($api,'GET',$g.'/team/'.$t,[],$v,200,'viewer team projection');ok(!isset($projection['work_role'])&&!isset($projection['created_at']),'minimal viewer fields');
 $assign=['job_id'=>$jid,'team_id'=>$t,'expected_team_id'=>null];
 code($api,'POST',$g.'/assignments',$assign,$s,201,'staff assign');
 code($api,'POST',$g.'/assignments',$assign,$s,409,'duplicate assignment');
 $off=['expected_active'=>true,'active'=>false]+$team;
 code($api,'POST',$g.'/team/'.$t.'/update',$off,$o,409,'active job blocks deactivation');
 code($api,'POST',$g.'/assignments',['job_id'=>$jid,'team_id'=>$t2,'expected_team_id'=>$t],$s,200,'reassign');
 code($api,'POST',$g.'/team/'.$t.'/update',$off,$o,200,'deactivate after reassignment');
 code($api,'POST',$g.'/assignments',['job_id'=>$jid,'team_id'=>$t,'expected_team_id'=>$t2],$s,409,'inactive assignment denied');
 $other=Database::connect();$other->beginTransaction();$other->exec('SELECT pg_advisory_xact_lock(881209)');
 try{code($api,'POST',$g.'/team',$team,$o,503,'team lock bounded');}finally{$other->rollBack();}
 code($api,'POST',$g.'/content',array_replace($content,['body'=>'<script>alert(1)</script>']),$o,400,'markup denied');
 code($api,'POST',$g.'/content',array_replace($content,['body'=>'https://example.invalid']),$o,400,'URL denied');
 code($api,'POST',$g.'/content',array_replace($content,['slot'=>'pricing']),$o,400,'slot denied');
 $c1=code($api,'POST',$g.'/content',$content,$o,201,'CMS draft');
 $c2=code($api,'POST',$g.'/content',array_replace($content,['body'=>'Second synthetic draft.']),$o,201,'CMS revision');
 ok($c1['revision']===1&&$c2['revision']===2,'ordered revisions');
 code($api,'POST',$g.'/content/'.$c1['id'].'/discard',['expected_status'=>'draft'],$o,200,'discard first revision');
 $c=code($api,'GET',$g.'/content/'.$c1['id'],[],$o,200,'discarded draft readable');ok($c['body']===$content['body']&&$c['status']==='discarded','immutable content');
 code($api,'POST',$g.'/content/'.$c2['id'].'/publish',[],$o,404,'no publishing route');
 $catalog=code($api,'GET',$g.'/catalog',[],$v,200,'canonical read only');ok($catalog['MIN_PRICE']===120&&$catalog['version']===1,'canonical catalogue');
 code($api,'POST',$g.'/notifications',$notice,$s,409,'consent required');
 code($api,'POST',$g.'/consents',array_replace($consent,['channel'=>'push']),$s,400,'unknown channel');
 $event=code($api,'POST',$g.'/consents',$consent,$s,201,'explicit synthetic consent')['id'];
 code($api,'POST',$g.'/notifications',array_replace($notice,['body'=>'Contact person@example.invalid']),$s,400,'no address in draft');
 $n1=code($api,'POST',$g.'/notifications',$notice,$s,201,'notification draft')['id'];
 $n2=code($api,'POST',$g.'/notifications',$notice,$s,201,'second draft')['id'];
 code($api,'POST',$g.'/notifications/'.$n1.'/cancel',['expected_status'=>'draft'],$s,200,'cancel draft');
 code($api,'POST',$g.'/notifications/'.$n1.'/cancel',['expected_status'=>'draft'],$s,409,'repeat cancel denied');
 code($api,'POST',$g.'/consents',array_replace($consent,['channel'=>'sms']),$s,201,'independent SMS consent');
 $sms=code($api,'POST',$g.'/notifications',array_replace($notice,['channel'=>'sms']),$s,201,'SMS draft')['id'];
 $other->beginTransaction();$lock=$other->prepare("SELECT pg_advisory_xact_lock(hashtextextended(?,0))");$lock->execute(['governance-consent:'.$cid]);
 try{code($api,'POST',$g.'/notifications',$notice,$s,503,'consent concurrency bounded');}finally{$other->rollBack();}
 $withdraw=code($api,'POST',$g.'/consents',array_replace($consent,['decision'=>'withdraw','reason'=>'Synthetic withdrawal']),$s,201,'withdraw consent');
 ok($withdraw['cancelled']===1,'withdraw atomically cancels outstanding email draft');
 $rows=code($api,'GET',$g.'/notifications',[],$s,200,'notification history')['items'];$byId=array_column($rows,null,'id');
 ok($byId[$n2]['status']==='cancelled'&&(int)$byId[$n2]['consent_id']===$event&&$byId[$sms]['status']==='draft','channel isolation and original consent linked');
 code($api,'POST',$g.'/notifications',$notice,$s,409,'withdrawn consent denied');
 code($api,'POST',$g.'/consents',$consent,$s,201,'new opt in');
 code($api,'POST',$g.'/notifications',$notice,$s,201,'new explicit consent permits fresh draft');
 code($api,'GET',$g.'/consents',[],$s,200,'consent history');
 $audit=code($api,'GET','/v1/admin/audit',[],$o,200,'audit read');
 ok(!str_contains(json_encode($audit),$notice['body'])&&!str_contains(json_encode($audit),$pw)&&!str_contains(json_encode($audit),'safe_metadata'),'audit safe projection');
 $tables=['billing_drafts','team_members','job_assignments','content_drafts','consent_events','notification_drafts'];$hashes=[];
 foreach($tables as $table){denied(fn()=>$r->exec('DELETE FROM core.'.$table),'no delete '.$table);$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();}
 denied(fn()=>$r->exec('UPDATE core.billing_drafts SET total_cents=1'),'amount immutable');
 denied(fn()=>$r->exec("UPDATE core.content_drafts SET body='altered'"),'content immutable');
 denied(fn()=>$r->exec("UPDATE core.consent_events SET decision='withdraw'"),'consent append only');
 denied(fn()=>$r->exec("UPDATE core.notification_drafts SET body='altered'"),'notification content immutable');
 denied(fn()=>$r->exec("UPDATE core.users SET active=false"),'no user privileges');
 denied(fn()=>$r->exec('CREATE TABLE core.forbidden_governance(id int)'),'no runtime DDL');
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];ok(quiet(['php',__DIR__.'/../bin/backup.php','admin-governance.dump'],$env)===0,'governance backup');
 $a->exec('DROP DATABASE core_restore WITH (FORCE)');$a->exec('CREATE DATABASE core_restore');$a->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 $restore=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 ok(quiet(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/admin-governance.dump'],$restore)===0,'fresh restore');
 $rest=Database::connect('admin','core_restore');foreach($tables as $table)ok($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' hash');
 unlink('/lab-backups/admin-governance.dump');echo "Admin governance: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,"Admin governance failed after $n assertions: ".$e->getMessage()."\n");exit(1);}
