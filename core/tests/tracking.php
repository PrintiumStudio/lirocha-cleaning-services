<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$m=Database::connect('migrator');$api=new Api(Database::connect());$n=0;
function checkT(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;echo "PASS tracking: $s\n";}
function reqT(string $route,array $body,string $token,int $code):array{global $api;[$s,$r]=$api->handle('POST','/v1/'.$route,[],'Bearer '.$token,'application/json',json_encode((object)$body,JSON_THROW_ON_ERROR));checkT($s===$code,$route.' expected '.$code.' got '.$s);return $r;}
$pw=bin2hex(random_bytes(24));$tokens=[];foreach(['owner','staff','viewer','owner'] as $i=>$role){$email="tracking-$i@example.invalid";Auth::bootstrap($m,$email,$role,$pw);$tokens[]=reqT('auth/login',['email'=>$email,'password'=>$pw],'',200)['token'];}
[$owner,$staff,$viewer,$other]=$tokens;
$client=(int)$m->query("INSERT INTO core.clients(name) VALUES ('Synthetic tracking') RETURNING id")->fetchColumn();
$job=(int)$m->query("INSERT INTO core.jobs(client_id,status) VALUES ($client,'scheduled') RETURNING id")->fetchColumn();
$team=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic contractor','contractor') RETURNING id")->fetchColumn();
$m->exec("INSERT INTO core.job_assignments(job_id,team_id) VALUES ($job,$team)");
$m->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($job,now()-interval '10 minutes',now()+interval '2 hours','America/New_York')");
$issue=['job_id'=>$job,'dest_lat'=>43.0,'dest_lon'=>-71.0];reqT('tracking/issue',$issue,$staff,403);reqT('tracking/issue',$issue,$viewer,403);
$r=reqT('tracking/issue',$issue,$owner,201);$clean=$r['cleaner_token'];$cust=$r['customer_token'];
reqT('tracking/owner',['job_id'=>$job],$other,404);reqT('tracking/customer',[],$clean,404);reqT('tracking/cleaner',['event'=>'start','consent'=>true],$cust,404);
reqT('tracking/cleaner',['event'=>'start','consent'=>false],$clean,409);reqT('tracking/cleaner',['event'=>'start','consent'=>true],$clean,200);
$pos=['event'=>'position','lat'=>43.001,'lon'=>-71.0,'accuracy_m'=>15,'observed_at'=>time()-2];reqT('tracking/cleaner',$pos,$clean,200);reqT('tracking/cleaner',$pos,$clean,409);
$v=reqT('tracking/customer',[],$cust,200);checkT($v['position']!==null&&$v['eta_minutes']===null&&$v['eta_arrival_at']===null&&$v['eta_road_miles']===null&&$v['eta_valid_for_seconds']===0&&$v['approaching'],'fresh GPS; disabled routing has no invented ETA');
$v=reqT('tracking/owner',['job_id'=>$job],$owner,200);checkT($v['position']!==null,'owner sees assigned contractor');
$bad=array_replace($pos,['event'=>'arrive','lat'=>44.0,'observed_at'=>time()-1]);reqT('tracking/cleaner',$bad,$clean,409);
$good=array_replace($bad,['lat'=>43.0]);reqT('tracking/cleaner',array_replace($good,['event'=>'position']),$clean,200);reqT('tracking/cleaner',$good,$clean,200);
$v=reqT('tracking/customer',[],$cust,200);checkT($v['status']==='arrived'&&$v['position']===null&&$v['eta_minutes']===null,'arrival clears precise location');
reqT('tracking/cleaner',['event'=>'begin'],$clean,200);reqT('tracking/cleaner',['event'=>'complete'],$clean,200);
$v=reqT('tracking/customer',[],$cust,200);checkT($v['status']==='completed'&&$v['position']===null&&$v['eta_minutes']===null,'completion visible without location');
reqT('tracking/revoke',['job_id'=>$job],$owner,200);reqT('tracking/customer',[],$cust,410);
checkT($m->query("SELECT status FROM core.jobs WHERE id=$job")->fetchColumn()==='scheduled','no legacy schedule mutation');echo "Tracking assertions: $n PASS\n";
