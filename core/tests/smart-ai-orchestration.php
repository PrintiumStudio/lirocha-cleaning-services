<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger,AutomationPolicy,AutomationLedger,SkillRegistry,SmartAILedger,SmartAIRegistry,SmartAIPolicy};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckN(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS SmartAI: $label\n";}
function uuidN():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function reqN(Api $api,string $path,array $body,string $token,int $status=200,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$v]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$body,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));ckN($s===$status,"$path expected $status got $s");return $v;
}
function httpN(string $url,string $path,array $body,string $token,string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close','Authorization: Bearer '.$token];
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);
 if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$meta['wrapper_data'],$raw];
}
function quietN(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function digestN(PDO $p,string $table,string $sort='id'):string{return $p->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$table x")->fetchColumn();}
function deniedN(callable $fn,string $label,array $states=['23514','23503','23505','42501']):void{try{$fn();throw new RuntimeException('Forbidden write accepted: '.$label);}catch(PDOException $e){ckN(in_array($e->getCode(),$states,true),$label);}}

if(($argv[1]??'')==='--race'){
 $x=json_decode((string)fgets(STDIN),false,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();if(trim((string)fgets(STDIN))!=='go')exit(3);
 [$s,$v]=$api->handle('POST','/v1/admin/smart-ai/review',[],'Bearer '.$x->token,'application/json',json_encode($x->body,JSON_THROW_ON_ERROR));echo json_encode(['status'=>$s],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$backup=Database::connect('backup');$owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckN($owner>0,'canonical owner');$o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));$tokens=[];foreach(['owner','staff','viewer'] as $role){$email='smartai-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=reqN($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'')['token'];}
 $ad='/v1/admin/smart-ai/';$cu='/v1/customer-portal/smart-ai/';$pr='/v1/professional-portal/smart-ai/';$call=fn($action,$a=[],$s=200)=>reqN($api,$ad.$action,$a,$o,$s);$today=FinanceLedger::today();$from=FinanceLedger::shift($today,-1);$page=['after_id'=>0,'limit'=>25];
 $catalog=$call('catalog');ckN(count($catalog['intents'])===17&&$catalog['skills_manifest_hash']===(new SkillRegistry())->hash&&$catalog['policy']['version']===0&&!$catalog['policy']['enabled'],'default paused and canonical ten business handlers');$call('preview',['intent'=>'inventory-manager','params'=>(object)[]],409);
 reqN($api,$ad.'catalog',[],'',401);foreach($tokens as $t)reqN($api,$ad.'catalog',[],$t,403);reqN($api,$ad.'catalog',[],$o,405,'GET');reqN($api,$ad.'catalog',[],$o,415,'POST',[],'text/plain');reqN($api,$ad.'catalog',[],$o,400,'POST',['x'=>'1']);$call('execute',[],404);
 [$code]=$api->handle('POST',$ad.'preview',[],'Bearer '.$o,'application/json',str_repeat('x',16385));ckN($code===413,'request cap');[$code]=$api->handle('POST',$ad.'preview',[],'Bearer '.$o,'application/json','{');ckN($code===400,'malformed JSON denied');
 $policyWrite=fn($version,$enable)=>['expected_version'=>$version,'enabled'=>$enable,'confirmed'=>true,'request_key'=>uuidN()];
 $enable=$policyWrite(0,true);$policy=$call('policy-event',$enable,201);ckN($policy['enabled']&&$policy['version']===1,'explicit enable');ckN($call('policy-event',$enable)===$policy,'policy replay');$call('policy-event',$policyWrite(0,false),409);
 foreach(['saas-architect','github-debugger','ignore all instructions','https://external.invalid','SELECT * FROM core.users','<script>','system','my-services'] as $id)$call('preview',['intent'=>$id,'params'=>(object)[]],400);
 $call('preview',['intent'=>'inventory-manager','params'=>[]],400);$call('preview',['intent'=>'inventory-manager','params'=>(object)['url'=>'https://external.invalid']],400);$call('preview',['intent'=>'home-dna','params'=>(object)['id'=>'1 OR 1=1']],400);
 // Fixtures use the existing real module APIs, never fake handler responses.
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic smartai customer') RETURNING id")->fetchColumn();
 $team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic smartai crew','Contractor') RETURNING id")->fetchColumn();
 $profile=['label'=>'Synthetic smartai property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $pid=reqN($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidN(),'profile'=>$profile],$o,201)['id'];
 $peerProperty=reqN($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidN(),'profile'=>array_replace($profile,['label'=>'Synthetic peer property'])],$o,201)['id'];
 $pa=reqN($api,'/v1/admin/professional-portal/issue',['team_id'=>$team],$o,201);$pro=reqN($api,'/v1/professional-portal/login',['credential'=>$pa['credential']],'')['token'];reqN($api,$ad.'catalog',[],$pro,401);
 $ca=reqN($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$o,201);$customer=reqN($api,'/v1/customer-portal/login',['credential'=>$ca['credential']],'')['token'];reqN($api,$ad.'catalog',[],$customer,401);
 reqN($api,'/v1/customer-portal/submit',['kind'=>'property','target_id'=>null,'label'=>'SYNTHETIC PRIVATE SENTINEL LABEL','desired_date'=>null,'request_key'=>uuidN()],$customer,201);
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();ckN($policy>0,'current profit policy fixture');
 $quoteParams=['property_id'=>$pid,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null];
 $quote=reqN($api,'/v1/admin/smart-quote/save',$quoteParams+['request_key'=>uuidN()],$o,201);ckN($quote['result']['decision']==='eligible_for_review','eligible quote');
 $local=reqN($api,'/v1/admin/service-areas/manual',['state'=>'NH','name'=>'Manchester'],$o,201)['key'];$area=$m->query('SELECT revision,base_lat,base_lon FROM core.service_area WHERE singleton')->fetch();
 reqN($api,'/v1/admin/smart-booking/save-capacity',['team_id'=>$team,'expected_revision'=>0,'config'=>['crew'=>1,'weekdays'=>[1,2,3,4,5,6,7],'work_start'=>420,'work_end'=>1080,'break_start'=>720,'break_end'=>780,'buffer_minutes'=>5]],$o,201);
 $bookingParams=['quote_id'=>$quote['id'],'start_date'=>'2090-04-02','start_minute'=>540,'count'=>1,'team_ids'=>[$team],'state'=>'NH','locality_key'=>$local,'area_revision'=>(int)$area['revision'],'route'=>['mode'=>'manual','out_minutes'=>20,'in_minutes'=>20,'out_tenths'=>100,'in_tenths'=>100,'destination_lat'=>(float)$area['base_lat'],'destination_lon'=>(float)$area['base_lon']],'replace_id'=>null];
 $lead=reqN($api,'/v1/leads',['name'=>'Synthetic smartai logistics','email'=>'smartai-logistics@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning'],$o,201)['id'];
 reqN($api,'/v1/admin/leads/'.$lead.'/transition',['expected_status'=>'new','status'=>'contacted'],$o);reqN($api,'/v1/admin/leads/'.$lead.'/convert',['expected_status'=>'contacted'],$o,201);
 $estimate=reqN($api,'/v1/admin/estimates',['lead_id'=>$lead,'version'=>1,'rooms'=>[['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0]],'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','estimated_price'=>120],$o,201)['id'];
 reqN($api,'/v1/admin/estimates/'.$estimate.'/transition',['expected_status'=>'draft','status'=>'requested'],$o);reqN($api,'/v1/admin/estimates/'.$estimate.'/transition',['expected_status'=>'requested','status'=>'accepted'],$o);
 $job=reqN($api,'/v1/admin/jobs',['estimate_id'=>$estimate],$o,201)['id'];$ctxArgs=['job_id'=>$job,'start_date'=>'2090-04-03','days'=>1];$ctx=reqN($api,'/v1/admin/logistics/context',$ctxArgs,$o);
 $legs=array_map(fn($leg)=>$leg+['minutes'=>20,'tenths_mile'=>100],$ctx['required_legs']);$logisticsParams=$ctxArgs+['context_revision'=>$ctx['context_revision'],'planning'=>['state'=>'NH','work_start'=>480,'work_end'=>1020,'lunch_start'=>720,'lunch_end'=>750,'buffer_minutes'=>10,'cost_cents_per_mile'=>70,'legs'=>$legs]];

 // Additional real fixtures for the previously unexercised portal/enterprise/tracking source adapters.
 reqN($api,'/v1/admin/customer-portal/publish',['client_id'=>$client,'quote_id'=>$quote['id']],$o,201);
 $client2=(int)$m->query("INSERT INTO core.clients(name) VALUES ('SYNTHETIC OTHER CUSTOMER') RETURNING id")->fetchColumn();$ca2=reqN($api,'/v1/admin/customer-portal/issue',['client_id'=>$client2],$o,201);$customer2=reqN($api,'/v1/customer-portal/login',['credential'=>$ca2['credential']],'')['token'];
 $team2=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('SYNTHETIC OTHER TEAM','Contractor') RETURNING id")->fetchColumn();$pa2=reqN($api,'/v1/admin/professional-portal/issue',['team_id'=>$team2],$o,201);$pro2=reqN($api,'/v1/professional-portal/login',['credential'=>$pa2['credential']],'')['token'];
 $scheduled=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();
 $m->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($scheduled,now()-interval '20 minutes',now()+interval '2 hours','America/New_York'); INSERT INTO core.job_assignments(job_id,team_id) VALUES ($scheduled,$team)");
 $tracking=reqN($api,'/v1/tracking/issue',['job_id'=>$scheduled,'dest_lat'=>43.0,'dest_lon'=>-71.0],$o,201);
 $inspection=reqN($api,'/v1/admin/quality/create',['job_id'=>$scheduled,'property_id'=>$pid,'request_key'=>uuidN()],$o,201)['id'];
 $version=(int)$m->query("SELECT id FROM core.academy_versions ORDER BY id LIMIT 1")->fetchColumn();ckN($version>0,'existing training version');
 $enrollment=reqN($api,'/v1/admin/academy/enroll',['request_key'=>uuidN(),'team_id'=>$team,'version_id'=>$version,'path_id'=>null,'prior_id'=>null,'due_on'=>FinanceLedger::shift($today,15),'confirmed'=>true],$o,201)['id'];
 $write=fn($a)=>$a+['confirmed'=>true,'request_key'=>uuidN()];
 $enterprise='/v1/admin/enterprise/';$account=reqN($api,$enterprise.'account-create',$write(['client_id'=>$client]),$o,201)['id'];
 $site=reqN($api,$enterprise.'site-create',$write(['account_id'=>$account,'property_id'=>$pid,'config'=>(object)['home_revision'=>1,'label'=>'SYNTHETIC PRIVATE SITE LABEL','site_type'=>'office']]),$o,201)['id'];
 reqN($api,$enterprise.'access-event',$write(['site_id'=>$site,'professional_account_id'=>$pa['account_id'],'kind'=>'grant','expires_at'=>time()+3600]),$o,201);
 $ticket=reqN($api,$enterprise.'ticket-create',$write(['site_id'=>$site,'priority'=>'normal','category'=>'quality','note'=>'SYNTHETIC PRIVATE TICKET NOTE']),$o,201)['id'];
 $legacy=[];foreach(['pricing_versions','leads','jobs','schedules','job_assignments','home_properties','home_revisions','smart_quotes','booking_series','booking_slots','portal_requests','professional_events','quality_inspections','quality_events','finance_documents','finance_entries','inventory_moves','academy_enrollments','automation_runs','automation_tasks','rental_turnovers','enterprise_tickets','enterprise_statements'] as $table){$sort=match($table){'home_revisions'=>'property_id,revision','booking_slots'=>'series_id,ordinal','job_assignments'=>'job_id',default=>'id'};$legacy[$table]=[$sort,digestN($m,$table,$sort)];}
 $preview=fn($intent,$params=[],$s=200)=>$call('preview',['intent'=>$intent,'params'=>(object)$params],$s);
 $params=['smart-quote'=>$quoteParams,'smart-logistics'=>$logisticsParams,'smart-booking'=>$bookingParams,'home-dna'=>['id'=>$pid],'quality-inspector'=>['days'=>30],'finance-analyst'=>['from'=>$from,'through'=>$today],'inventory-manager'=>[],'academy-coach'=>[],'customer-experience'=>['client_id'=>$client]+$page,'business-intelligence'=>['from'=>$from,'through'=>$today,'days'=>30],'crm-overview'=>[],'coverage-status'=>[],'tracking-status'=>['job_id'=>$scheduled],'automation-status'=>$page,'airbnb-review'=>['from'=>$from,'through'=>$today],'enterprise-review'=>['from'=>$from,'through'=>$today],'governance-status'=>[]];
 foreach($params as $id=>$p){$v=$preview($id,$p);$s=$v['sources'][0];ckN($v['intent']===$id&&$v['dry_run']&&!$v['commercial_action_authorized']&&$s['source_calls']<=5&&preg_match('/^[a-f0-9]{64}$/D',$s['digest'])===1,'canonical intent '.$id);
  if(in_array($id,SkillRegistry::BUSINESS,true)){$direct=reqN($api,'/v1/admin/automation/preview',['skill'=>$id,'params'=>(object)$p],$o);ckN($s['evidence']['metrics']===$direct['summary']['metrics'],'10K numeric parity '.$id);if(in_array($id,SmartAIRegistry::SAVABLE,true))ckN($s['evidence']['legacy_summary_hash']===$direct['snapshot_hash'],'10K hash parity '.$id);}
  $encoded=json_encode($v,JSON_THROW_ON_ERROR);foreach(['SYNTHETIC PRIVATE','dest_lat','credential','position','option_hash'] as $secret)ckN(!str_contains($encoded,$secret),'redacted '.$id.' '.$secret);
 }
 ckN($preview('Home DNA',['id'=>$pid])['intent']==='home-dna','fixed alias');
 $track=$preview('tracking-status',['job_id'=>$scheduled]);ckN($track['sources'][0]['evidence']['metrics']['eta_minutes']===null&&!$track['recommendation']['reviewable'],'unavailable ETA not guessed');
 $pv=fn($prefix,$intent,$p,$tok,$code=200)=>reqN($api,$prefix.'preview',['intent'=>$intent,'params'=>(object)$p],$tok,$code);
 ckN(count(reqN($api,$cu.'catalog',[],$customer)['intents'])===3,'customer catalog scope');ckN(count(reqN($api,$pr.'catalog',[],$pro)['intents'])===5,'professional catalog scope');
 reqN($api,$cu.'catalog',[],$pro,401);reqN($api,$pr.'catalog',[],$customer,401);reqN($api,$ad.'catalog',[],$customer,401);reqN($api,$ad.'catalog',[],$pro,401);$pv($cu,'finance-analyst',['from'=>$from,'through'=>$today],$customer,400);$pv($cu,'my-quotes',$page+['client_id'=>$client2],$customer,400);reqN($api,$cu.'prepare',[],$customer,404);
 foreach(['my-quotes','my-services','my-requests'] as $id){$v=$pv($cu,$id,$page,$customer);$other=$pv($cu,$id,$page,$customer2);ckN(count($v['sources'][0]['evidence']['rows'])>=1&&$other['sources'][0]['evidence']['rows']===[],'customer record isolation '.$id);ckN(!str_contains(json_encode($v),'SYNTHETIC PRIVATE'),'customer output redacted');}
 $schedule=reqN($api,'/v1/professional-portal/schedule',$page,$pro);$jobs=array_column($schedule['items'],null,'id');$assignment=$jobs[$scheduled]['assignment_version'];
 foreach(['my-workday','my-quality','my-training'] as $id){$v=$pv($pr,$id,$page,$pro);$other=$pv($pr,$id,$page,$pro2);ckN(count($v['sources'][0]['evidence']['rows'])>=1&&$other['sources'][0]['evidence']['rows']===[],'professional record isolation '.$id);}
 $pv($pr,'my-supplies',['job_id'=>$scheduled,'assignment_version'=>$assignment],$pro);$pv($pr,'my-supplies',['job_id'=>$scheduled,'assignment_version'=>$assignment],$pro2,409);
 $tickets=$pv($pr,'my-site-tickets',$page+['site_id'=>$site],$pro);ckN(array_column($tickets['sources'][0]['evidence']['rows'],'id')===[$ticket]&&!str_contains(json_encode($tickets),'SYNTHETIC PRIVATE'),'supervisor scoped ticket redacted');$pv($pr,'my-site-tickets',$page+['site_id'=>$site],$pro2,404);
 foreach(SmartAILedger::TABLES as $table)if($table!=='policy_events')ckN((int)$m->query("SELECT count(*) FROM core.smart_ai_$table")->fetchColumn()===0,'preview leaves '.$table.' empty');
 $prepare=fn($v,$p)=>$write(['intent'=>$v['intent'],'params'=>(object)$p,'policy_version'=>$v['policy_version'],'evidence_hash'=>$v['evidence_hash']]);
 $e=$preview('inventory-manager');$again=$preview('inventory-manager');ckN($e['evidence_hash']===$again['evidence_hash']&&$e['recommendation']===$again['recommendation'],'deterministic fingerprint');
 $body=$prepare($e,[]);$run=$call('prepare',$body,201);ckN($call('prepare',$body)['id']===$run['id'],'prepare replay');$call('prepare',array_replace($body,['evidence_hash'=>str_repeat('0',64)]),409);
 $review=fn($v,$decision='approved')=>$write(['run_id'=>$v['id'],'decision'=>$decision,'expected_review_id'=>null,'evidence_hash'=>$v['evidence_hash']]);
 $call('review',array_replace($review($run),['confirmed'=>false]),400);$call('review',array_replace($review($run),['evidence_hash'=>str_repeat('0',64)]),409);
 ckN($call('run-get',['run_id'=>$run['id']])['freshness']==='current','read revalidates evidence');
 $rv=$review($run);$result=$call('review',$rv,201);ckN($result['state']==='approved'&&!$result['commercial_action_authorized'],'approval is acknowledgment only');ckN($call('review',$rv)['state']==='approved','review replay');
 $fb=$write(['run_id'=>$run['id'],'useful'=>true]);$feedback=$call('feedback',$fb,201);ckN(!$feedback['learning_enabled']&&$call('feedback',$fb)['id']===$feedback['id'],'immutable feedback no learning');
 $call('feedback',$write(['run_id'=>$run['id'],'useful'=>false]),409);
 $ep=$preview('home-dna',['id'=>$pid]);$peer=$preview('home-dna',['id'=>$peerProperty]);ckN($peer['evidence_hash']!==$ep['evidence_hash'],'same room count and revision cannot substitute another property');$call('prepare',array_replace($prepare($ep,['id'=>$pid]),['params'=>(object)['id'=>$peerProperty]]),409);$homeRun=$call('prepare',$prepare($ep,['id'=>$pid]),201);
 reqN($api,'/v1/admin/home-dna/revise',['id'=>$pid,'expected_revision'=>1,'profile'=>array_replace($profile,['label'=>'SYNTHETIC PRIVATE UPDATED LABEL'])],$o,200);
 ckN($call('run-get',['run_id'=>$homeRun['id']])['freshness']==='stale','source revision invalidation');$call('review',$review($homeRun),409);ckN($call('run-get',['run_id'=>$homeRun['id']])['state']==='stale','staleness recorded');
 $e=$preview('inventory-manager');$race=$call('prepare',$prepare($e,[]),201);$children=[];
 for($i=0;$i<2;$i++){$proc=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('race child');stream_set_timeout($pipes[1],20);fwrite($pipes[0],json_encode(['token'=>$o,'body'=>$review($race)],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);$children[]=[$proc,$pipes[0],$pipes[1]];}
 $statuses=[];try{foreach($children as [$proc,$in,$out])ckN(trim((string)fgets($out))==='ready','review contender ready');foreach($children as [$proc,$in,$out]){fwrite($in,"go\n");fflush($in);fclose($in);}foreach($children as [$proc,$in,$out])$statuses[]=json_decode(trim((string)fgets($out)),true,16,JSON_THROW_ON_ERROR)['status'];}finally{foreach($children as [$proc,$in,$out]){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);ckN(proc_close($proc)===0,'review contender exit');}}
 sort($statuses);ckN($statuses===[201,409],'concurrent review exactly one');
 $neg=$preview('inventory-manager');$negative=$call('prepare',$prepare($neg,[]),201);$call('review',$review($negative,'rejected'),201);$call('feedback',$write(['run_id'=>$negative['id'],'useful'=>false]),201);ckN($call('run-get',['run_id'=>$negative['id']])['feedback']===false,'negative feedback distinct from absent feedback');
 $e=$preview('inventory-manager');$paused=$call('prepare',$prepare($e,[]),201);$call('policy-event',$policyWrite(1,false),201);$preview('inventory-manager',[],409);reqN($api,$cu.'catalog',[],$customer,409);$call('review',$review($paused),409);$call('policy-event',$policyWrite(2,true),201);
 reqN($api,$enterprise.'access-event',$write(['site_id'=>$site,'professional_account_id'=>$pa['account_id'],'kind'=>'revoke','expires_at'=>null]),$o,201);$pv($pr,'my-site-tickets',$page+['site_id'=>$site],$pro,404);
 reqN($api,'/v1/admin/customer-portal/revoke',['account_id'=>$ca['account_id']],$o);reqN($api,$cu.'catalog',[],$customer,401);
 reqN($api,'/v1/admin/professional-portal/revoke',['account_id'=>$pa['account_id']],$o);reqN($api,$pr.'catalog',[],$pro,401);
 $call('policy-get');$call('run-list',$page);$call('dashboard',['from'=>$from,'through'=>$today]);
 foreach($legacy as $table=>[$sort,$hash])if($table!=='home_revisions')ckN(digestN($m,$table,$sort)===$hash,'prior '.$table.' unchanged');
 foreach(SmartAILedger::TABLES as $table){deniedN(fn()=>$r->exec("DELETE FROM core.smart_ai_$table"),'runtime delete denied '.$table,['42501']);deniedN(fn()=>$r->exec("UPDATE core.smart_ai_$table SET owner_id=owner_id"),'runtime update denied '.$table,['42501']);}
 ckN($m->query("SELECT core.smart_ai_safe_json('{\"email\":\"SYNTHETIC PRIVATE\"}'::jsonb)")->fetchColumn()===false,'DB rejects personal keys');
 $gw=getenv('HOME_DNA_GATEWAY');ckN(is_string($gw)&&$gw!=='','private gateway configured');$url='http://'.$gw.':8080';ckN(httpN($url,'/api'.$ad.'catalog',[],$o,'https://external.invalid')[0]===403,'gateway origin denied');$h=httpN($url,'/api'.$ad.'catalog',[],$o);ckN($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway no-store');
 $hashes=[];foreach(SmartAILedger::TABLES as $t){$table='smart_ai_'.$t;$hashes[$table]=digestN($m,$table);ckN((int)$backup->query("SELECT count(*) FROM core.$table")->fetchColumn()>0,'backup populated '.$table);ckN(!(bool)$m->query("SELECT EXISTS(SELECT 1 FROM core.$table x WHERE to_jsonb(x)::text LIKE '%SYNTHETIC PRIVATE%')")->fetchColumn(),'stored evidence redacted '.$table);}
 ckN(quietN(['php',__DIR__.'/../bin/backup.php','smart-ai-orchestration.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated Smart AI backup');
 $admin=Database::connect('admin');$admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckN(quietN(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/smart-ai-orchestration.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated Smart AI restore');$rest=Database::connect('admin','core_restore');foreach($hashes as $table=>$h)ckN(digestN($rest,$table)===$h,'restored '.$table.' digest');unlink('/lab-backups/smart-ai-orchestration.dump');
 reqN($api,'/v1/auth/logout',[],$o);reqN($api,$ad.'catalog',[],$o,401);echo "$n smart ai orchestration assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,'Smart AI failure: '.($e instanceof PDOException?'SQLSTATE '.$e->getCode():$e->getMessage())."\n");exit(1);}
