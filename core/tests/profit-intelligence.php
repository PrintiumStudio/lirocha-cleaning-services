<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,ProfitIntelligence,Estimate};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
const QROOT='/v1/admin/smart-quote/';
$n=0;
function okQ(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;echo "PASS Smart Quote: $label\n";}
function reqQ(Api $api,string $action,array $body,string $token,int $expected,string $method='POST',string $type='application/json',array $query=[]):array{
 $path=str_starts_with($action,'/')?$action:QROOT.$action;
 [$s,$r]=$api->handle($method,$path,$query,$token?'Bearer '.$token:'',$type,json_encode((object)$body,JSON_THROW_ON_ERROR));okQ($s===$expected,$action." expected $expected got $s");return $r;
}
function denyQ(callable $f,string $state,string $label):void{try{$f();}catch(PDOException $e){okQ($e->getCode()===$state,$label);return;}throw new RuntimeException($label.' unexpectedly succeeded');}
function quietQ(array $cmd,array $env):int{$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,$env);return is_resource($p)?proc_close($p):1;}
function uuidQ():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);}
function configQ():array{
 $extras=[];foreach(ProfitIntelligence::EXTRAS as $e)$extras[$e]=['price_cents'=>3500,'person_minutes'=>30,'materials_cents'=>100];
 return ['hourly_cents'=>2200,'burden_bps'=>2000,'materials_cents'=>1500,'mile_cents'=>100,'overhead_cents'=>2000,'contingency_bps'=>0,'fee_bps'=>0,'fee_fixed_cents'=>0,'margin_bps'=>3000,'minimum_cents'=>12000,'discount_bps'=>['onetime'=>0,'monthly'=>500,'biweekly'=>1000,'weekly'=>1500],'extras'=>$extras];
}
function homeQ():array{return ['label'=>'Quote test home','sqft'=>1200,'rooms'=>[['key'=>1,'type'=>'bedroom','size'=>'M','sqft'=>160,'floor'=>'hardwood','surfaces'=>['wood'],'delicate'=>false,'heavy'=>false],['key'=>2,'type'=>'bath','size'=>'S','sqft'=>70,'floor'=>'tile','surfaces'=>['ceramic'],'delicate'=>false,'heavy'=>false]],'pets'=>[],'restrictions'=>[],'preferences'=>[]];}
function httpQ(string $url,string $method='GET',?array $body=null,string $token='',?string $origin='http://127.0.0.1:8080'):array{
 $headers=['Host: 127.0.0.1:8080','Connection: close'];if($origin!==null)$headers[]='Origin: '.$origin;if($body!==null)$headers[]='Content-Type: application/json';if($token)$headers[]='Authorization: Bearer '.$token;
 $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body===null?'':json_encode((object)$body,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>12]]);
 $f=@fopen($url,'rb',false,$ctx);if(!$f)throw new RuntimeException('Gateway unavailable');$meta=stream_get_meta_data($f);$raw=stream_get_contents($f,1048577);fclose($f);
 if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})~',$meta['wrapper_data'][0]??'',$m)||!is_string($raw)||strlen($raw)>1048576)throw new RuntimeException('Bad gateway response');
 return [(int)$m[1],$raw,$meta['wrapper_data']];
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$admin=Database::connect('admin');$backup=Database::connect('backup');$api=new Api($r);$pw=bin2hex(random_bytes(24));$tokens=[];$ids=[];
 foreach(['owner','owner','staff','viewer'] as $i=>$role){$email="profit-$i@example.invalid";Auth::bootstrap($m,$email,$role,$pw);$tokens[]=reqQ($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'',200)['token'];$q=$m->prepare('SELECT id FROM core.users WHERE email=?');$q->execute([$email]);$ids[]=(int)$q->fetchColumn();}
 [$o,$other,$s,$v]=$tokens;[$oid,$otherid,$sid,$vid]=$ids;
 $client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic profit customer') RETURNING id")->fetchColumn();
 $home=homeQ();
 $pid=reqQ($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidQ(),'profile'=>$home],$o,201)['id'];
 $otherpid=reqQ($api,'/v1/admin/home-dna/create',['client_id'=>$client,'request_key'=>uuidQ(),'profile'=>$home],$other,201)['id'];
 $cfg=configQ();$policy=['expected_version'=>0,'config'=>$cfg];
 $base=['property_id'=>$pid,'property_revision'=>1,'policy_version'=>1,'service'=>'residential','frequency'=>'onetime','city'=>'Manchester','crew'=>2,'travel_minutes'=>30,'distance_hundredths'=>1200,'extras'=>(object)['oven'=>1],'proposed_cents'=>null];
 $legacyHash=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.estimates x")->fetchColumn();
 $legacyPrice=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.pricing_versions x")->fetchColumn();
 reqQ($api,'policy',[],'',401);reqQ($api,'policy',[],$s,403);reqQ($api,'policy',[],$v,403);
 reqQ($api,'save-policy',$policy,$s,403);reqQ($api,'save-policy',$policy,$v,403);
 reqQ($api,'policy',[],$o,405,'GET');reqQ($api,'policy',[],$o,415,'POST','text/plain');reqQ($api,'policy',[],$o,400,'POST','application/json',['bad'=>'1']);
 okQ(reqQ($api,'policy',[],$o,200)['policy']===null,'no invented defaults');
 reqQ($api,'calculate',$base,$o,409);
 $bad=$cfg;$bad['hourly_cents']='2200';reqQ($api,'save-policy',['expected_version'=>0,'config'=>$bad],$o,400);
 $bad=$cfg;$bad['margin_bps']=7001;reqQ($api,'save-policy',['expected_version'=>0,'config'=>$bad],$o,400);
 $bad=$cfg;$bad['discount_bps']['onetime']=1;reqQ($api,'save-policy',['expected_version'=>0,'config'=>$bad],$o,400);
 $bad=$cfg;$bad['extras']['oven']['person_minutes']=-1;reqQ($api,'save-policy',['expected_version'=>0,'config'=>$bad],$o,400);
 $bad=$cfg;$bad['extra']=1;reqQ($api,'save-policy',['expected_version'=>0,'config'=>$bad],$o,400);
 okQ(reqQ($api,'save-policy',$policy,$o,201)['version']===1,'initial policy');
 reqQ($api,'save-policy',$policy,$o,409);
 okQ(reqQ($api,'policy',[],$other,200)['policy']===null,'other owner policy isolated');
 reqQ($api,'save-policy',$policy,$other,201);
 reqQ($api,'calculate',$base,$s,403);reqQ($api,'calculate',$base,$v,403);reqQ($api,'calculate',$base,$other,404);
 reqQ($api,'calculate',array_replace($base,['property_id'=>$otherpid]),$o,404);
 reqQ($api,'calculate',array_replace($base,['property_revision'=>2]),$o,409);
 reqQ($api,'calculate',array_replace($base,['policy_version'=>2]),$o,409);
 reqQ($api,'calculate',$base+['total_cost_cents'=>1],$o,400);
 reqQ($api,'calculate',array_replace($base,['crew'=>0]),$o,400);
 reqQ($api,'calculate',array_replace($base,['travel_minutes'=>481]),$o,400);
 reqQ($api,'calculate',array_replace($base,['distance_hundredths'=>-1]),$o,400);
 reqQ($api,'calculate',array_replace($base,['extras'=>(object)['oven'=>null]]),$o,400);
 reqQ($api,'calculate',array_replace($base,['extras'=>(object)['oven'=>11]]),$o,400);
 reqQ($api,'calculate',array_replace($base,['extras'=>(object)['fake'=>1]]),$o,400);
 $q=reqQ($api,'calculate',$base,$o,200);$x=$q['result'];
 // 25 + 30 v1 room person-minutes; extra 30; ceil(85/2)=43 onsite;
 // 2*(43+30)=146 paid minutes; ceil(146*2200/60)=5354;
 // ceil(5354*.2)=1071; materials1600; travel1200; overhead2000.
 okQ($x['person_minutes']===85&&$x['onsite_minutes']===43&&$x['paid_person_minutes']===146,'canonical labor and paid travel');
 okQ($x['wages_cents']===5354&&$x['burden_cents']===1071&&$x['materials_cents']===1600&&$x['travel_cents']===1200,'exact cents breakdown');
 okQ($x['total_cost_cents']===11225&&$x['minimum_price_cents']===16036,'rounded floor and overhead');
 okQ($x['catalog_price_cents']===15500&&$x['recommended_price_cents']===16036,'recommended price protects margin');
 okQ($x['profit_cents']===4811&&$x['contribution_cents']===6811&&$x['margin_bps']===3000,'contribution vs operating profit');
 okQ($x['decision']==='eligible_for_review'&&$x['booking_authorized']===false,'no automatic booking even if eligible');
 okQ((int)$m->query('SELECT count(*) FROM core.smart_quotes')->fetchColumn()===0,'calculate is read-only');
 $below=array_replace($base,['proposed_cents'=>16035]);$y=reqQ($api,'calculate',$below,$o,200)['result'];okQ($y['decision']==='requires_revision'&&$y['margin_bps']<3000,'one cent below margin rejected');
 $zero=reqQ($api,'calculate',array_replace($base,['proposed_cents'=>0]),$o,200)['result'];okQ($zero['margin_bps']===null&&$zero['decision']==='requires_revision'&&$zero['booking_authorized']===false,'zero revenue review');
 okQ(reqQ($api,'calculate',array_replace($base,['city'=>'Other']),$o,200)['result']['decision']==='requires_revision','unknown service area review');
 $weekly=reqQ($api,'calculate',array_replace($base,['frequency'=>'weekly']),$o,200)['result'];okQ($weekly['discount_cents']===0&&$weekly['catalog_price_cents']===15500,'discount respects v1 base floor and extras');
 $saved=reqQ($api,'save',$below+['request_key'=>uuidQ()],$o,201);$id=$saved['id'];
 okQ($saved['result']['decision']==='requires_revision','under-floor draft stored, not authorized');
 $key=uuidQ();$s2=reqQ($api,'save',$base+['request_key'=>$key],$o,201);$id2=$s2['id'];reqQ($api,'save',$base+['request_key'=>$key],$o,409);
 reqQ($api,'get',['id'=>$id],$other,404);reqQ($api,'get',['id'=>$id],$s,403);reqQ($api,'list',['property_id'=>$pid,'after_id'=>0,'limit'=>25],$other,404);
 $page=reqQ($api,'list',['property_id'=>$pid,'after_id'=>0,'limit'=>1],$o,200);okQ($page['items'][0]['id']===$id&&$page['next_after_id']===$id,'keyset first page');
 $page=reqQ($api,'list',['property_id'=>$pid,'after_id'=>$id,'limit'=>1],$o,200);okQ($page['items'][0]['id']===$id2&&$page['next_after_id']===null,'keyset next page');
 // Independent fee rounding, large discount and master document exact cents vector.
 $cfg2=$cfg;$cfg2['fee_bps']=290;$cfg2['fee_fixed_cents']=30;$cfg2['contingency_bps']=500;
 $p2=reqQ($api,'save-policy',['expected_version'=>1,'config'=>$cfg2],$o,201);okQ($p2['version']===2,'append policy version');
 reqQ($api,'calculate',$base,$o,409);reqQ($api,'save',$base+['request_key'=>uuidQ()],$o,409);
 $v2=array_replace($base,['policy_version'=>2]);$f=reqQ($api,'calculate',$v2,$o,200)['result'];
 $cost=$f['total_cost_cents']-$f['processing_fee_cents'];$floor=$f['minimum_price_cents'];$fee=fn(int $p)=>intdiv($p*290+9999,10000)+30;
 okQ($f['contingency_cents']===462&&$f['processing_fee_cents']===$fee($f['proposed_price_cents']),'contingency and processor round up');
 okQ(($floor-$cost-$fee($floor))*10000 >= $floor*3000 && ($floor-1-$cost-$fee($floor-1))*10000 < ($floor-1)*3000,'exact smallest cent with fee');
 $historical=reqQ($api,'get',['id'=>$id],$o,200);okQ($historical['policy_version']===1&&$historical['result']['minimum_price_cents']===16036,'old quote unchanged after policy update');
 $h2=$home;$h2['rooms'][]=['key'=>3,'type'=>'kitchen','size'=>'L','sqft'=>240,'floor'=>'tile','surfaces'=>['stone'],'delicate'=>false,'heavy'=>true];
 reqQ($api,'/v1/admin/home-dna/revise',['id'=>$pid,'expected_revision'=>1,'profile'=>$h2],$o,200);
 reqQ($api,'calculate',$v2,$o,409);$v3=array_replace($v2,['property_revision'=>2]);$new=reqQ($api,'calculate',$v3,$o,200)['result'];okQ($new['person_minutes']>$f['person_minutes'],'new Home DNA revision used');
 $hist=reqQ($api,'get',['id'=>$id2],$o,200);okQ($hist['property_revision']===1&&$hist['result']['person_minutes']===85,'old Home DNA snapshot retained');
 // Pure deterministic independent rounding fixtures using canonical config and room data.
 $p=ProfitIntelligence::policy(json_decode(json_encode($cfg),false,16,JSON_THROW_ON_ERROR));
 $in=ProfitIntelligence::inputs($base);$p['hourly_cents']=6000;$p['burden_bps']=0;$p['materials_cents']=0;$p['mile_cents']=0;$p['overhead_cents']=1300;$p['minimum_cents']=100;
 $in['crew']=1;$in['travel_minutes']=111;$in['distance_hundredths']=0;$in['extras']=array_fill_keys(ProfitIntelligence::EXTRAS,0); // 55+111 paid min=$166, overhead=$13 => $179.
 $z=ProfitIntelligence::calculate($p,$in,$home);okQ($z['total_cost_cents']===17900&&$z['minimum_price_cents']===25572,'master example $179 / 70 percent exact upward rounding');
 $in['proposed_cents']=25571;$z=ProfitIntelligence::calculate($p,$in,$home);okQ($z['decision']==='requires_revision','master example cent below threshold');
 // Enumerate varied integer fee/margin vectors and compare against independent brute-force oracle near the bound.
 foreach([0,1,290,999,1000] as $fb)foreach([0,1,3000,6999,7000] as $mb){
  $p['fee_bps']=$fb;$p['fee_fixed_cents']=17;$p['margin_bps']=$mb;$in['proposed_cents']=null;
  $z=ProfitIntelligence::calculate($p,$in,$home);$fixed=$z['total_cost_cents']-$z['processing_fee_cents'];
  $start=max($p['minimum_cents'],(int)ceil(($fixed+17)*10000/(10000-$mb-$fb)));$actual=null;
  for($c=$start;$c<=$start+12;$c++){if(($c-$fixed-(int)ceil($c*$fb/10000)-17)*10000 >= $c*$mb){$actual=$c;break;}}
  okQ($actual===$z['minimum_price_cents']&&$z['decision']==='eligible_for_review',"fee/margin vector $fb/$mb");
 }
 foreach(['profit_policies','smart_quotes'] as $t){denyQ(fn()=>$r->exec('DELETE FROM core.'.$t),'42501','runtime cannot delete '.$t);denyQ(fn()=>$backup->exec('DELETE FROM core.'.$t),'42501','backup cannot delete '.$t);}
 denyQ(fn()=>$r->exec("UPDATE core.smart_quotes SET result=result"),'42501','runtime cannot rewrite quote');
 denyQ(fn()=>$m->exec("UPDATE core.smart_quotes SET result=result"),'P0001','immutable privileged quote trigger');
 denyQ(fn()=>$m->exec("UPDATE core.profit_policies SET config=config"),'P0001','immutable policy trigger');
 okQ($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.estimates x")->fetchColumn()===$legacyHash,'legacy estimates unchanged');
 okQ($m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY id),'')) FROM core.pricing_versions x")->fetchColumn()===$legacyPrice,'canonical pricing unchanged');
 okQ((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='smart_quote' AND safe_metadata<>'{}'::jsonb")->fetchColumn()===0,'no cost or profile audit metadata');
 okQ((int)$m->query("SELECT count(*) FROM core.audit_events WHERE entity_type='smart_quote' AND action='quote_snapshot' AND outcome='success'")->fetchColumn()===2,'atomic successful snapshot audit');
 $gateway=getenv('HOME_DNA_GATEWAY');if(!is_string($gateway)||!preg_match('/^lirocha-core-lab-[a-f0-9]{12}-home-dna$/D',$gateway))throw new RuntimeException('Missing private gateway');
 $url='http://'.$gateway.':8080';[$status,$html,$headers]=httpQ($url.'/smart-quote');okQ($status===200&&str_contains($html,'Smart Quote v2')&&str_contains($html,'/smart-quote.js'),'actual private HTML');
 okQ((bool)array_filter($headers,fn($x)=>str_starts_with(strtolower($x),'content-security-policy:')),'existing CSP retained');
 [$status,$js]=httpQ($url.'/smart-quote.js');okQ($status===200&&str_contains($js,'admin/smart-quote/')&&!str_contains($js,'localStorage'),'private JS no persistent token');
 okQ(httpQ($url.'/api'.QROOT.'policy','POST',[])[0]===401,'gateway anonymous denied');
 okQ(httpQ($url.'/api'.QROOT.'policy','POST',[],$o,'https://example.invalid')[0]===403,'gateway foreign origin denied');
 okQ(httpQ($url.'/api'.QROOT.'policy','POST',[],$o,null)[0]===403,'gateway missing origin denied');
 okQ(httpQ($url.'/api'.QROOT.'policy','POST',[],$s)[0]===403,'gateway staff denied');
 [$status,$raw]=httpQ($url.'/api'.QROOT.'calculate','POST',$v3,$o);okQ($status===200&&json_decode($raw,true)['result']['person_minutes']===$new['person_minutes'],'actual gateway owner calculation');
 okQ(httpQ($url.'/api'.QROOT.'get','POST',['id'=>$id],$other)[0]===404,'gateway scoped owner');
 okQ(httpQ($url.'/api'.QROOT.'unknown','POST',[],$o)[0]===404,'exact gateway allowlist');
 okQ(httpQ($url.'/api'.QROOT.'policy','GET',null,$o)[0]===405,'gateway method denied');
 $tables=['profit_policies'=>'owner_id,version','smart_quotes'=>'id'];$hashes=[];
 foreach($tables as $table=>$order)$hashes[$table]=$m->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn();
 $env=['PATH'=>getenv('PATH'),'CORE_LAB'=>'1'];okQ(quietQ(['php',__DIR__.'/../bin/backup.php','profit-intelligence.dump'],$env)===0,'backup includes profit data');
 $admin->exec('DROP DATABASE core_restore WITH (FORCE)');$admin->exec('CREATE DATABASE core_restore');$admin->exec('REVOKE CONNECT ON DATABASE core_restore FROM PUBLIC');
 $env=['PATH'=>getenv('PATH'),'PGPASSWORD'=>Database::secret('admin'),'PGCONNECT_TIMEOUT'=>'5'];
 okQ(quietQ(['/usr/lib/postgresql/18/bin/pg_restore','-h','db','-U','core_admin','-d','core_restore','--exit-on-error','--no-owner','--no-acl','/lab-backups/profit-intelligence.dump'],$env)===0,'restore fresh isolated DB');
 $rest=Database::connect('admin','core_restore');foreach($tables as $table=>$order)okQ($rest->query("SELECT md5(coalesce(string_agg(to_jsonb(x)::text,',' ORDER BY $order),'')) FROM core.$table x")->fetchColumn()===$hashes[$table],'restored '.$table.' digest');
 denyQ(fn()=>$rest->exec('UPDATE core.smart_quotes SET result=result'),'P0001','restored immutable quote trigger');
 okQ((int)$rest->query("SELECT count(*) FROM pg_constraint WHERE conrelid='core.smart_quotes'::regclass AND contype='f'")->fetchColumn()===4,'restored four foreign keys');
 okQ((int)$rest->query("SELECT count(*) FROM pg_indexes WHERE schemaname='core' AND indexname='smart_quotes_owner_property'")->fetchColumn()===1,'restored owner index');
 unlink('/lab-backups/profit-intelligence.dump');echo "Smart Quote: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,'Smart Quote failure: '.$e->getMessage()."\n");exit(1);}
