<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger,AutomationPolicy,AutomationLedger,SkillRegistry};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckK(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Automation: $label\n";}
function uuidK():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function reqK(Api $api,string $path,array $body,string $token,int $status=200,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$v]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$body,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));ckK($s===$status,"$path expected $status got $s");return $v;
}
function httpK(string $url,string $path,array $body,string $token,string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close','Authorization: Bearer '.$token];
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);
 if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$meta['wrapper_data'],$raw];
}
function quietK(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function digestK(PDO $p,string $table,string $sort='id'):string{return $p->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$table x")->fetchColumn();}
function deniedK(callable $fn,string $label,array $states=['23514','23503','23505','42501']):void{try{$fn();throw new RuntimeException('Forbidden write accepted: '.$label);}catch(PDOException $e){ckK(in_array($e->getCode(),$states,true),$label);}}
if(($argv[1]??'')==='--race'){
 // Preserve JSON object identity, especially empty params {}, across the process boundary.
 $a=json_decode((string)fgets(STDIN),false,16,JSON_THROW_ON_ERROR);
 if(!$a instanceof stdClass||!$a->body instanceof stdClass||!$a->body->params instanceof stdClass||!is_string($a->token))exit(2);
 $api=new Api(Database::connect());echo "ready\n";flush();
 if(trim((string)fgets(STDIN))!=='go')exit(3);
 [$s,$v]=$api->handle('POST','/v1/admin/automation/execute',[],'Bearer '.$a->token,'application/json',json_encode($a->body,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));echo json_encode(['status'=>$s,'task'=>$v['task_id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$l=new AutomationLedger($r);$backup=Database::connect('backup');$registry=new SkillRegistry();
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckK($owner>0,'canonical owner');$o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));$tokens=[];foreach(['owner','staff','viewer'] as $role){$email='automation-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=reqK($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'')['token'];}
 $ad='/v1/admin/automation/';$call=fn($action,$a=[],$s=200)=>reqK($api,$ad.$action,$a,$o,$s);$today=FinanceLedger::today();$from=FinanceLedger::shift($today,-1);
 $catalog=$call('catalog');ckK(count($catalog['skills'])===20&&count(array_filter($catalog['skills'],fn($v)=>$v['handler']!==null))===10&&$catalog['manifest_hash']===$registry->hash&&!$catalog['scheduler_enabled'],'exact 20 skills, ten executable and no scheduler');
 ckK(array_column($catalog['skills'],'id')===array_merge(SkillRegistry::DEVELOPMENT,SkillRegistry::BUSINESS),'stable manifest order');
 $bad=json_decode(file_get_contents(__DIR__.'/../src/skills-v1.json'),true,8,JSON_THROW_ON_ERROR);$bad['skills'][0]['handler']='system';
 try{new SkillRegistry(json_encode($bad,JSON_THROW_ON_ERROR));throw new LogicException('invalid manifest accepted');}catch(InvalidArgumentException|RuntimeException $e){ckK(true,'manifest rejects arbitrary handler');}
 $bad['skills'][0]=$bad['skills'][1];try{new SkillRegistry(json_encode($bad,JSON_THROW_ON_ERROR));throw new LogicException('duplicate manifest accepted');}catch(InvalidArgumentException|RuntimeException $e){ckK(true,'manifest rejects duplicate ID');}
 ckK(AutomationPolicy::hash((object)['z'=>1,'a'=>(object)['y'=>2,'b'=>3]])===AutomationPolicy::hash((object)['a'=>(object)['b'=>3,'y'=>2],'z'=>1]),'canonical nested object digest');
 ckK(AutomationPolicy::hash((object)[])!==AutomationPolicy::hash([]),'empty object distinct from array');
 reqK($api,$ad.'catalog',[],'',401);foreach($tokens as $t)reqK($api,$ad.'catalog',[],$t,403);
 reqK($api,$ad.'catalog',[],$o,405,'GET');reqK($api,$ad.'catalog',[],$o,415,'POST',[],'text/plain');reqK($api,$ad.'catalog',[],$o,400,'POST',['x'=>1]);
 reqK($api,$ad.'shell',[],$o,404);$call('catalog',['unexpected'=>true],400);
 [$oversize]=$api->handle('POST',$ad.'preview',[],'Bearer '.$o,'application/json',str_repeat('x',16385));ckK($oversize===413,'existing request size cap');
 $call('preview',['skill'=>'saas-architect','params'=>(object)[]],400);$call('preview',['skill'=>'system','params'=>(object)[]],400);$call('preview',['skill'=>'inventory-manager','params'=>[]],400);$call('preview',['skill'=>'inventory-manager','params'=>(object)['url'=>'https://example.invalid']],400);
 // Fixtures use the existing real module APIs, never fake handler responses.
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic automation customer') RETURNING id")->fetchColumn();
 $team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic automation crew','Contractor') RETURNING id")->fetchColumn();
 $profile=['label'=>'Synthetic automation property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $pid=reqK($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidK(),'profile'=>$profile],$o,201)['id'];
 $pa=reqK($api,'/v1/admin/professional-portal/issue',['team_id'=>$team],$o,201);$pro=reqK($api,'/v1/professional-portal/login',['credential'=>$pa['credential']],'')['token'];reqK($api,$ad.'catalog',[],$pro,401);
 $ca=reqK($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$o,201);$customer=reqK($api,'/v1/customer-portal/login',['credential'=>$ca['credential']],'')['token'];reqK($api,$ad.'catalog',[],$customer,401);
 reqK($api,'/v1/customer-portal/submit',['kind'=>'property','target_id'=>null,'label'=>'Private fixture label','desired_date'=>null,'request_key'=>uuidK()],$customer,201);
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();ckK($policy>0,'current profit policy fixture');
 $quoteParams=['property_id'=>$pid,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null];
 $quote=reqK($api,'/v1/admin/smart-quote/save',$quoteParams+['request_key'=>uuidK()],$o,201);ckK($quote['result']['decision']==='eligible_for_review','eligible quote');
 $local=reqK($api,'/v1/admin/service-areas/manual',['state'=>'NH','name'=>'Manchester'],$o,201)['key'];$area=$m->query('SELECT revision,base_lat,base_lon FROM core.service_area WHERE singleton')->fetch();
 reqK($api,'/v1/admin/smart-booking/save-capacity',['team_id'=>$team,'expected_revision'=>0,'config'=>['crew'=>1,'weekdays'=>[1,2,3,4,5,6,7],'work_start'=>420,'work_end'=>1080,'break_start'=>720,'break_end'=>780,'buffer_minutes'=>5]],$o,201);
 $bookingParams=['quote_id'=>$quote['id'],'start_date'=>'2090-04-02','start_minute'=>540,'count'=>1,'team_ids'=>[$team],'state'=>'NH','locality_key'=>$local,'area_revision'=>(int)$area['revision'],'route'=>['mode'=>'manual','out_minutes'=>20,'in_minutes'=>20,'out_tenths'=>100,'in_tenths'=>100,'destination_lat'=>(float)$area['base_lat'],'destination_lon'=>(float)$area['base_lon']],'replace_id'=>null];
 $lead=reqK($api,'/v1/leads',['name'=>'Synthetic automation logistics','email'=>'automation-logistics@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning'],$o,201)['id'];
 reqK($api,'/v1/admin/leads/'.$lead.'/transition',['expected_status'=>'new','status'=>'contacted'],$o);reqK($api,'/v1/admin/leads/'.$lead.'/convert',['expected_status'=>'contacted'],$o,201);
 $estimate=reqK($api,'/v1/admin/estimates',['lead_id'=>$lead,'version'=>1,'rooms'=>[['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0]],'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','estimated_price'=>120],$o,201)['id'];
 reqK($api,'/v1/admin/estimates/'.$estimate.'/transition',['expected_status'=>'draft','status'=>'requested'],$o);reqK($api,'/v1/admin/estimates/'.$estimate.'/transition',['expected_status'=>'requested','status'=>'accepted'],$o);
 $job=reqK($api,'/v1/admin/jobs',['estimate_id'=>$estimate],$o,201)['id'];$ctxArgs=['job_id'=>$job,'start_date'=>'2090-04-03','days'=>1];$ctx=reqK($api,'/v1/admin/logistics/context',$ctxArgs,$o);
 $legs=array_map(fn($leg)=>$leg+['minutes'=>20,'tenths_mile'=>100],$ctx['required_legs']);$logisticsParams=$ctxArgs+['context_revision'=>$ctx['context_revision'],'planning'=>['state'=>'NH','work_start'=>480,'work_end'=>1020,'lunch_start'=>720,'lunch_end'=>750,'buffer_minutes'=>10,'cost_cents_per_mile'=>70,'legs'=>$legs]];
 $legacy=[];foreach(['pricing_versions','leads','jobs','schedules','job_assignments','estimates','home_properties','home_revisions','profit_policies','smart_quotes','booking_capacity','booking_series','booking_slots','portal_requests','professional_events','quality_inspections','quality_events','finance_documents','finance_entries','inventory_moves','inventory_orders','academy_enrollments','academy_attempts','academy_certificates'] as $table){$sort=match($table){'home_revisions'=>'property_id,revision', 'profit_policies'=>'owner_id,version','booking_capacity'=>'owner_id,team_id,revision','booking_slots'=>'series_id,ordinal','job_assignments'=>'job_id',default=>'id'};$legacy[$table]=[$sort,digestK($m,$table,$sort)];}
 $preview=fn($skill,$p,$s=200)=>$call('preview',['skill'=>$skill,'params'=>(object)$p],$s);
 $home=$preview('home-dna',['id'=>$pid]);ckK($home['summary']['metrics']===['revision'=>1,'room_count'=>1]&&$home['summary']['redacted']&&!str_contains(json_encode($home),'Synthetic automation property'),'home projection redacted');
 $qv=$preview('smart-quote',$quoteParams);ckK($qv['summary']['metrics']['proposed_price_cents']===$quote['result']['proposed_price_cents']&&!$qv['summary']['booking_authorized'],'canonical quote preview');
 $directLogistics=reqK($api,'/v1/admin/logistics/recommend',$logisticsParams,$o);$lv=$preview('smart-logistics',$logisticsParams);ckK($lv['summary']['metrics']['recommendation_count']===count($directLogistics['recommendations'])&&$lv['summary']['option_hash']===AutomationPolicy::hash($directLogistics['recommendations'])&&$lv['summary']['metrics']['best_extra_travel_minutes']===($directLogistics['recommendations'][0]['extra_travel_minutes']??null)&&!$lv['summary']['traffic_live'],'real logistics preview equals canonical recommendations and no live traffic claim');
 $directBooking=reqK($api,'/v1/admin/smart-booking/preview',$bookingParams,$o);$bv=$preview('smart-booking',$bookingParams);ckK($bv['summary']['metrics']['price_cents']===$quote['result']['proposed_price_cents']&&$bv['summary']['metrics']['option_count']===count($directBooking['options'])&&$bv['summary']['option_hash']===AutomationPolicy::hash([$directBooking['options'],$directBooking['rejected']])&&!$bv['summary']['booking_authorized'],'real booking preview equals canonical options');
 $directQuality=reqK($api,'/v1/admin/quality/metrics',['days'=>30],$o);$quality=$preview('quality-inspector',['days'=>30]);ckK(!$quality['summary']['partial']&&$quality['summary']['metrics']['inspections']===$directQuality['inspections']&&$quality['summary']['metrics']['rework_count']===$directQuality['rework_count'],'quality aggregate equals existing report');
 $directFinance=reqK($api,'/v1/admin/finance/report',['from'=>$from,'through'=>$today],$o);$finance=$preview('finance-analyst',['from'=>$from,'through'=>$today]);ckK($finance['summary']['currency']==='USD'&&$finance['summary']['metrics']['profit_cents']===$directFinance['pnl']['profit_cents']&&$finance['summary']['metrics']['margin_bps']===$directFinance['pnl']['margin_bps']&&!$finance['summary']['accounting_certified'],'finance USD aggregate equals existing report');
 $directInventory=reqK($api,'/v1/admin/inventory/report',[],$o);$inventory=$preview('inventory-manager',[]);ckK($inventory['summary']['metrics']['low_stock_count']===$directInventory['low_stock_count']&&$inventory['summary']['metrics']['inventory_value_cents']===$directInventory['inventory_value_cents'],'inventory aggregate equals existing report');
 $directAcademy=reqK($api,'/v1/admin/academy/report',[],$o);$academy=$preview('academy-coach',[]);ckK($academy['summary']['metrics']['courses']===$directAcademy['metrics']['courses']&&$academy['summary']['metrics']['courses']>=10&&$academy['summary']['metrics']['recommendation_count']===count($directAcademy['recommendations'])&&!$academy['summary']['employment_decisions_authorized'],'academy aggregate equals existing report');
 $cv=$preview('customer-experience',['client_id'=>$client,'after_id'=>0,'limit'=>25]);ckK($cv['summary']['metrics']['property']===1&&!str_contains(json_encode($cv),'Private fixture label'),'customer page redacted');
 $partial=$preview('customer-experience',['client_id'=>$client,'after_id'=>0,'limit'=>1]);ckK($partial['summary']['partial'],'full page is partial');$call('prepare',['request_key'=>uuidK(),'skill'=>'customer-experience','params'=>(object)['client_id'=>$client,'after_id'=>0,'limit'=>1]],409);
 $bi=$preview('business-intelligence',['from'=>$from,'through'=>$today,'days'=>30]);ckK($bi['summary']['metrics']['inventory']===$inventory['summary']['metrics']&&$bi['summary']['non_atomic_sources'],'integrated read-only summaries');
 foreach(AutomationLedger::TABLES as $t)ckK((int)$m->query("SELECT count(*) FROM core.automation_$t")->fetchColumn()===0,'dry run does not write '.$t);
 // Manual approval, repeated writes, mismatched parameters, cancellation and task resolution.
 $prepare=['request_key'=>uuidK(),'skill'=>'inventory-manager','params'=>(object)[]];$run=$call('prepare',$prepare,201);$id=$run['id'];ckK($run['state']==='prepared'&&$run['task_id']===null&&$run['snapshot_hash']===$inventory['snapshot_hash'],'prepared pinned evidence');
 ckK($call('prepare',$prepare)['id']===$id,'prepare replay');$call('prepare',array_replace($prepare,['skill'=>'academy-coach']),409);
 $transition=fn(array $v)=>['request_key'=>uuidK(),'run_id'=>$v['id'],'snapshot_hash'=>$v['snapshot_hash'],'confirmed'=>true];
 $call('execute',$transition($run)+['params'=>(object)[]],409);$call('approve',array_replace($transition($run),['confirmed'=>false]),400);$call('approve',array_replace($transition($run),['snapshot_hash'=>str_repeat('0',64)]),409);
 deniedK(fn()=>$l->insert('tasks',['owner_id'=>$owner,'run_id'=>$id]),'database rejects task before approval',['23514']);
 $ap=$transition($run);$approved=$call('approve',$ap,201);ckK($approved['state']==='approved'&&$call('approve',$ap)['state']==='approved','explicit approval and replay');
 $call('execute',$transition($run)+['params'=>(object)['extra'=>1]],409);
 $ex=$transition($run)+['params'=>(object)[]];$done=$call('execute',$ex,201);ckK($done['state']==='executed'&&$done['task_id']>0&&!$done['business_write_authorized'],'one internal review task');
 ckK($call('execute',$ex)['task_id']===$done['task_id'],'execute replay same task');$call('execute',$transition($run)+['params'=>(object)[]],409);
 $call('resolve',$transition($run),201);ckK($call('run-get',['run_id'=>$id])['state']==='resolved','internal task resolved');
 $cancel=$call('prepare',['request_key'=>uuidK(),'skill'=>'home-dna','params'=>(object)['id'=>$pid]],201);$call('cancel',$transition($cancel),201);$call('approve',$transition($cancel),409);
 // Rule version and state are pinned; null/partial values never trigger a rule.
 $config=(object)['skill'=>'inventory-manager','metric'=>'low_stock_count','operator'=>'gte','threshold'=>0,'params'=>(object)[]];
 $create=['request_key'=>uuidK(),'name'=>'Stock review test','config'=>$config,'confirmed'=>true];$rule=$call('rule-create',$create,201)['id'];ckK($call('rule-create',$create)['id']===$rule,'rule replay');
 $call('rule-create',array_replace($create,['name'=>'Different']),409);$call('rule-create',array_replace($create,['request_key'=>uuidK(),'config'=>(object)array_replace((array)$config,['metric'=>'php_exec'])]),400);
 $call('rule-create',array_replace($create,['request_key'=>uuidK(),'config'=>(object)array_replace((array)$config,['threshold'=>1.5])]),400);
 $call('rule-create',array_replace($create,['request_key'=>uuidK(),'config'=>(object)array_replace((array)$config,['params'=>(object)['client_id'=>$client]])]),400);
 $list=fn()=>array_column($call('rule-list',['after_id'=>0,'limit'=>50])['items'],null,'id');
 ckK(!$list()[$rule]['enabled'],'rule starts disabled');$batch=['request_key'=>uuidK(),'rule_ids'=>[$rule]];ckK($call('evaluate',$batch)['items'][0]['status']==='inactive','disabled rule cannot prepare');
 $state=fn($v,$enable)=>['request_key'=>uuidK(),'rule_id'=>$v['id'],'expected_version'=>$v['version'],'expected_state_id'=>$v['state_id'],'enabled'=>$enable,'confirmed'=>true];
 $enable=$state($list()[$rule],true);$call('rule-state',$enable,201);$call('rule-state',$enable);$call('rule-state',array_replace($enable,['request_key'=>uuidK()]),409);
 $matched=$call('evaluate',$batch);$rid=$matched['items'][0]['run_id'];ckK($matched['items'][0]['status']==='prepared'&&$call('evaluate',$batch)['items'][0]['run_id']===$rid,'matched rule replay stable');
 $rr=$call('run-get',['run_id'=>$rid]);ckK($rr['rule_id']===$rule&&$rr['state']==='prepared','rule reference pinned');$call('approve',$transition($rr),201);
 $v2=['request_key'=>uuidK(),'rule_id'=>$rule,'expected_version'=>1,'config'=>(object)array_replace((array)$config,['threshold'=>-1]),'confirmed'=>true];$call('rule-version',$v2,201);$call('rule-version',$v2);$call('rule-version',array_replace($v2,['request_key'=>uuidK()]),409);
 $stale=$transition($rr)+['params'=>null];$call('execute',$stale,409);$call('execute',$stale,409);ckK($call('run-get',['run_id'=>$rid])['state']==='stale'&&$call('run-get',['run_id'=>$rid])['task_id']===null,'version change invalidates approved run');
 $fresh=$call('evaluate',['request_key'=>uuidK(),'rule_ids'=>[$rule]])['items'][0]['run_id'];$fr=$call('run-get',['run_id'=>$fresh]);$call('approve',$transition($fr),201);$call('rule-state',$state($list()[$rule],false),201);$call('rule-state',$state($list()[$rule],true),201);
 $call('execute',$transition($fr)+['params'=>null],409);ckK($call('run-get',['run_id'=>$fresh])['state']==='stale','disable/re-enable invalidates old run');
 $ruleRun=$call('evaluate',['request_key'=>uuidK(),'rule_ids'=>[$rule]])['items'][0]['run_id'];$rr=$call('run-get',['run_id'=>$ruleRun]);$call('approve',$transition($rr),201);$dr=$call('execute',$transition($rr)+['params'=>null],201);ckK($dr['task_id']>0,'rule execute uses stored non-identifying config');
 $none=$call('rule-create',['request_key'=>uuidK(),'name'=>'No match rule','config'=>(object)array_replace((array)$config,['operator'=>'lt','threshold'=>0]),'confirmed'=>true],201)['id'];$call('rule-state',$state($list()[$none],true),201);
 ckK($call('evaluate',['request_key'=>uuidK(),'rule_ids'=>[$none]])['items'][0]['status']==='not_matched','nonmatching rule creates no task');
 $call('evaluate',['request_key'=>uuidK(),'rule_ids'=>array_fill(0,6,$rule)],400);$call('evaluate',['request_key'=>uuidK(),'rule_ids'=>[$rule,$rule]],400);$call('rule-list',['after_id'=>0,'limit'=>51],400);
 ckK(AutomationPolicy::matches(['metric'=>'margin_bps','operator'=>'lt','threshold'=>0],['metrics'=>['margin_bps'=>null],'partial'=>false])===null,'unavailable margin is not invented zero');
 ckK(AutomationPolicy::matches(['metric'=>'low_stock_count','operator'=>'gte','threshold'=>0],['metrics'=>['low_stock_count'=>100],'partial'=>true])===null,'partial report cannot trigger');
 // Concurrent real API execution: exactly one task despite two independent connections.
 $race=$call('prepare',['request_key'=>uuidK(),'skill'=>'inventory-manager','params'=>(object)[]],201);$call('approve',$transition($race),201);$children=[];
 for($i=0;$i<2;$i++){
  $body=$transition($race)+['params'=>(object)[]];$proc=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
  if(!is_resource($proc))throw new RuntimeException('race child');
  stream_set_timeout($pipes[1],20);
  fwrite($pipes[0],json_encode(['token'=>$o,'body'=>$body],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)."\n");fflush($pipes[0]);
  $children[]=[$proc,$pipes[0],$pipes[1]];
 }
 $statuses=[];$tasks=[];
 try{
  foreach($children as [$proc,$in,$out])ckK(trim((string)fgets($out))==='ready','parallel contender ready with intact object');
  // Release both independent connections only after both have reached the barrier.
  foreach($children as [$proc,$in,$out]){fwrite($in,"go\n");fflush($in);fclose($in);}
  foreach($children as [$proc,$in,$out]){
   $v=json_decode(trim((string)fgets($out)),true,16,JSON_THROW_ON_ERROR);
   $statuses[]=$v['status'];if($v['status']===201)$tasks[]=$v['task'];
  }
 }finally{
  foreach($children as [$proc,$in,$out]){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);ckK(proc_close($proc)===0,'parallel child finished');}
 }
 sort($statuses);$count=(int)$m->query('SELECT count(*) FROM core.automation_tasks WHERE run_id='.(int)$race['id'])->fetchColumn();
 echo 'Concurrent API results: '.json_encode(['statuses'=>$statuses,'task_count'=>$count],JSON_THROW_ON_ERROR)."\n";
 ckK($statuses===[201,409]&&$count===1&&count($tasks)===1&&is_int($tasks[0])&&$tasks[0]>0,'concurrent execution exactly one task');
 ckK($call('run-get',['run_id'=>$race['id']])['task_id']===$tasks[0],'winning response equals persisted internal task');
 // All automation actions so far left earlier business tables byte-for-byte unchanged.
 foreach($legacy as $table=>[$sort,$hash])ckK(digestK($m,$table,$sort)===$hash,'prior '.$table.' unchanged');
 // Real source change (explicit fixture write by existing HomeDNA API, not automation).
 $hr=$call('prepare',['request_key'=>uuidK(),'skill'=>'home-dna','params'=>(object)['id'=>$pid]],201);$call('approve',$transition($hr),201);
 reqK($api,'/v1/admin/home-dna/revise',['id'=>$pid,'expected_revision'=>1,'profile'=>array_replace($profile,['label'=>'Synthetic revised property'])],$o,200);
 $revised=digestK($m,'home_revisions','property_id,revision');$call('execute',$transition($hr)+['params'=>(object)['id'=>$pid]],409);
 ckK($call('run-get',['run_id'=>$hr['id']])['state']==='stale'&&digestK($m,'home_revisions','property_id,revision')===$revised,'real changed source blocked without additional write');
 // Expiration fixture uses migrator only to set historical created_at, runtime cannot set timestamps.
 $expired=$m->prepare("INSERT INTO core.automation_runs(owner_id,skill,skill_version,manifest_hash,params_hash,snapshot,snapshot_hash,request_key,payload_hash,created_at) SELECT owner_id,skill,skill_version,manifest_hash,params_hash,snapshot,snapshot_hash,?, ?, now()-interval '16 minutes' FROM core.automation_runs WHERE id=? RETURNING id");$expired->execute([uuidK(),str_repeat('e',64),$id]);$eid=(int)$expired->fetchColumn();$er=$call('run-get',['run_id'=>$eid]);ckK(!$er['fresh'],'expiry from immutable server timestamp');$call('approve',$transition($er),409);ckK($call('run-get',['run_id'=>$eid])['state']==='stale','expired approval rejected');
 deniedK(fn()=>$l->insert('run_events',['owner_id'=>$owner,'run_id'=>$eid,'kind'=>'executed','request_key'=>uuidK(),'payload_hash'=>str_repeat('a',64)]),'database rejects forged transition',['23514']);
 $other=(int)$m->query("SELECT id FROM core.users WHERE email='automation-owner@example.invalid'")->fetchColumn();
 deniedK(fn()=>$l->insert('rules',['owner_id'=>$other,'name'=>'Wrong owner','request_key'=>uuidK(),'payload_hash'=>str_repeat('a',64)]),'database rejects wrong owner',['23514']);
 foreach(AutomationLedger::TABLES as $t){deniedK(fn()=>$r->exec("DELETE FROM core.automation_$t"),'runtime delete denied '.$t,['42501']);deniedK(fn()=>$r->exec("UPDATE core.automation_$t SET owner_id=owner_id"),'runtime update denied '.$t,['42501']);}
 $page=$call('run-list',['after_id'=>0,'limit'=>1]);ckK(count($page['items'])===1&&is_int($page['next_after_id']),'bounded run pagination');
 $gw=getenv('HOME_DNA_GATEWAY');ckK(is_string($gw)&&$gw!=='','private gateway configured');$url='http://'.$gw.':8080';ckK(httpK($url,'/api'.$ad.'catalog',[],$o,'https://external.invalid')[0]===403,'gateway CSRF');$h=httpK($url,'/api'.$ad.'catalog',[],$o);ckK($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway no-store');ckK(httpK($url,'/api'.$ad.'preview',['skill'=>'inventory-manager','params'=>(object)[]],$tokens['staff'])[0]===403,'gateway staff denied');
 $typed=httpK($url,'/api'.$ad.'rule-list',['after_id'=>0,'limit'=>50],$o);ckK($typed[0]===200,'gateway rule list');$typedData=json_decode($typed[3],false,32,JSON_THROW_ON_ERROR);$typedRules=array_column($typedData->items,null,'id');ckK(isset($typedRules[$rule])&&$typedRules[$rule]->params instanceof stdClass&&json_encode($typedRules[$rule]->params,JSON_THROW_ON_ERROR)==='{}','gateway preserves empty rule params object');
 // Assert the actual rejected response body over the private HTTP gateway as well.
 $staleHttp=httpK($url,'/api'.$ad.'execute',$stale,$o);ckK($staleHttp[0]===409&&$staleHttp[1]===['error'=>'Review current evidence again']&&in_array('Cache-Control: no-store',$staleHttp[2],true),'gateway stale execute returns complete conflict JSON and no-store');
 $staleView=httpK($url,'/api'.$ad.'run-get',['run_id'=>$stale['run_id']],$o);ckK($staleView[0]===200&&$staleView[1]['state']==='stale'&&$staleView[1]['task_id']===null,'gateway confirms stale run has no task');
 // Revocation is checked again at every transition.
 reqK($api,'/v1/auth/logout',[],$o);reqK($api,$ad.'catalog',[],$o,401);
 $hashes=[];foreach(AutomationLedger::TABLES as $t){$table='automation_'.$t;$hashes[$table]=digestK($m,$table);ckK((int)$backup->query("SELECT count(*) FROM core.$table")->fetchColumn()>0,'backup reads populated '.$table);}
 ckK(quietK(['php',__DIR__.'/../bin/backup.php','automation-skills.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated automation backup');
 $admin=Database::connect('admin');$admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckK(quietK(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/automation-skills.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated automation restore');
 $rest=Database::connect('admin','core_restore');foreach($hashes as $table=>$h)ckK(digestK($rest,$table)===$h,'restored '.$table.' digest');unlink('/lab-backups/automation-skills.dump');echo "$n automation skills assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Automation skills failure: ".$e->getMessage()."\n");exit(1);}
