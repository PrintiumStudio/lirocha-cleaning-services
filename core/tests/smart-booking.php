<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,BookingPlanner,ProfitIntelligence};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
const BROOT='/v1/admin/smart-booking/';
$n=0;
function okB(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Booking: $label\n";}
function reqB(Api $api,string $action,array $body,string $token,int $expected,string $method='POST',string $type='application/json',array $query=[]):array{
 $path=str_starts_with($action,'/')?$action:BROOT.$action;
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$body,JSON_THROW_ON_ERROR));okB($s===$expected,$action." expected $expected got $s");return $r;
}
function denyB(callable $f,string $state,string $label):void{try{$f();}catch(PDOException $e){okB($e->getCode()===$state,$label);return;}throw new RuntimeException($label.' unexpectedly succeeded');}
function invalidB(callable $f,string $label):void{try{$f();}catch(InvalidArgumentException){okB(true,$label);return;}throw new RuntimeException($label.' unexpectedly succeeded');}
function quietB(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function uuidB():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function configB():array{
 $extras=[];foreach(ProfitIntelligence::EXTRAS as $e)$extras[$e]=['price_cents'=>3500,'person_minutes'=>30,'materials_cents'=>100];
 return ['hourly_cents'=>2200,'burden_bps'=>2000,'materials_cents'=>1500,'mile_cents'=>100,'overhead_cents'=>2000,'contingency_bps'=>0,'fee_bps'=>290,'fee_fixed_cents'=>30,'margin_bps'=>3000,'minimum_cents'=>12000,'discount_bps'=>['onetime'=>0,'monthly'=>500,'biweekly'=>1000,'weekly'=>1500],'extras'=>$extras];
}
function homeB():array{return ['label'=>'Booking test home','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>[],'preferences'=>[]];}
function httpB(string $url,string $method='GET',?array $body=null,string $token='',?string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Connection: close'];if($origin!==null)$headers[]='Origin: '.$origin;if($body!==null)$headers[]='Content-Type: application/json';if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body===null?'':json_encode((object)$body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f,1048577);fclose($f);
 if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$m)||!is_string($raw)||strlen($raw)>1048576)throw new RuntimeException('Bad gateway response');
 return [(int)$m[1],$raw,$meta['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),false,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$s,$r]=$api->handle('POST',BROOT.'save',[],'Bearer '.$a->token,'application/json',json_encode($a->body,JSON_THROW_ON_ERROR));echo json_encode(['status'=>$s,'id'=>$r['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$admin=Database::connect('admin');$backup=Database::connect('backup');$api=new Api($r);
 okB(getenv('CORE_LAB')==='1','disposable lab only');
 // Reuse the explicitly synthetic service-area owner created by the earlier service-areas suite.
 $area=$m->query('SELECT owner_id,revision,base_lat,base_lon FROM core.service_area WHERE singleton')->fetch();if(!$area)throw new RuntimeException('Missing synthetic coverage fixture');
 $owner=(int)$area['owner_id'];$o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));$tokens=[];
 foreach(['owner','staff','viewer'] as $i=>$role){$email="booking-$i@example.invalid";Auth::bootstrap($m,$email,$role,$pw);$tokens[]=reqB($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'',200)['token'];}
 [$other,$staff,$viewer]=$tokens;
 $key=reqB($api,'/v1/admin/service-areas/manual',['state'=>'NH','name'=>'Manchester'],$o,201)['key'];
 $keyMA=reqB($api,'/v1/admin/service-areas/manual',['state'=>'MA','name'=>'Manchester'],$o,201)['key'];
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic booking customer') RETURNING id")->fetchColumn();
 $team1=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic crew A','employee') RETURNING id")->fetchColumn();
 $team2=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic crew B','contractor') RETURNING id")->fetchColumn();
 $pids=[];foreach([1,2,3] as $i)$pids[]=reqB($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidB(),'profile'=>homeB()],$o,201)['id'];
 $cfg=configB();reqB($api,'/v1/admin/smart-quote/save-policy',['expected_version'=>0,'config'=>$cfg],$o,201);
 $quotes=[];$quoteInputs=[];
 foreach($pids as $pid){$in=['property_id'=>$pid,'property_revision'=>1,'policy_version'=>1,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null];$quoteInputs[]=$in;$v=reqB($api,'/v1/admin/smart-quote/save',$in+['request_key'=>uuidB()],$o,201);okB($v['result']['decision']==='eligible_for_review','eligible quote fixture');$quotes[]=$v['id'];}
 $bad=reqB($api,'/v1/admin/smart-quote/save',array_replace($quoteInputs[0],['proposed_cents'=>1])+['request_key'=>uuidB()],$o,201);
 okB($bad['result']['decision']==='requires_revision','deficit fixture');
 $cap=['crew'=>1,'weekdays'=>[1,2,3,4,5,6,7],'work_start'=>420,'work_end'=>1080,'break_start'=>720,'break_end'=>780,'buffer_minutes'=>5];
 $c1=['team_id'=>$team1,'expected_revision'=>0,'config'=>$cap];
 reqB($api,'capacity',['team_id'=>$team1],'',401);reqB($api,'capacity',['team_id'=>$team1],$staff,403);reqB($api,'capacity',['team_id'=>$team1],$viewer,403);reqB($api,'capacity',['team_id'=>$team1],$other,404);
 reqB($api,'capacity',['team_id'=>$team1],$o,405,'GET');reqB($api,'capacity',['team_id'=>$team1],$o,415,'POST','text/plain');reqB($api,'capacity',['team_id'=>$team1],$o,400,'POST','application/json',['bad'=>'1']);
 okB(reqB($api,'capacity',['team_id'=>$team1],$o,200)['capacity']===null,'no invented capacity');
 reqB($api,'save-capacity',array_replace($c1,['config'=>array_replace($cap,['weekdays'=>[1,1]])]),$o,400);
 reqB($api,'save-capacity',array_replace($c1,['config'=>array_replace($cap,['break_end'=>600])]),$o,400);
 reqB($api,'save-capacity',$c1,$o,201);reqB($api,'save-capacity',$c1,$o,409);
 reqB($api,'save-capacity',array_replace($c1,['team_id'=>$team2]),$o,201);
 // Independent calendar fixtures: date validity, month anchor, weekly and DST folds/gaps.
 okB(BookingPlanner::dates('2028-01-31','monthly',4)===['2028-01-31','2028-02-29','2028-03-31','2028-04-30'],'monthly anchor clamps without drift');
 okB(BookingPlanner::dates('2027-01-31','monthly',3)===['2027-01-31','2027-02-28','2027-03-31'],'nonleap month clamp');
 okB(BookingPlanner::dates('2027-03-07','weekly',3)===['2027-03-07','2027-03-14','2027-03-21'],'weekly recurrence');
 okB(BookingPlanner::dates('2027-03-07','biweekly',2)===['2027-03-07','2027-03-21'],'biweekly recurrence');
 invalidB(fn()=>BookingPlanner::dates('2027-01-01','onetime',2),'one time cannot repeat');
 invalidB(fn()=>BookingPlanner::day('2027-02-29'),'invalid date rejected');
 invalidB(fn()=>BookingPlanner::local('2027-03-14',150),'spring DST gap rejected');
 invalidB(fn()=>BookingPlanner::local('2027-11-07',90),'fall DST fold rejected');
 $before=BookingPlanner::local('2027-03-07',540);$after=BookingPlanner::local('2027-03-14',540);
 okB($before->format('H:i P')==='09:00 -05:00'&&$after->format('H:i P')==='09:00 -04:00'&&$after->getTimestamp()-$before->getTimestamp()===601200,'local wall time preserved over spring change');
 $base=['quote_id'=>$quotes[0],'start_date'=>'2090-01-02','start_minute'=>540,'count'=>3,'team_ids'=>[$team1,$team2],'state'=>'NH','locality_key'=>$key,'area_revision'=>(int)$area['revision'],'route'=>['mode'=>'manual','out_minutes'=>20,'in_minutes'=>20,'out_tenths'=>100,'in_tenths'=>100,'destination_lat'=>(float)$area['base_lat'],'destination_lon'=>(float)$area['base_lon']],'replace_id'=>null];
 reqB($api,'preview',$base,$other,404);reqB($api,'preview',$base,$staff,403);reqB($api,'preview',array_replace($base,['quote_id'=>$bad['id']]),$o,409);
 reqB($api,'preview',array_replace($base,['area_revision'=>$base['area_revision']+1]),$o,409);
 reqB($api,'preview',array_replace($base,['locality_key'=>$keyMA]),$o,409);
 reqB($api,'preview',array_replace($base,['team_ids'=>[$team1,$team1]]),$o,400);
 reqB($api,'preview',array_replace($base,['start_date'=>'2027-03-14','start_minute'=>150]),$o,400);
 reqB($api,'preview',array_replace($base,['start_date'=>'2027-11-07','start_minute'=>90]),$o,400);
 reqB($api,'preview',array_replace($base,['start_date'=>'2020-01-01']),$o,409);
 $x=reqB($api,'preview',array_replace($base,['start_minute'=>720]),$o,200);okB(!$x['options']&&$x['rejected'][0]['reason']==='outside_work_or_break','break protected including travel');
 $x=reqB($api,'preview',array_replace($base,['route'=>array_replace($base['route'],['out_minutes'=>55])]),$o,200);okB(!$x['options']&&$x['rejected'][0]['reason']==='travel_exceeds_quote_budget','route exceeds paid travel quote');
 $x=reqB($api,'preview',array_replace($base,['route'=>array_replace($base['route'],['out_minutes'=>61])]),$o,200);okB(!$x['options']&&$x['rejected'][0]['reason']==='outside_time','coverage directional time gate');
 if(!LiRocha\Core\RoadRouting::enabled())reqB($api,'preview',array_replace($base,['route'=>['mode'=>'road','destination_lat'=>(float)$area['base_lat'],'destination_lon'=>(float)$area['base_lon']]]),$o,503);
 // Legacy fixture is created before baseline digest; the new planner must not change it.
 $job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();
 $m->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($job,'2090-01-02 09:00:00-05','2090-01-02 10:00:00-05','America/New_York')");
 $legacy=[];foreach(['jobs','schedules','job_assignments','estimates','pricing_versions'] as $t)$legacy[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$t x")->fetchColumn();
 $x=reqB($api,'preview',$base,$o,200);okB(!$x['options']&&$x['rejected'][0]['reason']==='schedule_conflict','legacy schedule blocks all teams');
 // Regression: the earlier logistics suite has a legacy visit on 2090-01-10 at 10:00–11:00.
 $conflict=reqB($api,'preview',array_replace($base,['start_date'=>'2090-01-03','start_minute'=>630]),$o,200);
 okB(!$conflict['options']&&count($conflict['rejected'])===2&&$conflict['rejected'][0]['reason']==='schedule_conflict'&&$conflict['rejected'][1]['reason']==='schedule_conflict','legacy conflict on second recurring visit blocks entire series');
 // Separate the positive affinity fixture from the earlier logistics suite; no legacy rows are removed.
 $base['start_date']='2091-01-03';
 $x=reqB($api,'preview',$base,$o,200);okB(count($x['options'])===2&&$x['options'][0]['team_id']===$team1&&$x['booking_authorized']===false&&$x['route']['verified']===false,'two ranked unconfirmed candidate teams');
 $slots=$x['options'][0]['slots'];okB(count($slots)===3&&$slots[0]['starts_at']==='2091-01-03T09:00:00-05:00'&&$slots[1]['date']==='2091-01-10'&&$slots[2]['date']==='2091-01-17','three exact weekly slots');
 okB($slots[0]['occupied_from']==='2091-01-03T08:35:00-05:00'&&$slots[0]['ends_at']==='2091-01-03T09:25:00-05:00'&&$slots[0]['occupied_until']==='2091-01-03T09:50:00-05:00','directional buffers and duration');
 okB((int)$m->query('SELECT count(*) FROM core.booking_series')->fetchColumn()===0,'preview read-only');
 $save=array_replace($base,['team_ids'=>[$team1]])+['capacity_revision'=>1,'request_key'=>uuidB()];
 reqB($api,'save',array_replace($save,['capacity_revision'=>2]),$o,409);
 // Two independent contenders: exactly one proposal, even with different request keys.
 $children=[];foreach([uuidB(),uuidB()] as $request){$p=proc_open([PHP_BINARY,__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($p))throw new RuntimeException('Race process unavailable');$children[]=[$p,$pipes[1]];fwrite($pipes[0],json_encode(['token'=>$o,'body'=>array_replace($save,['request_key'=>$request])],JSON_THROW_ON_ERROR));fclose($pipes[0]);stream_set_timeout($pipes[1],12);}
 $statuses=[];$series=0;foreach($children as [$p,$out]){okB(fgets($out)==="ready\n",'contender ready');$rr=json_decode((string)fgets($out),true,16,JSON_THROW_ON_ERROR);fclose($out);okB(proc_close($p)===0,'contender exited');$statuses[]=$rr['status'];if($rr['status']===201)$series=$rr['id'];}sort($statuses);okB($statuses===[201,409]&&$series>0,'one concurrent proposal only');
 okB((int)$m->query('SELECT count(*) FROM core.booking_slots')->fetchColumn()===3,'no partial or duplicate slots');
 reqB($api,'save',$save,$o,409);reqB($api,'get',['id'=>$series],$other,404);reqB($api,'cancel',['id'=>$series],$staff,403);
 $old=reqB($api,'get',['id'=>$series],$o,200);okB($old['status']==='proposed'&&!$old['snapshot']['booking_authorized'],'historical proposal not booking');
 $next=array_replace($base,['quote_id'=>$quotes[1]]);
 $x=reqB($api,'preview',$next,$o,200);okB(count($x['options'])===1&&$x['options'][0]['team_id']===$team2,'occupied team excluded');
 $x=reqB($api,'preview',array_replace($next,['start_minute'=>630]),$o,200);okB(count($x['options'])===2&&$x['options'][0]['team_id']===$team1&&$x['options'][0]['same_locality_visits']===3,'same locality affinity ranks available team');
 // Same property conflicts even when a different eligible quote exists.
 $same=reqB($api,'/v1/admin/smart-quote/save',$quoteInputs[0]+['request_key'=>uuidB()],$o,201)['id'];
 $x=reqB($api,'preview',array_replace($base,['quote_id'=>$same]),$o,200);okB(!$x['options'],'same property cannot overlap across teams');
 $replacement=array_replace($save,['team_ids'=>[$team2],'replace_id'=>$series,'request_key'=>uuidB()]);
 reqB($api,'save',array_replace($replacement,['start_minute'=>720]),$o,409);
 okB(reqB($api,'get',['id'=>$series],$o,200)['status']==='proposed','failed replacement preserves original');
 $new=reqB($api,'save',$replacement,$o,201)['id'];
 $past=reqB($api,'get',['id'=>$series],$o,200);okB($past['status']==='cancelled'&&$past['reason']==='substituted'&&$past['snapshot']===$old['snapshot'],'substitution preserves historical snapshot');
 okB(reqB($api,'get',['id'=>$new],$o,200)['supersedes']===$series,'replacement references original');
 reqB($api,'cancel',['id'=>$series],$o,409);
 $p=reqB($api,'list',['after_id'=>0,'limit'=>1],$o,200);okB($p['items'][0]['id']===$series&&$p['next_after_id']===$series,'history pagination');
 reqB($api,'cancel',['id'=>$new],$o,200);reqB($api,'cancel',['id'=>$new],$o,409);
 $x=reqB($api,'preview',$base,$o,200);okB(count($x['options'])===2,'cancel releases proposal capacity');
 reqB($api,'save-capacity',array_replace($c1,['expected_revision'=>1,'config'=>array_replace($cap,['crew'=>2])]),$o,201);
 reqB($api,'save',array_replace($save,['request_key'=>uuidB()]),$o,409);
 reqB($api,'/v1/admin/home-dna/revise',['id'=>$pids[2],'expected_revision'=>1,'profile'=>homeB()],$o,200);
 reqB($api,'preview',array_replace($base,['quote_id'=>$quotes[2]]),$o,409);
 reqB($api,'/v1/admin/smart-quote/save-policy',['expected_version'=>1,'config'=>$cfg],$o,201);
 reqB($api,'preview',$base,$o,409);
 foreach($legacy as $t=>$h)okB($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$t x")->fetchColumn()===$h,'legacy '.$t.' unchanged');
 foreach(['booking_capacity','booking_series','booking_slots','booking_cancellations'] as $t){
  denyB(fn()=>$r->exec('DELETE FROM core.'.$t),'42501','runtime cannot delete '.$t);
  denyB(fn()=>$backup->exec('DELETE FROM core.'.$t),'42501','backup cannot delete '.$t);
 }
 denyB(fn()=>$m->exec('UPDATE core.booking_slots SET starts_at=starts_at'),'P0001','immutable slot trigger');
 denyB(fn()=>$m->exec('UPDATE core.booking_series SET snapshot=snapshot'),'P0001','immutable proposal trigger');
 okB((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='smart_booking' AND safe_metadata<>'{}'::jsonb")->fetchColumn()===0,'no sensitive audit payload');
 okB((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='smart_booking' AND action='proposal_create' AND outcome='success'")->fetchColumn()===2,'atomic successful proposal audit');
 $gateway=getenv('HOME_DNA_GATEWAY');if(!is_string($gateway)||!preg_match('/^lirocha-core-lab-[a-f0-9]{12}-home-dna$/D',$gateway))throw new RuntimeException('Missing private gateway');
 $url='http://'.$gateway.':8080';[$status,$html,$headers]=httpB($url.'/smart-booking');okB($status===200&&str_contains($html,'Booking proposals')&&str_contains($html,'/smart-booking.js'),'actual private HTML');
 okB((bool)array_filter($headers,fn($x)=>str_starts_with(strtolower($x),'content-security-policy:')),'existing CSP retained');
 [$status,$js]=httpB($url.'/smart-booking.js');okB($status===200&&str_contains($js,'admin/smart-booking/')&&!str_contains($js,'localStorage'),'private JS no persistent token');
 okB(httpB($url.'/api'.BROOT.'list','POST',['after_id'=>0,'limit'=>25])[0]===401,'gateway anonymous denied');
 okB(httpB($url.'/api'.BROOT.'list','POST',['after_id'=>0,'limit'=>25],$o,'https://example.invalid')[0]===403,'gateway foreign origin denied');
 okB(httpB($url.'/api'.BROOT.'list','POST',['after_id'=>0,'limit'=>25],$o,null)[0]===403,'gateway missing origin denied');
 okB(httpB($url.'/api'.BROOT.'list','POST',['after_id'=>0,'limit'=>25],$staff)[0]===403,'gateway staff denied');
 [$status,$raw]=httpB($url.'/api'.BROOT.'get','POST',['id'=>$new],$o);okB($status===200&&json_decode($raw,true)['status']==='cancelled','actual gateway owner history');
 okB(httpB($url.'/api'.BROOT.'get','POST',['id'=>$new],$other)[0]===404,'gateway scoped owner');
 okB(httpB($url.'/api'.BROOT.'unknown','POST',[],$o)[0]===404,'exact gateway allowlist');
 okB(httpB($url.'/api'.BROOT.'list','GET',null,$o)[0]===405,'gateway method denied');
 $tables=['booking_capacity'=>'owner_id,team_id,revision','booking_series'=>'id','booking_slots'=>'series_id,ordinal','booking_cancellations'=>'series_id'];$hashes=[];
 foreach($tables as $t=>$order)$hashes[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$t x")->fetchColumn();
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];okB(quietB(['php',__DIR__.'/../bin/backup.php','smart-booking.dump'],$env)===0,'backup includes proposals');
 $admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 okB(quietB(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/smart-booking.dump'],$env)===0,'restore fresh isolated DB');
 $rest=Database::connect('admin','core_restore');foreach($tables as $t=>$order)okB($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$t x")->fetchColumn()===$hashes[$t],'restored '.$t.' digest');
 denyB(fn()=>$rest->exec('UPDATE core.booking_slots SET starts_at=starts_at'),'P0001','restored immutable slots trigger');
 okB((int)$rest->query("SELECT count(*) FROM pg_constraint WHERE conrelid='core.booking_series'::regclass AND contype='f'")->fetchColumn()===5,'restored series foreign keys');
 okB((int)$rest->query("SELECT count(*) FROM pg_indexes WHERE schemaname='core' AND indexname='booking_slots_interval'")->fetchColumn()===1,'restored interval index');
 unlink('/lab-backups/smart-booking.dump');echo "Smart Booking: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,'Smart Booking failure: '.$e->getMessage()."\n");exit(1);}
