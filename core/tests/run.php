<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
use LiRocha\Core\Api;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS ".$label."\n";}
function rejects(callable $fn,string $label):void{try{$fn();}catch(Throwable){check(true,$label);return;}check(false,$label);}
function callApi(Api $api,string $method,string $path,array|string $body=[],string $token='',array $query=[],string $type='application/json'):array{
 return $api->handle($method,$path,$query,$token===''?'':'Bearer '.$token,$type,is_string($body)?$body:json_encode((object)$body,JSON_THROW_ON_ERROR));
}
function command(array $cmd,array $env):int{
 $p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);
 if(!is_resource($p))return 1;return proc_close($p);
}
try{
 $start=microtime(true);$admin=Database::connect('admin');$m=Database::connect('migrator');$r=Database::connect();$backup=Database::connect('backup');
 check((int)$admin->query("SHOW server_version_num")->fetchColumn()>=180000&&(int)$admin->query("SHOW server_version_num")->fetchColumn()<190000,'PostgreSQL 18');
 $dir=__DIR__.'/../migrations';Database::migrate($m,$dir);Database::migrate($m,$dir);
 check((int)$m->query("SELECT count(*) FROM core.schema_migrations")->fetchColumn()===17,'migration idempotent');
 check($m->query("SELECT id FROM core.schema_migrations ORDER BY id DESC LIMIT 1")->fetchColumn()==='017_enterprise_intelligence.sql','exact seventeenth migration');
 $temp=sys_get_temp_dir().'/core-test-'.bin2hex(random_bytes(8));mkdir($temp,0700);
 foreach(glob($dir.'/*.sql') as $file)copy($file,$temp.'/'.basename($file));
 file_put_contents($temp.'/001_initial.sql',"\n-- altered",FILE_APPEND);
 rejects(fn()=>Database::migrate($m,$temp),'migration checksum fail closed');
 copy($dir.'/001_initial.sql',$temp.'/001_initial.sql');
 file_put_contents($temp.'/004_bad.sql',"CREATE TABLE core.rollback_probe(id int); SELECT no_such_function();");
 rejects(fn()=>Database::migrate($m,$temp),'invalid migration rejected');
 check($m->query("SELECT to_regclass('core.rollback_probe') IS NULL")->fetchColumn()===true,'DDL rolled back');
 foreach(glob($temp.'/*.sql') as $file)unlink($file);rmdir($temp);
 rejects(fn()=>$r->exec("CREATE TABLE core.forbidden(id int)"),'runtime DDL denied');
 rejects(fn()=>$r->exec("CREATE ROLE forbidden LOGIN"),'runtime role creation denied');
 rejects(fn()=>$backup->exec("DELETE FROM core.leads"),'backup role read only');
 rejects(fn()=>$m->exec("INSERT INTO core.jobs(client_id) VALUES (999999)"),'foreign key enforced');
 rejects(fn()=>$m->exec("INSERT INTO core.pricing_versions(version,config_json,checksum,status) VALUES (0,'{}',repeat('a',64),'draft')"),'pricing constraints enforced');
 $draftId=(int)$m->query("INSERT INTO core.pricing_versions(version,config_json,checksum,status) VALUES (1,'{\"synthetic\":true}',repeat('a',64),'draft') RETURNING id")->fetchColumn();
 $publishedId=(int)$m->query("INSERT INTO core.pricing_versions(version,config_json,checksum,status,published_at) VALUES (2,'{\"synthetic\":true}',repeat('b',64),'published',now()) RETURNING id")->fetchColumn();
 rejects(fn()=>$m->exec("UPDATE core.pricing_versions SET config_json='{}' WHERE version=2"),'published price immutable');
 $api=new Api($r);$pw=bin2hex(random_bytes(24));$tokens=[];
 foreach(['owner','staff','viewer'] as $role){
  $email=$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);
  [$code,$body]=callApi($api,'POST','/v1/auth/login',['email'=>$email,'password'=>$pw]);check($code===200&&strlen($body['token'])===64,$role.' login');$tokens[$role]=$body['token'];
  [$code,$body]=callApi($api,'GET','/v1/me',[],$tokens[$role]);check($code===200&&$body['role']===$role,$role.' role identity');
 }
 $lead=['name'=>"Synthetic O'Reilly",'email'=>'qa@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning','message'=>'Synthetic only'];
 check(callApi($api,'GET','/v1/leads')[0]===401,'anonymous read denied');
 check(callApi($api,'POST','/v1/leads',$lead,$tokens['viewer'])[0]===403,'viewer write denied');
 [$code,$body]=callApi($api,'POST','/v1/leads',$lead,$tokens['staff']);check($code===201,'staff write');$id=$body['id'];
 [$code,$body]=callApi($api,'GET','/v1/leads/'.$id,[],$tokens['viewer']);check($code===200&&$body['name']===$lead['name'],'viewer read and SQL quote preserved');
 check(callApi($api,'POST','/v1/leads',$lead,$tokens['owner'])[0]===201,'owner write');
 check(count(callApi($api,'GET','/v1/leads',[],$tokens['owner'],['limit'=>'1'])[1]['items'])===1,'bounded pagination');
 check(callApi($api,'GET','/v1/leads',[],$tokens['owner'],['limit'=>'99'])[0]===400,'invalid pagination');
 check(callApi($api,'GET','/v1/leads/999999',[],$tokens['owner'])[0]===404,'unknown lead');
 check(callApi($api,'GET','/v1/pricing/versions/'.$draftId,[],$tokens['viewer'])[0]===404,'draft pricing private');
 check(callApi($api,'GET','/v1/pricing/versions/'.$publishedId,[],$tokens['viewer'])[0]===200,'published synthetic pricing read');
 check(callApi($api,'POST','/v1/leads','{',$tokens['owner'])[0]===400,'malformed JSON');
 check(callApi($api,'POST','/v1/leads',str_repeat('x',16385),$tokens['owner'])[0]===413,'body cap');
 check(callApi($api,'POST','/v1/leads',$lead,$tokens['owner'],[],'text/plain')[0]===415,'media type');
 check(callApi($api,'POST','/v1/leads',array_replace($lead,['email'=>"qa@example.invalid\r\n"]),$tokens['owner'])[0]===400,'raw CRLF rejected');
 check(callApi($api,'POST','/v1/leads',$lead+['unknown'=>1],$tokens['owner'])[0]===400,'unexpected field rejected');
 check(callApi($api,'DELETE','/v1/leads/'.$id,[],$tokens['owner'])[0]===405,'unapproved method rejected');
 for($i=0;$i<5;$i++)check(callApi($api,'POST','/v1/auth/login',['email'=>'missing@example.invalid','password'=>'wrong'])[0]===401,'invalid login '.($i+1));
 check(callApi($api,'POST','/v1/auth/login',['email'=>'missing@example.invalid','password'=>'wrong'])[0]===429,'login throttled');
 $stmt=$m->prepare("UPDATE core.auth_sessions SET expires_at=now()-interval '1 second' WHERE token_hash=?");$stmt->execute([hash('sha256',$tokens['viewer'])]);
 check(callApi($api,'GET','/v1/me',[],$tokens['viewer'])[0]===401,'expired token rejected');
 check(callApi($api,'POST','/v1/auth/logout',[],$tokens['staff'])[0]===200,'logout');
 check(callApi($api,'GET','/v1/me',[],$tokens['staff'])[0]===401,'revoked token rejected');
 $logs=(string)$m->query("SELECT coalesce(jsonb_agg(to_jsonb(a))::text,'[]') FROM core.audit_events a")->fetchColumn();
 check(!str_contains($logs,$lead['email'])&&!str_contains($logs,$pw)&&!str_contains($logs,$tokens['owner'])&&!str_contains($logs,$lead['message']),'audit excludes raw personal data and secrets');
 check((int)$m->query("SELECT count(*) FROM core.audit_events WHERE outcome='denied'")->fetchColumn()>0,'denials audited');
 rejects(fn()=>$r->exec("UPDATE core.audit_events SET outcome='success'"),'audit mutation denied');
 $r->beginTransaction();
 $r->exec("INSERT INTO core.leads(name,email,phone,city,service) VALUES ('Rollback','rollback@example.invalid','5550100','Manchester','Residential Cleaning')");
 $r->rollBack();
 check((int)$m->query("SELECT count(*) FROM core.leads")->fetchColumn()===2,'write rollback');
 // An in-progress write is deliberately excluded from the consistent dump snapshot.
 $before=$m->query("SELECT md5(string_agg(to_jsonb(l)::text,',' ORDER BY id)) FROM core.leads l")->fetchColumn();
 $r->beginTransaction();$r->exec("INSERT INTO core.leads(name,email,phone,city,service) VALUES ('Pending','pending@example.invalid','5550100','Manchester','Residential Cleaning')");
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];
 $t=microtime(true);check(command(['php',__DIR__.'/../bin/backup.php','snapshot.dump'],$env)===0,'consistent logical backup');$dumpSeconds=microtime(true)-$t;$r->commit();
 check(command(['php',__DIR__.'/../bin/backup.php','../escape.dump'],$env)!==0,'backup path traversal rejected');
 symlink('/tmp/absent-core-file','/lab-backups/link.dump');
 check(command(['php',__DIR__.'/../bin/backup.php','link.dump'],$env)!==0,'backup symlink rejected');unlink('/lab-backups/link.dump');
 check(command(['php',__DIR__.'/../bin/backup.php','snapshot.dump'],$env)!==0,'backup overwrite rejected');
 $admin->exec("CREATE DATABASE core_restore");$admin->exec("REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC");
 $restoreEnv=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 $t=microtime(true);check(command(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/snapshot.dump'],$restoreEnv)===0,'restore to fresh database');$restoreSeconds=microtime(true)-$t;
 $rest=Database::connect('admin','core_restore');
 check((int)$rest->query("SELECT count(*) FROM core.leads")->fetchColumn()===2,'snapshot excludes uncommitted write');
 check($rest->query("SELECT md5(string_agg(to_jsonb(l)::text,',' ORDER BY id)) FROM core.leads l")->fetchColumn()===$before,'restored synthetic row hash matches');
 rejects(fn()=>$rest->exec("INSERT INTO core.jobs(client_id) VALUES (999999)"),'restored foreign key enforced');
 check((int)$rest->query("SELECT count(*) FROM pg_indexes WHERE schemaname='core' AND indexname='leads_status_created'")->fetchColumn()===1,'restored index present');
 rejects(fn()=>new PDO('pgsql:host=db;dbname=core_restore;connect_timeout=5','core_runtime',Database::secret('runtime')),'runtime cross-database denied');
 $r->beginTransaction();$r->exec("SELECT pg_advisory_xact_lock(881106)");
 $other=Database::connect();$other->exec("SET lock_timeout='200ms'");
 rejects(fn()=>$other->exec("SELECT pg_advisory_xact_lock(881106)"),'concurrent lock timeout bounded');$r->rollBack();
 printf("Lab only: dump %.3fs; restore %.3fs; bytes %d; total %.3fs; PHP peak memory %d bytes\n",$dumpSeconds,$restoreSeconds,filesize('/lab-backups/snapshot.dump'),microtime(true)-$start,memory_get_peak_usage(true));
 unlink('/lab-backups/snapshot.dump');echo "$n assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Core test failed after $n assertions (".get_class($e).")\n");exit(1);}
