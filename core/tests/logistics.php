<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
use LiRocha\Core\Api;
use LiRocha\Core\RoutePlanner;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';
require __DIR__.'/../src/Api.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS logistics: $label\n";}
function callApi(Api $api,string $path,array $body,string $token,int $code=200,string $method='POST',string $type='application/json',array $query=[]):array{
 [$status,$r]=$api->handle($method,$path,$query,$token===''?'':'Bearer '.$token,$type,json_encode((object)$body,JSON_THROW_ON_ERROR));
 check($status===$code,"$method $path expected $code actual $status");return $r;
}
try{
 $m=Database::connect('migrator');$r=Database::connect();$api=new Api($r);$pw=bin2hex(random_bytes(24));$tokens=[];
 foreach(['owner','staff','viewer'] as $role){$email='logistics-'.$role.'@example.invalid';Auth::bootstrap($m,$email,$role,$pw);$tokens[$role]=callApi($api,'/v1/auth/login',['email'=>$email,'password'=>$pw],'')['token'];}
 $o=$tokens['owner'];$s=$tokens['staff'];$v=$tokens['viewer'];$root='/v1/admin/logistics/';
 $job=function(string $city)use($api,$o):int{
  $l=callApi($api,'/v1/leads',['name'=>'Synthetic logistics','email'=>'logistics-lead@example.invalid','phone'=>'5550100','city'=>$city,'service'=>'Residential Cleaning'],$o,201)['id'];
  callApi($api,'/v1/admin/leads/'.$l.'/transition',['expected_status'=>'new','status'=>'contacted'],$o);
  callApi($api,'/v1/admin/leads/'.$l.'/convert',['expected_status'=>'contacted'],$o,201);
  $e=callApi($api,'/v1/admin/estimates',['lead_id'=>$l,'version'=>1,'rooms'=>[['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0]],'service'=>'residential','frequency'=>'weekly','city'=>$city,'estimated_price'=>120],$o,201)['id'];
  callApi($api,'/v1/admin/estimates/'.$e.'/transition',['expected_status'=>'draft','status'=>'requested'],$o);
  callApi($api,'/v1/admin/estimates/'.$e.'/transition',['expected_status'=>'requested','status'=>'accepted'],$o);
  return callApi($api,'/v1/admin/jobs',['estimate_id'=>$e],$o,201)['id'];
 };
 $candidate=$job('Nashua');$a=$job('Bedford');$b=$job('Manchester');$cancel=$job('Other');
 $schedule=function(int $id,string $start,string $end,string $expected='pending')use($api,$o){return callApi($api,'/v1/admin/jobs/'.$id.'/schedule',['expected_status'=>$expected,'starts_at'=>$start,'ends_at'=>$end,'timezone'=>'America/New_York'],$o);};
 $schedule($a,'2090-01-10T09:00:00-05:00','2090-01-10T10:00:00-05:00');
 $schedule($b,'2090-01-11T09:00:00-05:00','2090-01-11T10:00:00-05:00');
 $schedule($cancel,'2090-01-12T09:00:00-05:00','2090-01-12T10:00:00-05:00');
 callApi($api,'/v1/admin/jobs/'.$cancel.'/transition',['expected_status'=>'scheduled','status'=>'cancelled'],$o);
 $payload=['job_id'=>$candidate,'start_date'=>'2090-01-10','days'=>3];
 callApi($api,$root.'context',$payload,'',401);callApi($api,$root.'context',$payload,$v,403);
 callApi($api,$root.'context',$payload,$o,405,'GET');callApi($api,$root.'context',$payload,$o,415,'POST','text/plain');
 callApi($api,$root.'context',$payload,$o,400,'POST','application/json',['x'=>'1']);
 callApi($api,$root.'context',$payload+['address'=>'not allowed'],$o,400);
 callApi($api,$root.'context',array_replace($payload,['days'=>8]),$o,400);
 callApi($api,$root.'context',array_replace($payload,['start_date'=>'2090-02-30']),$o,400);
 callApi($api,$root.'context',array_replace($payload,['job_id'=>$a]),$o,409);
 $c=callApi($api,$root.'context',$payload,$s);check($c['candidate']['duration_minutes']===25&&$c['candidate']['price_cents']===12000,'authoritative persisted duration and price');
 check(count($c['days'][0]['visits'])===1&&count($c['days'][1]['visits'])===1&&count($c['days'][2]['visits'])===0,'real schedule and cancelled exclusion');
 check(!str_contains(json_encode($c),'@example.invalid'),'no customer PII');
 $legs=[];foreach($c['required_legs'] as $leg){$near=in_array($a,[$leg['from'],$leg['to']],true)&&in_array($candidate,[$leg['from'],$leg['to']],true);
  $legs[]=$leg+['minutes'=>$near?5:30,'tenths_mile'=>$near?20:150];}
 $plan=['state'=>'NH','work_start'=>480,'work_end'=>1020,'lunch_start'=>720,'lunch_end'=>750,'buffer_minutes'=>10,'cost_cents_per_mile'=>70,'legs'=>$legs];
 $p=$payload+['context_revision'=>$c['context_revision'],'planning'=>$plan];
 $snap=fn()=>json_encode($m->query("SELECT j.id,j.status,s.starts_at,s.ends_at FROM core.jobs j LEFT JOIN core.schedules s ON s.job_id=j.id ORDER BY j.id")->fetchAll());
 $before=$snap();$out=callApi($api,$root.'recommend',$p,$o);
 check($out['schedule_modified']===false&&$out['service_area']==='within_60_minutes_on_supplied_inputs','preview only and conditional coverage');
 check(count($out['recommendations'])===3&&$out['recommendations'][0]['date']==='2090-01-10','prefer adjacent existing route');
 check($out['recommendations'][0]['extra_travel_minutes']===5&&$out['recommendations'][0]['extra_tenths_mile']===20&&$out['recommendations'][0]['extra_drive_cost_cents']===140,'incremental distance/time/cost');
 foreach($out['recommendations'] as $opt){check($opt['end_minute']-$opt['start_minute']===25,'duration retained');check($opt['end_minute']<=720||$opt['start_minute']>=750,'lunch respected');}
 check($before===$snap(),'no schedule changes');
 callApi($api,$root.'recommend',$p,$v,403);
 $bad=$p;$bad['planning']['state']='ME';callApi($api,$root.'recommend',$bad,$o,400);
 $bad=$p;$bad['planning']['legs'][]=$legs[0];callApi($api,$root.'recommend',$bad,$o,400);
 $bad=$p;$bad['planning']['legs'][0]['minutes']=-1;callApi($api,$root.'recommend',$bad,$o,400);
 $bad=$p;$bad['planning']['legs']=[];$out=callApi($api,$root.'recommend',$bad,$o);check($out['service_area']==='missing_hq_travel'&&!$out['recommendations'],'unknown travel fails closed');
 $bad=$p;foreach($bad['planning']['legs'] as &$leg)if($leg['from']==='HQ'&&$leg['to']===$candidate)$leg['minutes']=61;unset($leg);
 $out=callApi($api,$root.'recommend',$bad,$o);check($out['service_area']==='manual_review_over_60_minutes'&&!$out['recommendations'],'61 minute service area manual review');
 $bad=$p;$bad['planning']['state']='MA';foreach($bad['planning']['legs'] as &$leg)if($leg['from']==='HQ'&&$leg['to']===$candidate)$leg['minutes']=60;unset($leg);
 $out=callApi($api,$root.'recommend',$bad,$o);check($out['service_area']==='within_60_minutes_on_supplied_inputs','60 minute boundary MA');
 $bad=$p;$bad['planning']['legs']=array_values(array_filter($legs,fn($l)=>$l['from']!==$a&&$l['to']!==$a));
 $out=callApi($api,$root.'recommend',$bad,$o);check(!in_array('2090-01-10',array_column($out['recommendations'],'date'),true),'missing baseline leg excludes day');
 $schedule($a,'2090-01-10T10:00:00-05:00','2090-01-10T11:00:00-05:00','scheduled');
 callApi($api,$root.'recommend',$p,$o,409);
 $fresh=callApi($api,$root.'context',$payload,$o);check($fresh['context_revision']!==$c['context_revision'],'stale context changes');
 $out=callApi($api,$root.'context',array_replace($payload,['start_date'=>'2090-03-12','days'=>7]),$o);check(count($out['days'])===7,'maximum seven days');
 foreach($tokens as $t)callApi($api,'/v1/auth/logout',[],$t);
 echo "Smart logistics: $n checks PASS\n";
}catch(Throwable $e){fwrite(STDERR,'Smart logistics failed: '.($e instanceof PDOException?'SQLSTATE '.$e->getCode():($e instanceof RuntimeException?$e->getMessage():'Unexpected error'))."\n");exit(1);}
