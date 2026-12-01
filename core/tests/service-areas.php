<?php
declare(strict_types=1);
use LiRocha\Core\{Database,Auth,Api,ServiceAreas,RoutePlanner};
require __DIR__.'/../src/Database.php';require __DIR__.'/../src/Auth.php';require __DIR__.'/../src/Api.php';
$m=Database::connect('migrator');$api=new Api(Database::connect());$n=0;
function checkA(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;echo "PASS area: $s\n";}
function reqA(string $route,array $body,string $token,int $code):array{global $api;[$s,$r]=$api->handle('POST','/v1/'.$route,[],'Bearer '.$token,'application/json',json_encode((object)$body,JSON_THROW_ON_ERROR));checkA($s===$code,$route.' expected '.$code.' got '.$s);return $r;}
$pw=bin2hex(random_bytes(24));$tokens=[];foreach(['owner','staff','viewer','owner'] as $i=>$role){$email="area-$i@example.invalid";Auth::bootstrap($m,$email,$role,$pw);$tokens[]=reqA('auth/login',['email'=>$email,'password'=>$pw],'',200)['token'];}
[$o,$s,$v,$other]=$tokens;$r='admin/service-areas/';
$st=reqA($r.'states',[],$s,200);checkA(count($st['items'])===51,'50 states plus DC');checkA(in_array('DC',array_column($st['items'],'code'),true),'DC exists');reqA($r.'states',[],$v,403);
reqA($r.'manual',['state'=>'XX','name'=>'Invalid'],$o,400);reqA($r.'manual',['state'=>'NH','name'=>'Test Manchester'],$s,403);
$k=reqA($r.'manual',['state'=>'NH','name'=>'Test Manchester'],$o,201)['key'];
$k2=reqA($r.'manual',['state'=>'MA','name'=>'Test Manchester'],$o,201)['key'];checkA($k!==$k2,'same name in two states stays distinct');
$found=reqA($r.'search',['state'=>'NH','prefix'=>'Test Man'],$s,200);checkA(count($found['items'])===1&&$found['items'][0]['kind']==='manual','manual distinct from Census');
$a=['base_state'=>'NH','base_key'=>$k,'base_lat'=>43.0,'base_lon'=>-71.0,'states'=>['NH','MA'],'included'=>[],'excluded'=>[],'mode'=>'road','max_miles'=>40,'max_minutes'=>60,'expected_revision'=>0];
reqA($r.'save',$a,$s,403);reqA($r.'save',array_replace($a,['max_miles'=>0]),$o,400);$p=reqA($r.'save',$a,$o,200)['policy'];checkA($p['revision']===1,'revision initial');reqA($r.'save',$a,$o,409);reqA($r.'save',array_replace($a,['expected_revision'=>1]),$other,403);
$t=(int)$m->query("INSERT INTO core.team_members(display_name,work_role) VALUES ('Synthetic area contractor','contractor') RETURNING id")->fetchColumn();
reqA($r.'team',['team_id'=>$t,'states'=>['NH','NY'],'max_miles'=>20,'max_minutes'=>45],$o,400);reqA($r.'team',['team_id'=>$t,'states'=>['NH'],'max_miles'=>41,'max_minutes'=>45],$o,400);
reqA($r.'team',['team_id'=>$t,'states'=>['NH'],'max_miles'=>20,'max_minutes'=>45],$o,200);
$e=['state'=>'NH','locality_key'=>$k,'team_id'=>$t,'destination_lat'=>null,'destination_lon'=>null,'road_out_miles'=>20,'road_in_miles'=>20,'out_minutes'=>45,'in_minutes'=>45];
$d=reqA($r.'evaluate',$e,$s,200);checkA($d['decision']==='within_supplied_inputs_only'&&!$d['booking_authorized']&&!$d['verified'],'boundary does not authorize booking');
foreach([['road_out_miles'=>20.1,'decision'=>'outside_miles'],['road_in_miles'=>null,'decision'=>'manual_review_road_distance'],['in_minutes'=>46,'decision'=>'outside_time'],['state'=>'MA','locality_key'=>$k2,'decision'=>'outside_state']] as $case){$expect=$case['decision'];unset($case['decision']);$d=reqA($r.'evaluate',array_replace($e,$case),$s,200);checkA($d['decision']===$expect,$expect);}
$p=reqA($r.'save',array_replace($a,['mode'=>'air','excluded'=>[$k2],'expected_revision'=>1]),$o,200)['policy'];
$d=reqA($r.'evaluate',$e,$s,200);checkA($d['decision']==='manual_review_coordinates','unknown coordinates not zero');
$d=reqA($r.'evaluate',array_replace($e,['destination_lat'=>43.0,'destination_lon'=>-71.0]),$s,200);checkA($d['decision']==='within_supplied_inputs_only'&&$d['air_miles']===0.0,'zero distance exact');
$d=reqA($r.'evaluate',array_replace($e,['team_id'=>null,'state'=>'MA','locality_key'=>$k2]),$s,200);checkA($d['decision']==='excluded_locality','exclude priority');
$context=['candidate'=>['job_id'=>999,'duration_minutes'=>30,'price_cents'=>12000],'days'=>[['date'=>'2090-01-01','visits'=>[],'blocked'=>false]],'coverage_policy'=>$p];
$plan=['state'=>'NH','work_start'=>480,'work_end'=>1020,'lunch_start'=>720,'lunch_end'=>750,'buffer_minutes'=>0,'cost_cents_per_mile'=>50,'legs'=>[['from'=>'HQ','to'=>999,'minutes'=>30,'tenths_mile'=>200],['from'=>999,'to'=>'HQ','minutes'=>30,'tenths_mile'=>200]]];
$out=RoutePlanner::recommend($context,$plan);checkA($out['service_area']==='manual_review_locality'&&!$out['recommendations'],'configured exclusions require locality in logistics');
$out=RoutePlanner::recommend($context,$plan+['locality_key'=>$k,'destination_lat'=>43.0,'destination_lon'=>-71.0]);checkA($out['service_area']==='within_supplied_inputs_only'&&count($out['recommendations'])===1,'configured policy gates planner');
echo "Service areas: $n assertions PASS\n";
