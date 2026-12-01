<?php
declare(strict_types=1);
use LiRocha\Core\RoadRouting;
use LiRocha\Core\RoutePlanner;
require __DIR__.'/../src/RoadRouting.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS routing: $label\n";}
function rejects(callable $f,string $class,string $label):void{try{$f();}catch(Throwable $e){check($e instanceof $class,$label);return;}throw new RuntimeException($label);}
$base=['lat'=>42.9956,'lon'=>-71.4548];
$points=[['job_id'=>1,'lat'=>42.3601,'lon'=>-71.0589]];
$edges=[['from'=>'HQ','to'=>1],['from'=>1,'to'=>'HQ']];
$call=fn()=>RoadRouting::matrix($edges,$points,$base);
if(($argv[1]??'')==='--unavailable'){rejects($call,RuntimeException::class,'engine loss fails closed');exit;}
$legs=null;
for($i=0;$i<45;$i++){try{$legs=$call();break;}catch(RuntimeException){sleep(2);}}
check(is_array($legs)&&count($legs)===2,'regional service ready; both interstate directions');
if(($argv[1]??'')==='--ready')exit;
foreach($legs as $leg){check($leg['minutes']>0&&$leg['minutes']<=180,'interstate estimated duration bounded');check($leg['tenths_mile']>=400&&$leg['tenths_mile']<=1000,'interstate road distance plausible');}
check(RoutePlanner::roadUnits(60.01,160.94)===['minutes'=>2,'tenths_mile'=>2],'round upward');
rejects(fn()=>RoutePlanner::roadUnits(-1,12),RuntimeException::class,'negative engine metric');
rejects(fn()=>RoadRouting::matrix($edges,[],$base),InvalidArgumentException::class,'missing job coordinate');
rejects(fn()=>RoadRouting::matrix($edges,[$points[0],$points[0]],$base),InvalidArgumentException::class,'duplicate job');
rejects(fn()=>RoadRouting::matrix($edges,[['job_id'=>2,'lat'=>42.36,'lon'=>-71.05]],$base),InvalidArgumentException::class,'unknown job');
rejects(fn()=>RoadRouting::matrix($edges,[['job_id'=>1,'lat'=>42.36,'lon'=>-120]],$base),InvalidArgumentException::class,'outside region');
rejects(fn()=>RoadRouting::matrix($edges,[['job_id'=>1,'lat'=>42.4,'lon'=>-70.0]],$base),RuntimeException::class,'ocean point cannot snap to road');
putenv('LR_ROAD_ROUTING=0');rejects($call,RuntimeException::class,'feature disabled fails closed');putenv('LR_ROAD_ROUTING=1');
// Same pinned engine, deterministic one-way loop fixture; no approximation of directionality.
$url='http://routing-fixture:5000/table/v1/driving/-70.998,43;-70.992,43?annotations=duration,distance&radiuses=30;30&generate_hints=false';
$d=null;
for($i=0;$i<30;$i++){try{$raw=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>2,'follow_location'=>0]]));if(is_string($raw)){$d=json_decode($raw,true,16,JSON_THROW_ON_ERROR);break;}}catch(Throwable){}sleep(1);}
check(is_array($d)&&($d['code']??null)==='Ok','actual directional fixture response');
check(($d['distances'][0][1]??0)>100&&($d['distances'][1][0]??0)>2*$d['distances'][0][1],'one-way reverse route materially longer');
check(($d['durations'][1][0]??0)>($d['durations'][0][1]??INF),'one-way directed time');
echo "Smart Routing: $n checks PASS\n";
