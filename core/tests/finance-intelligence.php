<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckF(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Finance: $label\n";}
function reqF(Api $api,string $path,array $data,string $token,int $expected,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$data,JSON_THROW_ON_ERROR));ckF($s===$expected,$path." expected $expected got $s");return $r;
}
function uuidF():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function quietF(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function httpF(string $url,string $path,array $data,string $token='',string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close'];if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$m=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$m['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$m['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$s,$v]=$api->handle('POST',$a['path'],[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$s,'entry_id'=>$v['entry_id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckF($owner>0,'synthetic service owner');
 $o=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$o)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'finance-staff@example.invalid','staff',$pw);$staff=reqF($api,'/v1/auth/login',['email'=>'finance-staff@example.invalid','password'=>$pw],'',200)['token'];
 Auth::bootstrap($m,'finance-other@example.invalid','owner',$pw);$other=reqF($api,'/v1/auth/login',['email'=>'finance-other@example.invalid','password'=>$pw],'',200)['token'];
 $ad='/v1/admin/finance/';$today=FinanceLedger::today();$yesterday=FinanceLedger::shift($today,-1);$future=FinanceLedger::shift($today,20);$report=['from'=>$yesterday,'through'=>$today];
 $empty=reqF($api,$ad.'report',$report,$o,200);ckF($empty['balance']['cash_cents']===0&&$empty['pnl']['margin_bps']===null&&$empty['synthetic']===true,'empty report no invented margins');
 reqF($api,$ad.'report',$report,'',401);reqF($api,$ad.'report',$report,$staff,403);reqF($api,$ad.'report',$report,$other,403);reqF($api,$ad.'report',$report,$o,405,'GET');reqF($api,$ad.'report',$report,$o,400,'POST',['x'=>1]);reqF($api,$ad.'report',$report,$o,415,'POST',[],'text/plain');
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic finance client') RETURNING id")->fetchColumn();
 $team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic finance professional','Contractor') RETURNING id")->fetchColumn();
 $job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();
 $q=$m->prepare("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES (?,now()-interval '20 minutes',now()+interval '2 hours','America/New_York')");$q->execute([$job]);$m->exec("INSERT INTO core.job_assignments(job_id,team_id) VALUES ($job,$team)");
 $profile=['label'=>'Synthetic finance property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $pid=reqF($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidF(),'profile'=>$profile],$o,201)['id'];
 $quality=reqF($api,'/v1/admin/quality/create',['job_id'=>$job,'property_id'=>$pid,'request_key'=>uuidF()],$o,201)['id'];
 $customer=reqF($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$o,201);$cust=reqF($api,'/v1/customer-portal/login',['credential'=>$customer['credential']],'',200)['token'];
 $professional=reqF($api,'/v1/admin/professional-portal/issue',['team_id'=>$team],$o,201);$pro=reqF($api,'/v1/professional-portal/login',['credential'=>$professional['credential']],'',200)['token'];
 reqF($api,$ad.'report',$report,$cust,401);reqF($api,$ad.'report',$report,$pro,401);
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();ckF($policy>0,'existing synthetic profit policy');
 $quote=reqF($api,'/v1/admin/smart-quote/save',['property_id'=>$pid,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null,'request_key'=>uuidF()],$o,201);
 $amount=$quote['result']['proposed_price_cents'];ckF($amount>1000&&$quote['result']['decision']==='eligible_for_review','eligible quote snapshot');
 $invoice=['request_key'=>uuidF(),'kind'=>'invoice','job_id'=>$job,'property_id'=>$pid,'quote_id'=>$quote['id'],'category'=>'service','amount_cents'=>$amount,'issued_on'=>$yesterday,'due_on'=>$future];
 reqF($api,$ad.'issue',$invoice,$o,409);
 reqF($api,'/v1/admin/jobs/'.$job.'/transition',['expected_status'=>'scheduled','status'=>'active'],$o,200);reqF($api,'/v1/admin/jobs/'.$job.'/transition',['expected_status'=>'active','status'=>'completed'],$o,200);
 reqF($api,$ad.'issue',$invoice,$o,409);
 reqF($api,'/v1/admin/customer-portal/publish',['client_id'=>$client,'quote_id'=>$quote['id']],$o,201);
 reqF($api,$ad.'issue',$invoice,$o,409);
 reqF($api,'/v1/customer-portal/submit',['kind'=>'quote_approval','target_id'=>$quote['id'],'label'=>null,'desired_date'=>null,'request_key'=>uuidF()],$cust,201);
 $legacy=[];foreach(['jobs','billing_drafts','smart_quotes','booking_series','professional_events','quality_inspections'] as $t)$legacy[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$t x")->fetchColumn();
 reqF($api,$ad.'issue',array_replace($invoice,['amount_cents'=>$amount+1]),$o,409);
 reqF($api,$ad.'issue',array_replace($invoice,['amount_cents'=>1.5]),$o,400);
 reqF($api,$ad.'issue',array_replace($invoice,['due_on'=>'2026-02-30']),$o,400);
 $created=reqF($api,$ad.'issue',$invoice,$o,201);$id=$created['document_id'];$issueId=$created['entry_id'];ckF($created['payment_authorized']===false&&$created['currency']==='USD','synthetic authorization boundary');
 ckF(reqF($api,$ad.'issue',$invoice,$o,200)===$created,'invoice idempotent replay');
 reqF($api,$ad.'issue',array_replace($invoice,['due_on'=>$today]),$o,409);reqF($api,$ad.'issue',array_replace($invoice,['request_key'=>uuidF()]),$o,409);
 $v=reqF($api,$ad.'get',['document_id'=>$id],$o,200);ckF($v['outstanding_cents']===$amount&&$v['status']==='open'&&$v['team_id']===$team&&$v['property_id']===$pid&&$v['source']['quality_inspection_id']===$quality&&$v['source']['estimated_cost_cents']===$quote['result']['total_cost_cents'],'immutable integrated quote, job, property, team and quality references');
 $capital=['request_key'=>uuidF(),'amount_cents'=>100000,'effective_on'=>$yesterday,'cash_reference'=>'SYN-CAPITAL-TEST'];
 $cap=reqF($api,$ad.'capital',$capital,$o,201)['entry_id'];reqF($api,$ad.'capital',array_replace($capital,['request_key'=>uuidF()]),$o,409);
 $bill=['request_key'=>uuidF(),'kind'=>'bill','job_id'=>$job,'property_id'=>null,'quote_id'=>null,'category'=>'labor','amount_cents'=>5000,'issued_on'=>$yesterday,'due_on'=>$today];$b=reqF($api,$ad.'issue',$bill,$o,201)['document_id'];
 $materials=array_replace($bill,['request_key'=>uuidF(),'category'=>'materials','amount_cents'=>1500,'due_on'=>$future]);$b2=reqF($api,$ad.'issue',$materials,$o,201)['document_id'];
 $overhead=array_replace($bill,['request_key'=>uuidF(),'job_id'=>null,'category'=>'overhead','amount_cents'=>1000,'due_on'=>$yesterday]);$b3=reqF($api,$ad.'issue',$overhead,$o,201)['document_id'];
 $settle=fn(int $d,int $v,string $ref)=>['request_key'=>uuidF(),'document_id'=>$d,'amount_cents'=>$v,'effective_on'=>$today,'cash_reference'=>$ref];
 $partial=intdiv($amount,2);$receipt=$settle($id,$partial,'SYN-RECEIPT-TEST');$rec=reqF($api,$ad.'settle',$receipt,$o,201)['entry_id'];ckF(reqF($api,$ad.'settle',$receipt,$o,200)['entry_id']===$rec,'receipt idempotent');
 reqF($api,$ad.'settle',$settle($id,$amount,'SYN-OVERPAY-TEST'),$o,409);
 reqF($api,$ad.'settle',array_replace($settle($id,1,'SYN-BACKDATE'),['effective_on'=>$yesterday]),$o,409);
 $pay=reqF($api,$ad.'settle',$settle($b,3000,'SYN-PAYMENT-TEST'),$o,201)['entry_id'];
 ckF(reqF($api,$ad.'get',['document_id'=>$b],$o,200)['outstanding_cents']===2000,'partial AP');
 ckF(reqF($api,$ad.'get',['document_id'=>$id],$o,200)['outstanding_cents']===$amount-$partial,'partial AR');
 $reverse=fn(int $e,?string $ref,string $reason='refund')=>['request_key'=>uuidF(),'entry_id'=>$e,'effective_on'=>$today,'cash_reference'=>$ref,'reason'=>$reason,'confirmed'=>true];
 reqF($api,$ad.'reverse',$reverse($issueId,null,'cancelled'),$o,409);
 reqF($api,$ad.'reverse',array_replace($reverse($rec,'SYN-REFUND-TEST'),['confirmed'=>false]),$o,400);
 $refund=$reverse($rec,'SYN-REFUND-TEST');$refundId=reqF($api,$ad.'reverse',$refund,$o,201)['entry_id'];ckF(reqF($api,$ad.'reverse',$refund,$o,200)['entry_id']===$refundId,'refund exact replay');reqF($api,$ad.'reverse',$reverse($rec,'SYN-REFUND-SECOND'),$o,409);reqF($api,$ad.'reverse',$reverse($refundId,'SYN-REFUND-REVERSE'),$o,409);
 ckF(reqF($api,$ad.'get',['document_id'=>$id],$o,200)['outstanding_cents']===$amount,'refund reopens AR');
 // Independent concurrent receipt contenders: only one can consume entire outstanding balance.
 $race=$settle($id,$amount,'SYN-RACE-ONE');$race2=$settle($id,$amount,'SYN-RACE-TWO');
 $r->beginTransaction();$r->exec("SELECT pg_advisory_xact_lock(hashtextextended('finance-intelligence:v1',0))");$children=[];$results=[];
 try{foreach([$race,$race2] as $body){$p=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($p))throw new RuntimeException('race process unavailable');$children[]=[$p,$pipes];fwrite($pipes[0],json_encode(['path'=>$ad.'settle','token'=>$o,'body'=>$body],JSON_THROW_ON_ERROR));fclose($pipes[0]);ckF(trim((string)fgets($pipes[1]))==='ready','independent settlement contender ready');}$r->commit();foreach($children as [$p,$pipes]){$line=fgets($pipes[1]);fclose($pipes[1]);$results[]=json_decode((string)$line,true,16,JSON_THROW_ON_ERROR);ckF(proc_close($p)===0,'settlement process exited');}}finally{if($r->inTransaction())$r->rollBack();}
 $statuses=array_column($results,'status');sort($statuses);ckF($statuses===[201,409],'concurrent full receipts cannot overpay');$winning=$results[0]['entry_id']??$results[1]['entry_id'];
 ckF(reqF($api,$ad.'get',['document_id'=>$id],$o,200)['status']==='settled','settled invoice');
 $match=fn(int $e,int $v,string $ref)=>['request_key'=>uuidF(),'entry_id'=>$e,'statement_reference'=>$ref,'statement_on'=>$today,'signed_cents'=>$v];
 reqF($api,$ad.'reconcile',$match($pay,3000,'SYN-STAT-WRONG'),$o,409);reqF($api,$ad.'reconcile',$match($issueId,$amount,'SYN-STAT-NONCASH'),$o,409);
 $matchPay=$match($pay,-3000,'SYN-STAT-PAY');$matchId=reqF($api,$ad.'reconcile',$matchPay,$o,201)['reconciliation_id'];ckF(reqF($api,$ad.'reconcile',$matchPay,$o,200)['reconciliation_id']===$matchId,'statement match idempotent');reqF($api,$ad.'reconcile',$match($pay,-3000,'SYN-STAT-DUP'),$o,409);
 reqF($api,$ad.'reconcile',$match($winning,$amount,'SYN-STAT-RECEIPT'),$o,201);
 $v=reqF($api,$ad.'report',$report,$o,200);
 ckF($v['balance']['cash_cents']===100000+$amount-3000&&$v['balance']['receivable_cents']===0&&$v['balance']['payable_cents']===4500,'cash AR AP reconcile exactly');
 ckF($v['pnl']['revenue_cents']===$amount&&$v['pnl']['expenses_cents']===7500&&$v['pnl']['profit_cents']===$amount-7500,'accrual P&L excludes cash transfers');
 ckF(array_sum($v['trial_balance_cents'])===0&&$v['balance']['equity_cents']===100000,'balanced trial balance and equity');
 ckF($v['cash_flow']['closing_cents']===$v['balance']['cash_cents']&&$v['cash_flow']['financing_net_cents']===100000&&$v['cash_flow']['operating_net_cents']===$amount-3000,'cash flow includes refund and financing separately');
 ckF($v['overdue_payable_cents']===1000&&$v['forecast'][0]['expected_payments_cents']===4500&&$v['forecast'][2]['projected_cash_cents']===$v['balance']['cash_cents']-4500,'due-date forecast and overdue AP');
 ckF($v['profitability']['job'][0]['id']===$job&&$v['profitability']['job'][0]['expenses_cents']===6500&&$v['profitability']['property'][0]['id']===$pid&&$v['profitability']['client'][0]['id']===$client&&$v['profitability']['team'][0]['id']===$team,'cost attribution by job property client team');
 ckF($v['quote_comparison'][0]['estimated_cost_cents']===$quote['result']['total_cost_cents']&&$v['quote_comparison'][0]['actual_cost_cents']===6500,'forecast vs recorded costs');
 ckF($v['reconciliation']['matched_count']===2&&$v['reconciliation']['unmatched_count']===3,'matched and unmatched cash movements');
 $past=reqF($api,$ad.'report',['from'=>$yesterday,'through'=>$yesterday],$o,200);ckF($past['balance']['cash_cents']===100000&&$past['balance']['receivable_cents']===$amount&&$past['balance']['payable_cents']===7500,'historical as-of report excludes later events');
 $billIssue=reqF($api,$ad.'get',['document_id'=>$b3],$o,200)['entries'][0]['id'];reqF($api,$ad.'reverse',$reverse($billIssue,null,'incorrect_amount'),$o,201);ckF(reqF($api,$ad.'get',['document_id'=>$b3],$o,200)['status']==='void','void unpaid bill via balancing reversal');reqF($api,$ad.'settle',$settle($b3,1,'SYN-VOID-PAY'),$o,409);
 $export=reqF($api,$ad.'export',$report,$o,200);ckF(hash('sha256',$export['csv'])===$export['sha256'],'export checksum');$lines=explode("\n",trim($export['csv']));ckF(count($lines)===1+2*$export['entry_count'],'two CSV lines per posting');$d=0;$c=0;foreach(array_slice($lines,1) as $line){$a=str_getcsv($line,',','"','');$d+=(int)$a[5];$c+=(int)$a[6];ckF($a[7]==='USD','export currency');}ckF($d===$c&&$d>0,'export debit credit exact');
 $page=reqF($api,$ad.'list',['kind'=>'entries','after_id'=>0,'limit'=>2],$o,200);ckF(count($page['items'])===2&&$page['has_more']===true&&$page['next_after_id']===$page['items'][1]['id'],'bounded cursor pagination');
 reqF($api,$ad.'list',['kind'=>'entries','after_id'=>0,'limit'=>51],$o,400);
 foreach($legacy as $t=>$digest)ckF($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$t x")->fetchColumn()===$digest,'existing '.$t.' untouched');
 // Database independent rejection of an invalid overpayment, malformed reversal and cash match.
 try{$q=$r->prepare("INSERT INTO core.finance_entries(owner_id,document_id,request_key,payload_hash,kind,debit,credit,amount_cents,effective_on,cash_reference) VALUES (?,?,?,?,'receipt','cash','receivable',1,?,'SYN-DIRECT-OVERPAY')");$q->execute([$owner,$id,uuidF(),str_repeat('a',64),$today]);throw new RuntimeException('DB overpayment allowed');}catch(PDOException $e){ckF($e->getCode()==='23514','DB enforces outstanding balance');}
 try{$q=$r->prepare("INSERT INTO core.finance_reconciliations(owner_id,entry_id,request_key,payload_hash,statement_reference,statement_on,signed_cents) VALUES (?,?,?,?,'SYN-DIRECT-BAD-MATCH',?,1)");$q->execute([$owner,$cap,uuidF(),str_repeat('a',64),$today]);throw new RuntimeException('DB invalid reconciliation allowed');}catch(PDOException $e){ckF($e->getCode()==='23514','DB rejects incorrect statement amount');}
 foreach(["UPDATE core.finance_entries SET amount_cents=1","DELETE FROM core.finance_documents","DELETE FROM core.finance_reconciliations"] as $sql){try{$r->exec($sql);throw new RuntimeException('runtime mutation allowed');}catch(PDOException $e){ckF($e->getCode()==='42501','append-only runtime privileges');}}
 $gw=getenv('HOME_DNA_GATEWAY');ckF(is_string($gw)&&$gw!=='','actual gateway configured');$url='http://'.$gw.':8080';
 ckF(httpF($url,'/api'.$ad.'report',$report,$o,'https://external.invalid')[0]===403,'gateway CSRF denied');ckF(httpF($url,'/api'.$ad.'report',$report,$cust)[0]===401,'gateway customer denied');$h=httpF($url,'/api'.$ad.'export',$report,$o);ckF($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway no-store export');
 $tables=['finance_documents','finance_entries','finance_reconciliations'];$hashes=[];foreach($tables as $table)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();
 ckF((int)$backup->query('SELECT count(*) FROM core.finance_documents')->fetchColumn()===4,'backup reads financial documents');
 ckF(quietF(['php',__DIR__.'/../bin/backup.php','finance-intelligence.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated finance backup');
 $adminDb=Database::connect('admin');$adminDb->exec('DROP DATABASE core_restore WITH (FORCE)');$adminDb->exec('CREATE DATABASE core_restore');$adminDb->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckF(quietF(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/finance-intelligence.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated finance restore');
 $rest=Database::connect('admin','core_restore');foreach($tables as $table)ckF($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' digest');
 unlink('/lab-backups/finance-intelligence.dump');
 echo "$n finance intelligence assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Finance intelligence failure: ".$e->getMessage()."\n");exit(1);}
