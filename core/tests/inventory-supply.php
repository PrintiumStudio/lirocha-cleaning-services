<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,FinanceLedger,InventoryLedger};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$n=0;
function ckI(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;echo "PASS Inventory: $s\n";}
function uuidI():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function reqI(Api $api,string $path,array $a,string $token,int $status=201,string $method='POST',array $query=[],string $type='application/json'):array{
 [$s,$v]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$a,JSON_THROW_ON_ERROR));ckI($s===$status,$path." expected $status got $s");return $v;
}
function quietI(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function httpI(string $url,string $path,array $data,string $token,string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Origin: '.$origin,'Content-Type: application/json','Connection: close','Authorization: Bearer '.$token];$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>json_encode((object)$data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 $f=@fopen($url.$path,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f);fclose($f);if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$v))throw new RuntimeException('Invalid gateway');return [(int)$v[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR),$meta['wrapper_data']];
}
if(($argv[1]??'')==='--race'){
 $a=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$api=new Api(Database::connect());echo "ready\n";flush();
 [$status,$v]=$api->handle('POST',$a['path'],[],'Bearer '.$a['token'],'application/json',json_encode($a['body'],JSON_THROW_ON_ERROR));echo json_encode(['status'=>$status,'id'=>$v['id']??null],JSON_THROW_ON_ERROR)."\n";exit(0);
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$l=new InventoryLedger($r);$backup=Database::connect('backup');
 $owner=(int)$m->query('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn();ckI($owner>0,'canonical synthetic owner');$token=bin2hex(random_bytes(32));$q=$m->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()+interval '1 hour')");$q->execute([$owner,hash('sha256',$token)]);
 $pw=bin2hex(random_bytes(24));Auth::bootstrap($m,'inventory-staff@example.invalid','staff',$pw);Auth::bootstrap($m,'inventory-other@example.invalid','owner',$pw);
 $staff=reqI($api,'/v1/auth/login',['email'=>'inventory-staff@example.invalid','password'=>$pw],'',200)['token'];$other=reqI($api,'/v1/auth/login',['email'=>'inventory-other@example.invalid','password'=>$pw],'',200)['token'];
 $ad='/v1/admin/inventory/';$pr='/v1/professional-portal/inventory/';$today=InventoryLedger::today();$future=FinanceLedger::shift($today,10);$late=FinanceLedger::shift($today,20);
 $call=fn($action,$a,$status=201)=>reqI($api,$ad.$action,$a,$token,$status);
 $report=fn()=> $call('report',[],200);
 ckI($report()['inventory_value_cents']===0,'empty inventory');
 reqI($api,$ad.'report',[],'',401);reqI($api,$ad.'report',[],$staff,403);reqI($api,$ad.'report',[],$other,403);reqI($api,$ad.'report',[],$token,405,'GET');reqI($api,$ad.'report',[],$token,400,'POST',['bad'=>1]);reqI($api,$ad.'report',[],$token,415,'POST',[],'text/plain');
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic inventory client') RETURNING id")->fetchColumn();
 $team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic inventory team','Contractor') RETURNING id")->fetchColumn();
 $otherTeam=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic inventory other team','Contractor') RETURNING id")->fetchColumn();
 $job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'active') RETURNING id")->fetchColumn();
 $m->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($job,now()-interval '20 minutes',now()+interval '2 hours','America/New_York'); INSERT INTO core.job_assignments(job_id,team_id) VALUES ($job,$team)");
 $profile=['label'=>'Synthetic inventory property','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>['no_bleach'],'preferences'=>[]];
 $property=reqI($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidI(),'profile'=>$profile],$token)['id'];
 $quality=reqI($api,'/v1/admin/quality/create',['job_id'=>$job,'property_id'=>$property,'request_key'=>uuidI()],$token)['id'];
 $policy=(int)$m->query("SELECT max(version) FROM core.profit_policies WHERE owner_id=$owner")->fetchColumn();$quote=reqI($api,'/v1/admin/smart-quote/save',['property_id'=>$property,'property_revision'=>1,'policy_version'=>$policy,'service'=>'residential','frequency'=>'weekly','city'=>'Manchester','crew'=>1,'travel_minutes'=>60,'distance_hundredths'=>4000,'extras'=>(object)[],'proposed_cents'=>null,'request_key'=>uuidI()],$token);
 $proAcc=reqI($api,'/v1/admin/professional-portal/issue',['team_id'=>$team],$token);$pro=reqI($api,'/v1/professional-portal/login',['credential'=>$proAcc['credential']],'',200)['token'];
 $otherAcc=reqI($api,'/v1/admin/professional-portal/issue',['team_id'=>$otherTeam],$token);$otherPro=reqI($api,'/v1/professional-portal/login',['credential'=>$otherAcc['credential']],'',200)['token'];
 $custAcc=reqI($api,'/v1/admin/customer-portal/issue',['client_id'=>$client],$token);$cust=reqI($api,'/v1/customer-portal/login',['credential'=>$custAcc['credential']],'',200)['token'];reqI($api,$ad.'report',[],$pro,401);reqI($api,$ad.'report',[],$cust,401);
 $assign=$l->assignment($job);$jobData=['job_id'=>$job,'assignment_version'=>InventoryLedger::fingerprint($assign)];
 $product=fn($sku,$label,$kind='consumable',$cat='other',$unit='each',$hazard='none',$bleach=false,$sds=null,$min=10,$max=100)=>['request_key'=>uuidI(),'sku'=>$sku,'label'=>$label,'kind'=>$kind,'category'=>$cat,'unit'=>$unit,'hazard'=>$hazard,'contains_bleach'=>$bleach,'sds_ref'=>$sds,'min_qty'=>$min,'max_qty'=>$max,'lead_days'=>5,'safety_days'=>3];
 $a=$product('SYN-CLEANER','Synthetic cleaner','consumable','chemical','ml','irritant',false,'SYN-SDS-1',4000,15000);$pid=$call('product',$a)['id'];ckI($call('product',$a,200)['id']===$pid,'catalog replay stable');$call('product',array_replace($a,['label'=>'Changed']),409);
 $call('product',$product('SYN-BAD','Missing SDS','consumable','chemical','ml'),400);
 $bleach=$call('product',$product('SYN-BLEACH','Synthetic bleach','consumable','chemical','ml','corrosive',true,'SYN-SDS-2'))['id'];
 $equip=$call('product',$product('SYN-VAC','Synthetic vacuum','equipment','equipment','each','none',false,null,1,2))['id'];
 $location=fn($label,$kind,$t=null,$p=null)=>['request_key'=>uuidI(),'label'=>$label,'kind'=>$kind,'team_id'=>$t,'property_id'=>$p];
 $central=$call('location',$location('Synthetic central','central'))['id'];$truck=$call('location',$location('Synthetic team vehicle','vehicle',$team))['id'];$otherLoc=$call('location',$location('Synthetic other team','team',$otherTeam))['id'];$site=$call('location',$location('Synthetic property stock','property',null,$property))['id'];
 $supplier=$call('supplier',['request_key'=>uuidI(),'code'=>'SYN-SUP-1','label'=>'Synthetic supply company','lead_days'=>5])['id'];
 $bill=reqI($api,'/v1/admin/finance/issue',['request_key'=>uuidI(),'kind'=>'bill','job_id'=>null,'property_id'=>null,'quote_id'=>null,'category'=>'materials','amount_cents'=>1001,'issued_on'=>$today,'due_on'=>$future],$token)['document_id'];
 $legacy=[];foreach(['finance_documents','finance_entries','finance_reconciliations','smart_quotes','booking_series','professional_events','quality_inspections','home_revisions'] as $t){$sort=$t==='home_revisions'?'property_id,revision':'id';$legacy[$t]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$t x")->fetchColumn();}
 $order=['request_key'=>uuidI(),'supplier_id'=>$supplier,'product_id'=>$pid,'location_id'=>$central,'quantity'=>10000,'total_cents'=>1001,'expected_on'=>$future,'finance_document_id'=>$bill];$oid=$call('order',$order)['id'];$call('order',array_replace($order,['request_key'=>uuidI()]),409);
 $receive=fn($qty,$code,$exp)=>['request_key'=>uuidI(),'order_id'=>$oid,'code'=>$code,'expires_on'=>$exp,'quantity'=>$qty];
 $call('receive',$receive(4000,'SYN-LOT-A',$future),409);$call('order-event',['request_key'=>uuidI(),'order_id'=>$oid,'kind'=>'approve','confirmed'=>false],400);
 $call('order-event',['request_key'=>uuidI(),'order_id'=>$oid,'kind'=>'approve','confirmed'=>true]);
 $receipt=$receive(4000,'SYN-LOT-A',$future);$r1=$call('receive',$receipt)['id'];ckI($call('receive',$receipt,200)['id']===$r1,'receipt replay no extra lot');
 $lot=(int)$l->row('moves',$owner,$r1)['lot_id'];ckI($l->balance($owner,$lot,$central)===['quantity'=>4000,'cost_cents'=>400],'partial receipt integer cents');
 $call('receive',$receive(6001,'SYN-OVER',$late),409);$r2=$call('receive',$receive(6000,'SYN-LOT-B',$late))['id'];$lot2=(int)$l->row('moves',$owner,$r2)['lot_id'];
 ckI($l->orderView($l->row('orders',$owner,$oid))['received_cents']===1001,'complete receipts exact cost and quantity');$call('order-event',['request_key'=>uuidI(),'order_id'=>$oid,'kind'=>'cancel','confirmed'=>true],409);
 $move=fn($kind,$lotId,$from,$to,$qty,$j=null,$prop=null,$q=null,$qi=null,$reason=null,$condition=null)=>['request_key'=>uuidI(),'kind'=>$kind,'lot_id'=>$lotId,'from_id'=>$from,'to_id'=>$to,'quantity'=>$qty,'job_id'=>$j,'property_id'=>$prop,'quote_id'=>$q,'quality_id'=>$qi,'reason'=>$reason,'condition'=>$condition,'confirmed'=>true];
 $tr=$call('move',$move('transfer',$lot,$central,$truck,2500))['id'];$call('move',$move('transfer',$lot,$central,$truck,1501),409);
 ckI($l->balance($owner,$lot,$central)===['quantity'=>1500,'cost_cents'=>150]&&$l->balance($owner,$lot,$truck)===['quantity'=>2500,'cost_cents'=>250],'atomic transfer quantity and cents');
 $call('move',$move('transfer',$lot2,$central,$truck,1000));$call('move',$move('consume',$lot2,$truck,null,1,$job,$property),409);
 $opening=fn($p,$loc,$code,$qty,$cost,$exp=null)=>['request_key'=>uuidI(),'product_id'=>$p,'location_id'=>$loc,'code'=>$code,'expires_on'=>$exp,'quantity'=>$qty,'cost_cents'=>$cost,'confirmed'=>true];
 $bl=$call('opening',$opening($bleach,$truck,'SYN-BLEACH-LOT',100,500,$future))['id'];$blot=(int)$l->row('moves',$owner,$bl)['lot_id'];$call('move',$move('consume',$blot,$truck,null,1,$job,$property),409);$call('move',$move('consume',$lot,$truck,null,1,$job),409);
 $eq=$call('opening',$opening($equip,$central,'SYN-EQUIP-01',1,12000))['id'];$elot=(int)$l->row('moves',$owner,$eq)['lot_id'];$call('opening',$opening($equip,$central,'SYN-EQUIP-BAD',2,100),400);
 $call('move',$move('condition',$elot,$central,null,0,null,null,null,null,null,'maintenance'));$call('move',$move('consume',$elot,$central,null,1,$job,$property),409);
 $c=$call('move',$move('consume',$lot,$truck,null,500,$job,$property,$quote['id'],$quality,'rework'))['id'];
 $rev=['request_key'=>uuidI(),'move_id'=>$c,'reason'=>'incorrect','confirmed'=>true];$rid=$call('reverse',$rev)['id'];ckI($call('reverse',$rev,200)['id']===$rid,'compensating reversal replay');$call('reverse',array_replace($rev,['request_key'=>uuidI()]),409);
 ckI($l->balance($owner,$lot,$truck)===['quantity'=>2500,'cost_cents'=>250],'reversal restores exact stock');
 $list=reqI($api,$pr.'list',$jobData,$pro,200);ckI(count($list['stock'])===3&&!isset($list['stock'][0]['cost_cents']),'professional limited projection without costs');reqI($api,$pr.'list',$jobData,$otherPro,409);reqI($api,$pr.'list',$jobData,$cust,401);
 $request=$jobData+['request_key'=>uuidI(),'kind'=>'consume','product_id'=>$pid,'location_id'=>$truck,'lot_id'=>$lot,'quantity'=>1000];$rq=reqI($api,$pr.'request',$request,$pro)['id'];ckI(reqI($api,$pr.'request',$request,$pro,200)['id']===$rq,'professional request replay');reqI($api,$pr.'request',array_replace($request,['request_key'=>uuidI(),'location_id'=>$otherLoc]),$pro,409);
 ckI($l->balance($owner,$lot,$truck)['quantity']===2500,'proposal has no stock mutation');
 $review=['request_key'=>uuidI(),'request_id'=>$rq,'kind'=>'approve','property_id'=>$property,'quote_id'=>$quote['id'],'quality_id'=>$quality,'confirmed'=>true];$rv=$call('review',$review)['id'];ckI($call('review',$review,200)['id']===$rv,'approval idempotent');ckI($l->balance($owner,$lot,$truck)===['quantity'=>1500,'cost_cents'=>150],'approved consumption exact');
 $supply=array_replace($request,['request_key'=>uuidI(),'kind'=>'supply','lot_id'=>null,'quantity'=>3000]);$sr=reqI($api,$pr.'request',$supply,$pro)['id'];$call('review',array_replace($review,['request_key'=>uuidI(),'request_id'=>$sr,'property_id'=>null,'quote_id'=>null,'quality_id'=>null]));ckI($l->balance($owner,$lot,$truck)['quantity']===1500,'approved supply request no fictitious receipt');
 $stale=reqI($api,$pr.'request',array_replace($request,['request_key'=>uuidI(),'quantity'=>100]),$pro)['id'];$m->exec("UPDATE core.job_assignments SET updated_at=now()+interval '1 second' WHERE job_id=$job");$call('review',array_replace($review,['request_key'=>uuidI(),'request_id'=>$stale]),409);reqI($api,$pr.'list',$jobData,$pro,409);reqI($api,'/v1/admin/professional-portal/revoke',['account_id'=>$proAcc['account_id']],$token,200);reqI($api,$pr.'list',$jobData,$pro,401);
 // An expired synthetic lot is imported via a historical origin in the
 // disposable DB only, proving that independent DB guards reject consumption.
 $oldDate=FinanceLedger::shift($today,-2);$oldExpiry=FinanceLedger::shift($today,-1);
 $oldLot=$l->insert('lots',['owner_id'=>$owner,'product_id'=>$pid,'code'=>'SYN-EXPIRED','expires_on'=>$oldExpiry,'initial_qty'=>10,'initial_cents'=>0,'received_on'=>$oldDate,'order_id'=>null]);
 $l->post($owner,uuidI(),str_repeat('b',64),['lot_id'=>$oldLot,'kind'=>'opening','to_id'=>$truck,'quantity'=>10,'effective_on'=>$oldDate]);
 $call('move',$move('consume',$oldLot,$truck,null,1,$job,$property),409);
 ckI(in_array('expired_lot',array_column($report()['alerts'],'code'),true),'expired lot alert and consumption blocked');
 $w=$call('move',$move('waste',$lot,$central,null,500,null,null,null,null,'count_adjustment'))['id'];ckI($l->balance($owner,$lot,$central)['quantity']===1000,'negative stock adjustment recorded');
 $before=$report();ckI($before['inventory_value_cents']===13351&&$before['consumption_30d_cents']===100&&$before['waste_30d_cents']===50,'inventory valuation and net consumption/waste cents');
 ckI($before['linked_bill_comparison'][0]['difference_cents']===0&&$before['finance_linked_bills_cents']===1001,'financial purchase comparison without posting');
 ckI($before['quote_comparison'][0]['estimated_materials_cents']===$quote['result']['materials_cents']&&$before['quote_comparison'][0]['consumed_cents']===100,'quote variance exact');
 ckI($before['consumption_by_job'][0]['id']===$job&&$before['consumption_by_job'][0]['consumed_cents']===100,'job cost attribution');
 ckI(in_array('equipment_attention',array_column($before['alerts'],'code'),true),'maintenance alert');
 $pending=$call('order',array_replace($order,['request_key'=>uuidI(),'product_id'=>$equip,'quantity'=>1,'total_cents'=>100,'finance_document_id'=>null,'expected_on'=>FinanceLedger::shift($today,2)]))['id'];$call('order-event',['request_key'=>uuidI(),'order_id'=>$pending,'kind'=>'approve','confirmed'=>true]);$report2=$report();$recommend=array_column($report2['recommendations'],null,'product_id');ckI($recommend[$equip]['available_qty']===0&&$recommend[$equip]['incoming_qty']===1&&$recommend[$equip]['suggested_qty']===0,'replenishment excludes unusable equipment and counts approved supply');$call('order-event',['request_key'=>uuidI(),'order_id'=>$pending,'kind'=>'cancel','confirmed'=>true]);
 // Independent real DB connection contenders: one of two 750-unit claims can succeed.
 $children=[];foreach([1,2] as $_){$body=$move('transfer',$lot,$central,$site,750);$proc=proc_open(['php',__FILE__,'--race'],[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('race child');fwrite($pipes[0],json_encode(['path'=>$ad.'move','token'=>$token,'body'=>$body],JSON_THROW_ON_ERROR));fclose($pipes[0]);$children[]=[$proc,$pipes[1]];}
 $statuses=[];foreach($children as [$proc,$out]){ckI(trim((string)fgets($out))==='ready','parallel contender ready');$v=json_decode(trim((string)fgets($out)),true,16,JSON_THROW_ON_ERROR);$statuses[]=$v['status'];fclose($out);ckI(proc_close($proc)===0,'parallel process complete');}sort($statuses);ckI($statuses===[201,409]&&$l->balance($owner,$lot,$central)['quantity']===250,'parallel oversell prevented');
 try{$q=$r->prepare("INSERT INTO core.inventory_moves(owner_id,lot_id,kind,from_id,to_id,quantity,cost_cents,effective_on,request_key,payload_hash) VALUES (?,?,'transfer',?,?,999999,0,?,?,?)");$q->execute([$owner,$lot,$central,$site,$today,uuidI(),str_repeat('a',64)]);throw new RuntimeException('direct oversell allowed');}catch(PDOException $e){ckI($e->getCode()==='23514','DB independent oversell guard');}
 foreach(InventoryLedger::TABLES as $t){try{$r->exec("DELETE FROM core.inventory_$t");throw new RuntimeException('runtime delete allowed');}catch(PDOException $e){ckI($e->getCode()==='42501','append-only privilege '.$t);}}
 $export=$call('export',[],200);ckI(hash('sha256',$export['csv'])===$export['sha256']&&str_contains($export['csv'],'USD'),'checked CSV export');$page=$call('list',['kind'=>'moves','after_id'=>0,'limit'=>2],200);ckI(count($page['items'])===2&&$page['has_more'],'bounded list');
 foreach($legacy as $t=>$h){$sort=$t==='home_revisions'?'property_id,revision':'id';ckI($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $sort),'')) FROM core.$t x")->fetchColumn()===$h,'prior '.$t.' unchanged');}
 $gw=getenv('HOME_DNA_GATEWAY');ckI(is_string($gw)&&$gw!=='','private gateway configured');$url='http://'.$gw.':8080';ckI(httpI($url,'/api'.$ad.'report',[],$token,'https://external.invalid')[0]===403,'gateway CSRF');$h=httpI($url,'/api'.$ad.'report',[],$token);ckI($h[0]===200&&in_array('Cache-Control: no-store',$h[2],true),'gateway private no-store');
 $hashes=[];foreach(InventoryLedger::TABLES as $t){$table='inventory_'.$t;$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn();ckI((int)$backup->query("SELECT count(*) FROM core.$table")->fetchColumn()>0,'backup reads populated '.$table);}
 ckI(quietI(['php',__DIR__.'/../bin/backup.php','inventory-supply.dump'],['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'])===0,'populated inventory backup');
 $admin=Database::connect('admin');$admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 ckI(quietI(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/inventory-supply.dump'],['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'])===0,'populated inventory restore');
 $rest=Database::connect('admin','core_restore');foreach($hashes as $table=>$h)ckI($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.$table x")->fetchColumn()===$h,'restored '.$table.' digest');unlink('/lab-backups/inventory-supply.dump');echo "$n inventory supply assertions passed\n";
}catch(Throwable $e){fwrite(STDERR,"Inventory supply failure: ".$e->getMessage()."\n");exit(1);}
