<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger,RentalPolicy,RentalPlanner,RentalLedger};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckL(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Rental: $label\n";}
function uuidL():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function reqL(Api $api,string $path,array $a,string $t,int $code=200,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$v]=$api->handle($method,$path,$query,$t?'Bearer '.$t:'',$type,json_encode((object)$a,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));ckL($s===$code,"$path expected $code got $s");return $v;
}
function httpL(string $url,string $path,array $a,string $t,string $origin='http://127.0.0.1:8080'):array{
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Host: 127.0.0.1:8080\r\nOrigin: $origin\r\nContent-Type: application/json\r\nConnection: close\r\nAuthorization: Bearer $t",'content'=>json_encode((object)$a,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$m=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$m['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid HTTP response');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$m['wrapper_data']];
}
function quietL(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function digestL(PDO $p,string $t,string $sort='id'):string{return $p->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$t x")->fetchColumn();}
function denyL(callable $f,string $label,array $codes=['23503','23505','23514','42501']):void{try{$f();throw new LogicException('Forbidden DB write accepted');}catch(PDOException $e){ckL(in_array($e->getCode(),$codes,true),$label);}}
if(($argv[1]??'')==='--race'){
 $x=json_decode((string)fgets(STDIN),false,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();if(trim((string)fgets(STDIN))!=='go')exit(3);
 [$s,$v]=$api->handle('POST','/v1/admin/airbnb/stay-create',[],'Bearer '.$x->token,'application/json',json_encode($x->body,JSON_THROW_ON_ERROR));echo json_encode(['status'=>$s,'id'=>$v['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$p=Database::connect();$api=new Api($p);$l=new RentalLedger($p);$backup=Database::connect('backup');$owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckL($owner>0,'canonical owner');
 $o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));$tokens=[];foreach(['owner','staff','viewer'] as $role){$email='rental-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=reqL($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'')['token'];}
 $ad='/v1/admin/airbnb/';$call=fn($a,$v=[],$s=200)=>reqL($api,$ad.$a,$v,$o,$s);$get=fn($id)=>['id'=>$id,'finance_from'=>null,'finance_through'=>null,'logistics'=>null];
 $page=['after_id'=>0,'limit'=>50];reqL($api,$ad.'profile-list',$page,'',401);foreach($tokens as $t)reqL($api,$ad.'profile-list',$page,$t,403);
 reqL($api,$ad.'profile-list',$page,$o,405,'GET');reqL($api,$ad.'profile-list',$page,$o,415,'POST',[],'text/plain');reqL($api,$ad.'profile-list',$page,$o,400,'POST',['x'=>'1']);$call('unknown',[],404);
 $call('profile-list',['after_id'=>0,'limit'=>51],400);$call('profile-list',$page+['guest'=>'not collected'],400);
 [$s]=$api->handle('POST',$ad.'profile-create',[],'Bearer '.$o,'application/json',str_repeat('x',16385));ckL($s===413,'request cap retained');
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic rental owner') RETURNING id")->fetchColumn();$team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic rental crew','Contractor') RETURNING id")->fetchColumn();
 $home=['label'=>'Synthetic rental home','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $pid=reqL($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidL(),'profile'=>$home],$o,201)['id'];
 $pid2=reqL($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidL(),'profile'=>array_replace($home,['label'=>'Synthetic second rental'])],$o,201)['id'];
 $other=reqL($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidL(),'profile'=>$home],$tokens['owner'],201)['id'];
 $ca=reqL($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$o,201);$ct=reqL($api,'/v1/customer-portal/login',['credential'=>$ca['credential']],'')['token'];
 $pa=reqL($api,'/v1/admin/professional-portal/issue',['team_id'=>$team],$o,201);$pt=reqL($api,'/v1/professional-portal/login',['credential'=>$pa['credential']],'')['token'];
 reqL($api,$ad.'profile-list',$page,$ct,401);reqL($api,$ad.'profile-list',$page,$pt,401);
 $required=array_fill_keys(RentalPolicy::LINENS,2);$config=['home_revision'=>1,'checkin_minute'=>900,'checkout_minute'=>600,'cleaning_minutes'=>120,'buffer_minutes'=>30,'linen_required'=>(object)$required];
 $create=fn($p)=>['property_id'=>$p,'config'=>(object)$config,'request_key'=>uuidL(),'confirmed'=>true];$c=$create($pid);$call('profile-create',$create($other),404);
 $call('profile-create',array_replace($c,['confirmed'=>false]),400);$call('profile-create',array_replace($c,['config'=>(object)array_replace($config,['cleaning_minutes'=>0])]),400);
 $profile=$call('profile-create',$c,201);$rid=$profile['id'];ckL($call('profile-create',$c)['id']===$rid,'property idempotency');$call('profile-create',array_replace($c,['property_id'=>$pid2]),409);$call('profile-create',$create($pid),409);
 $r2=$call('profile-create',$create($pid2),201)['id'];ckL($call('profile-get',['id'=>$rid])['home_current'],'current Home DNA revision');
 $today=FinanceLedger::today();$d=FinanceLedger::shift($today,-7);$before=FinanceLedger::shift($d,-1);$after=FinanceLedger::shift($d,2);
 $wall=fn($d,$m)=>(object)['date'=>$d,'minute'=>$m];$stayArgs=fn($r,$a,$am,$b,$bm)=>['rental_id'=>$r,'channel'=>'airbnb','arrival'=>$wall($a,$am),'departure'=>$wall($b,$bm),'request_key'=>uuidL(),'confirmed'=>true];
 $sargs=$stayArgs($rid,$before,900,$d,600);$s1=$call('stay-create',$sargs,201);ckL($call('stay-create',$sargs)['id']===$s1['id'],'stay replay');ckL(!$s1['external_confirmation_verified'],'manual record only');
 $call('stay-create',$stayArgs($rid,$before,1000,$d,800),409);$s2=$call('stay-create',$stayArgs($rid,$d,900,$after,600),201);
 $call('stay-create',$stayArgs($rid,$d,700,$after,601),409);$call('stay-create',$stayArgs($r2,'2027-03-14',150,'2027-03-15',600),400);$call('stay-create',$stayArgs($r2,'2027-11-07',90,'2027-11-08',600),400);
 $call('stay-create',$stayArgs($r2,'2090-02-30',600,'2090-03-01',600),400);$call('stay-create',$stayArgs($r2,'2090-01-01',600,'2091-01-03',600),400);
 $boundary=$call('stay-create',$stayArgs($r2,'2090-04-01',900,'2090-04-02',600),201);$adj=$call('stay-create',$stayArgs($r2,'2090-04-02',600,'2090-04-03',600),201);ckL($adj['arrival_at']===$boundary['departure_at'],'half-open adjacent stays allowed');
 $planArgs=fn($id,$manual=null,$quote=null,$booking=null)=>['stay_id'=>$id,'manual_deadline'=>$manual,'quote_id'=>$quote,'booking'=>$booking];
 $preview=fn($args)=>$call('turnover-preview',$args);$prepare=fn($args,$v)=>$args+['preview_hash'=>$v['preview_hash'],'reviewed_at'=>$v['reviewed_at'],'request_key'=>uuidL(),'confirmed'=>true];
 $bad=$preview($planArgs($boundary['id']));ckL(!$bad['planning']['window']['feasible']&&$bad['planning']['window']['priority']==='conflict','adjacent reservation without time cannot prepare');$call('turnover-prepare',$prepare($planArgs($boundary['id']),$bad),409);
 $cancel=['stay_id'=>$adj['id'],'expected_version'=>1,'request_key'=>uuidL(),'confirmed'=>true];$call('stay-cancel',$cancel,201);$call('stay-cancel',$cancel);$call('stay-revise',['stay_id'=>$adj['id'],'expected_version'=>2,'arrival'=>$wall('2090-04-02',900),'departure'=>$wall('2090-04-03',600),'request_key'=>uuidL(),'confirmed'=>true],409);
 $missing=$preview($planArgs($boundary['id']));ckL($missing['planning']['window']['deadline_source']==='unknown'&&!$missing['planning']['window']['feasible'],'unknown next checkin requires owner deadline');
 $manual=$planArgs($boundary['id'],$wall('2090-04-02',900));$v=$preview($manual);ckL($v['planning']['window']['deadline_source']==='owner_manual'&&!$v['planning']['window']['same_day']&&$v['planning']['window']['available_minutes']===270,'manual target uses explicit buffer, not invented arrival');
 $expired=$prepare($manual,$v);$expired['reviewed_at']=time()-901;$call('turnover-prepare',$expired,409);
 $mturn=$call('turnover-prepare',$prepare($manual,$v),201);ckL($mturn['current_plan'],'manual plan created');
 $newNeighbor=$call('stay-create',$stayArgs($r2,'2090-04-02',900,'2090-04-03',600),201);ckL(!$call('turnover-get',$get($mturn['id']))['current_plan'],'new neighboring stay invalidates manual deadline');
 // Actual canonical quote and booking preview, not a confirmed booking.
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();$qargs=['property_id'=>$pid2,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'onetime','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null,'request_key'=>uuidL()];
 $quote=reqL($api,'/v1/admin/smart-quote/save',$qargs,$o,201);ckL($quote['result']['decision']==='eligible_for_review','canonical one-time quote');
 $local=reqL($api,'/v1/admin/service-areas/manual',['state'=>'NH','name'=>'Manchester'],$o,201)['key'];$area=$m->query('SELECT revision,base_lat,base_lon FROM core.service_area WHERE singleton')->fetch();
 reqL($api,'/v1/admin/smart-booking/save-capacity',['team_id'=>$team,'expected_revision'=>0,'config'=>['crew'=>1,'weekdays'=>[1,2,3,4,5,6,7],'work_start'=>420,'work_end'=>1080,'break_start'=>720,'break_end'=>780,'buffer_minutes'=>5]],$o,201);
 $bp=['quote_id'=>$quote['id'],'start_date'=>'2090-04-02','start_minute'=>630,'count'=>1,'team_ids'=>[$team],'state'=>'NH','locality_key'=>$local,'area_revision'=>(int)$area['revision'],'route'=>['mode'=>'manual','out_minutes'=>20,'in_minutes'=>20,'out_tenths'=>100,'in_tenths'=>100,'destination_lat'=>(float)$area['base_lat'],'destination_lon'=>(float)$area['base_lon']],'replace_id'=>null];
 $canonical=reqL($api,'/v1/admin/smart-booking/preview',$bp,$o);$qplan=$planArgs($boundary['id'],null,$quote['id'],(object)$bp);$qv=$preview($qplan);ckL($qv['planning']['quote']['price_cents']===$quote['result']['proposed_price_cents']&&$qv['planning']['window']['cleaning_minutes']===$quote['result']['onsite_minutes']&&$qv['planning']['booking']['source_hash']===RentalPolicy::hash($canonical)&&!$qv['planning']['booking']['booking_authorized'],'canonical quote and booking preview source');
 $qt=$call('turnover-prepare',$prepare($qplan,$qv),201);ckL($qt['planning']['supersedes']===$mturn['id'],'explicit reviewed replacement');
 $call('turnover-prepare',$prepare($qplan,$qv),409);
 // Create real existing scheduled job and matching Quality inspection via the lab APIs.
 $job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();
 $q=$m->prepare("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,?,?,'America/New_York')");$q->execute([$job,RentalPolicy::stamp(RentalPolicy::instant($wall($d,630))),RentalPolicy::stamp(RentalPolicy::instant($wall($d,750)))]);
 $m->exec("INSERT INTO core.job_assignments(job_id,team_id) VALUES ($job,$team)");
 $quality=reqL($api,'/v1/admin/quality/create',['job_id'=>$job,'property_id'=>$pid,'request_key'=>uuidL()],$o,201)['id'];
 $args=$planArgs($s1['id']);$pv=$preview($args);ckL($pv['planning']['window']['same_day']&&$pv['planning']['window']['available_minutes']===270&&$pv['planning']['window']['remaining_minutes']===150,'same-day turnover correct arithmetic');
 $beforeCounts=(int)$m->query('SELECT count(*) FROM core.rental_turnovers')->fetchColumn();$preview($args);ckL((int)$m->query('SELECT count(*) FROM core.rental_turnovers')->fetchColumn()===$beforeCounts,'preview read only');
 $prep=$prepare($args,$pv);$turn=$call('turnover-prepare',$prep,201);$tid=$turn['id'];ckL($call('turnover-prepare',$prep)['id']===$tid,'prepared plan replay');
 $ev=fn($v,$kind,$j=null,$i=null,$hash=null)=>['turnover_id'=>$v['id'],'kind'=>$kind,'expected_event_id'=>$v['last_event_id'],'job_id'=>$j,'inspection_id'=>$i,'evidence_hash'=>$hash,'request_key'=>uuidL(),'confirmed'=>true];
 $call('turnover-event',$ev($turn,'mark-ready',$job,$quality,$turn['readiness']['hash']),409);
 $call('turnover-event',$ev($qt,'attach-job',$job,$quality),409);$attach=$ev($turn,'attach-job',$job,$quality);
 $linked=$call('turnover-event',$attach,201);ckL($linked['state']==='service_linked'&&$linked['job_id']===$job&&!$linked['ready'],'linked authoritative job, not ready');$call('turnover-event',$attach);
 $call('turnover-event',$ev($linked,'mark-ready',$job,$quality,$linked['readiness']['hash']),409);
 $counts=[];foreach(RentalPolicy::LINENS as $cat)$counts[$cat]=(object)['clean'=>2,'dirty'=>0,'damaged'=>0,'missing'=>0];
 $short=$counts;$short['bath_towels']=(object)['clean'=>1,'dirty'=>1,'damaged'=>0,'missing'=>1];
 $linen=fn($v,$c)=>['turnover_id'=>$v['id'],'expected_check_id'=>$v['linen_check_id'],'counts'=>(object)$c,'request_key'=>uuidL(),'confirmed'=>true];
 $ln=$linen($linked,$short);$x=$call('linen-check',$ln,201);ckL(!$x['linen']['complete']&&$x['linen']['categories']['bath_towels']['shortage']===1,'linen shortfall blocks readiness');$call('linen-check',$ln);
 $call('linen-check',$linen($linked,$counts),409);$call('linen-check',$linen($x,array_replace($counts,['sheets'=>(object)['clean'=>-1,'dirty'=>0,'damaged'=>0,'missing'=>0]])),400);
 $ins=reqL($api,'/v1/admin/quality/get',['inspection_id'=>$quality],$o);$qe=fn($kind,$key=null,$result=null,$reason=null)=>['inspection_id'=>$quality,'request_key'=>uuidL(),'kind'=>$kind,'item_key'=>$key,'result'=>$result,'reason'=>$reason,'stars'=>null];
 foreach($ins['items'] as $i)reqL($api,'/v1/admin/quality/event',$qe('assess',$i['key'],'pass'),$o,201);
 reqL($api,'/v1/admin/quality/event',$qe('finalize'),$o,201);
 reqL($api,'/v1/admin/jobs/'.$job.'/transition',['expected_status'=>'scheduled','status'=>'active'],$o);reqL($api,'/v1/admin/jobs/'.$job.'/transition',['expected_status'=>'active','status'=>'completed'],$o);
 $x=$call('turnover-get',$get($tid));ckL(!$x['readiness']['eligible']&&in_array('linen_complete',$x['readiness']['blockers'],true),'finalized completed job still blocked by linen');
 $call('turnover-event',$ev($x,'mark-ready',$job,$quality,$x['readiness']['hash']),409);
 $x=$call('linen-check',$linen($x,$counts),201);ckL($x['readiness']['eligible']&&!$x['ready'],'all evidence eligible, owner confirmation still required');
 $legacy=[];foreach(['home_properties','home_revisions','smart_quotes','booking_series','booking_slots','jobs','schedules','job_assignments','quality_inspections','quality_events','finance_documents','finance_entries','inventory_moves','academy_enrollments','automation_runs','automation_tasks'] as $table){$sort=match($table){'home_revisions'=>'property_id,revision','booking_slots'=>'series_id,ordinal',default=>'id'};$legacy[$table]=[$sort,digestL($m,$table,$sort)];}
 $mark=$ev($x,'mark-ready',$job,$quality,$x['readiness']['hash']);$call('turnover-event',array_replace($mark,['evidence_hash'=>str_repeat('0',64)]),409);$ready=$call('turnover-event',$mark,201);ckL($ready['ready']&&$ready['late']&&$ready['state']==='ready'&&!$ready['guest_notified'],'owner readiness after deadline explicitly late');$call('turnover-event',$mark);
 foreach($legacy as $table=>[$sort,$hash])ckL(digestL($m,$table,$sort)===$hash,'prior '.$table.' unchanged');
 // Actual source change invalidates effective readiness even without a rental write.
 reqL($api,'/v1/admin/quality/event',$qe('reopen',null,null,'quality_review'),$o,201);
 $stale=$call('turnover-get',$get($tid));ckL(!$stale['ready']&&$stale['state']==='review_required','reopened inspection invalidates readiness');
 $rev=$call('turnover-event',$ev($stale,'revoke-ready'),201);ckL(!$rev['ready'],'explicit revoke retained');
 reqL($api,'/v1/admin/quality/event',$qe('finalize'),$o,201);
 $fresh=$call('turnover-get',$get($tid));$ready2=$call('turnover-event',$ev($fresh,'mark-ready',$job,$quality,$fresh['readiness']['hash']),201);ckL($ready2['ready'],'fresh inspection reviewed again');
 $x=$call('linen-check',$linen($ready2,$short),201);ckL(!$x['ready']&&$x['state']==='review_required','new linen check invalidates evidence hash');
 $actual=$call('turnover-get',array_replace($get($tid),['finance_from'=>$today,'finance_through'=>$today]));ckL($actual['finance']===null,'no finance postings is unavailable not zero');
 // Post an explicitly synthetic service invoice through the existing Finance module, not through rental.
 reqL($api,'/v1/admin/finance/issue',['request_key'=>uuidL(),'kind'=>'invoice','job_id'=>$job,'property_id'=>$pid,'quote_id'=>null,'category'=>'service','amount_cents'=>18000,'issued_on'=>$today,'due_on'=>$today],$o,201);
 reqL($api,'/v1/admin/finance/issue',['request_key'=>uuidL(),'kind'=>'bill','job_id'=>$job,'property_id'=>null,'quote_id'=>null,'category'=>'labor','amount_cents'=>7500,'issued_on'=>$today,'due_on'=>$today],$o,201);
 $actual=$call('turnover-get',array_replace($get($tid),['finance_from'=>$today,'finance_through'=>$today]));ckL($actual['finance']['revenue_cents']===18000&&$actual['finance']['expenses_cents']===7500&&$actual['finance']['profit_cents']===10500,'read actual posted cleaning profit, no lodging income');
 // Real candidate logistics input; not a confirmed property assignment.
 $lead=reqL($api,'/v1/leads',['name'=>'Synthetic rental route','email'=>'rental-route@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning'],$o,201)['id'];
 reqL($api,'/v1/admin/leads/'.$lead.'/transition',['expected_status'=>'new','status'=>'contacted'],$o);reqL($api,'/v1/admin/leads/'.$lead.'/convert',['expected_status'=>'contacted'],$o,201);
 $est=reqL($api,'/v1/admin/estimates',['lead_id'=>$lead,'version'=>1,'rooms'=>[['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0]],'service'=>'residential','frequency'=>'onetime','city'=>'Manchester','estimated_price'=>120],$o,201)['id'];
 reqL($api,'/v1/admin/estimates/'.$est.'/transition',['expected_status'=>'draft','status'=>'requested'],$o);reqL($api,'/v1/admin/estimates/'.$est.'/transition',['expected_status'=>'requested','status'=>'accepted'],$o);
 $candidate=reqL($api,'/v1/admin/jobs',['estimate_id'=>$est],$o,201)['id'];$rc=$m->query("SELECT client_id FROM core.jobs WHERE id=$candidate")->fetchColumn();$routeHome=reqL($api,'/v1/admin/home-dna/create',['client_id'=>(int)$rc,'request_key'=>uuidL(),'profile'=>$home],$o,201)['id'];
 $rr=$call('profile-create',$create($routeHome),201)['id'];$rs=$call('stay-create',$stayArgs($rr,'2090-05-01',900,'2090-05-02',600),201);$call('stay-create',$stayArgs($rr,'2090-05-02',900,'2090-05-03',600),201);
 $rp=$planArgs($rs['id']);$rt=$call('turnover-prepare',$prepare($rp,$preview($rp)),201);
 $ctxArgs=['job_id'=>$candidate,'start_date'=>'2090-05-02','days'=>1];$ctx=reqL($api,'/v1/admin/logistics/context',$ctxArgs,$o);$legs=array_map(fn($leg)=>$leg+['minutes'=>20,'tenths_mile'=>100],$ctx['required_legs']);$log=$ctxArgs+['context_revision'=>$ctx['context_revision'],'planning'=>['state'=>'NH','work_start'=>480,'work_end'=>1020,'lunch_start'=>720,'lunch_end'=>750,'buffer_minutes'=>10,'cost_cents_per_mile'=>70,'legs'=>$legs]];
 $direct=reqL($api,'/v1/admin/logistics/recommend',$log,$o);$lg=$call('turnover-get',array_replace($get($rt['id']),['logistics'=>(object)$log]));ckL($lg['logistics']['recommendation_count']===count($direct['recommendations'])&&!$lg['logistics']['property_match_verified']&&!$lg['logistics']['schedule_modified'],'canonical candidate logistics no property assignment');
 $call('turnover-get',array_replace($get($tid),['logistics'=>(object)$log]),409);
 // Owner-version changes and neighbor revisions invalidate current plans.
 $revise=['stay_id'=>$s2['id'],'expected_version'=>1,'arrival'=>$wall($d,960),'departure'=>$wall($after,600),'request_key'=>uuidL(),'confirmed'=>true];$call('stay-revise',$revise,201);$call('stay-revise',$revise);ckL(!$call('turnover-get',$get($tid))['current_plan'],'neighbor revision stale');
 $cfg=['rental_id'=>$r2,'expected_version'=>1,'config'=>(object)array_replace($config,['buffer_minutes'=>45]),'request_key'=>uuidL(),'confirmed'=>true];$call('profile-revise',$cfg,201);$call('profile-revise',$cfg);ckL(!$call('turnover-get',$get($qt['id']))['current_plan'],'profile revision stale');
 $call('turnover-event',$ev($call('turnover-get',$get($rt['id'])),'cancel'),201);ckL($call('turnover-get',$get($rt['id']))['state']==='cancelled','cancel without touching source job');
 $dash=$call('dashboard',['from'=>$before,'through'=>$after]);ckL($dash['properties']>=3&&$dash['inventory_is_company_wide']&&!$dash['external_sync'],'bounded calendar and inventory overview');$call('dashboard',['from'=>$before,'through'=>FinanceLedger::shift($before,31)],400);
 ckL(count($call('profile-list',['after_id'=>0,'limit'=>1])['items'])===1,'profile pagination');ckL(count($call('stay-list',$page+['rental_id'=>$rid])['items'])===2,'stay scope pagination');ckL(count($call('turnover-list',$page+['rental_id'=>$rid])['items'])===1,'turnover scope pagination');
 // Two independent connections contend on one property/stay interval.
 $children=[];for($i=0;$i<2;$i++){$body=$stayArgs($r2,'2090-06-01',900,'2090-06-03',600);$proc=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('race child');stream_set_timeout($pipes[1],20);fwrite($pipes[0],json_encode(['token'=>$o,'body'=>$body],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);$children[]=[$proc,$pipes[0],$pipes[1]];}
 $statuses=[];try{foreach($children as [$proc,$in,$out])ckL(trim((string)fgets($out))==='ready','stay contender ready');foreach($children as [$proc,$in,$out]){fwrite($in,"go\n");fflush($in);fclose($in);}foreach($children as [$proc,$in,$out]){$v=json_decode(trim((string)fgets($out)),true,16,JSON_THROW_ON_ERROR);$statuses[]=$v['status'];}}finally{foreach($children as [$proc,$in,$out]){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);ckL(proc_close($proc)===0,'stay contender exit');}}
 sort($statuses);$c=(int)$m->query("SELECT count(*) FROM core.rental_stay_versions WHERE rental_id=$r2 AND arrival_at='2090-06-01 19:00:00+00'")->fetchColumn();echo 'Concurrent stay outcomes: '.json_encode(['statuses'=>$statuses,'count'=>$c])."\n";ckL($statuses===[201,409]&&$c===1,'concurrent overlaps exactly one committed');
 // DB guards independent of HTTP validation.
 $otherOwner=(int)$m->query("SELECT id FROM core.users WHERE email='rental-owner@example.invalid'")->fetchColumn();denyL(fn()=>$l->insert('properties',['owner_id'=>$otherOwner,'property_id'=>$other,'request_key'=>uuidL(),'payload_hash'=>str_repeat('a',64)]),'DB canonical owner scope',['23514']);
 denyL(fn()=>$l->insert('turnover_events',['owner_id'=>$owner,'turnover_id'=>$tid,'kind'=>'mark-ready','job_id'=>$job,'inspection_id'=>$quality,'evidence_hash'=>str_repeat('a',64),'request_key'=>uuidL(),'payload_hash'=>str_repeat('a',64)]),'DB rejects stale readiness',['23514']);
 foreach(RentalLedger::TABLES as $t){denyL(fn()=>$p->exec("DELETE FROM core.rental_$t"),'runtime delete denied '.$t,['42501']);denyL(fn()=>$p->exec("UPDATE core.rental_$t SET owner_id=owner_id"),'runtime update denied '.$t,['42501']);}
 $gw=getenv('HOME_DNA_GATEWAY');ckL(is_string($gw)&&$gw!=='','private gateway configured');$url='http://'.$gw.':8080';ckL(httpL($url,'/api'.$ad.'profile-list',$page,$o,'https://external.invalid')[0]===403,'gateway origin denied');$h=httpL($url,'/api'.$ad.'profile-list',$page,$o);ckL($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway no-store');ckL(httpL($url,'/api'.$ad.'profile-list',$page,$tokens['staff'])[0]===403,'gateway staff denied');$hc=httpL($url,'/api'.$ad.'stay-create',$stayArgs($r2,'2090-06-01',900,'2090-06-03',600),$o);ckL($hc[0]===409&&$hc[1]===['error'=>'Conflict'],'gateway complete conflict body');
 reqL($api,'/v1/auth/logout',[],$o);reqL($api,$ad.'profile-list',$page,$o,401);
 $hashes=[];foreach(RentalLedger::TABLES as $t){$table='rental_'.$t;$hashes[$table]=digestL($m,$table);ckL((int)$backup->query("SELECT count(*) FROM core.$table")->fetchColumn()>0,'backup populated '.$table);}
 ckL(quietL(['php',__DIR__.'/../bin/backup.php','airbnb-intelligence.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated rental backup');
 $admin=Database::connect('admin');$admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckL(quietL(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/airbnb-intelligence.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated rental restore');
 $rest=Database::connect('admin','core_restore');foreach($hashes as $table=>$h)ckL(digestL($rest,$table)===$h,'restored '.$table.' digest');unlink('/lab-backups/airbnb-intelligence.dump');echo "$n airbnb intelligence assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,'Airbnb intelligence failure: '.$e->getMessage()."\n");exit(1);}
