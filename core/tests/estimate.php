<?php
declare(strict_types=1);
use LiRocha\Core\Estimate;
require __DIR__.'/../src/Estimate.php';
$n=0;
function verify(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function reject(array $input):void{try{Estimate::calculate($input);}catch(InvalidArgumentException){verify(true,'invalid input');return;}throw new RuntimeException('Invalid estimate accepted');}
try{
 $vectors=json_decode(file_get_contents(__DIR__.'/estimator-vectors.json'),false,32,JSON_THROW_ON_ERROR);
 foreach($vectors as $v){$a=(array)$v->input;$a['version']=1;$r=Estimate::calculate($a);
  foreach((array)$v->expected as $key=>$expected)verify($r[$key]==$expected,$v->name.' '.$key);
 }
 $a=(array)$vectors[0]->input;$a['version']=1;
 reject($a+['extra'=>1]);reject(array_replace($a,['version'=>2]));reject($a+['estimated_price'=>1]);
 reject(array_replace($a,['city'=>'Boston']));reject(array_replace($a,['frequency'=>'invalid']));
 $r=clone $a['rooms'][0];$r->position=1;
 reject(array_replace($a,['rooms'=>[$a['rooms'][0],$r]]));
 $many=[];for($i=0;$i<41;$i++){$r=clone $a['rooms'][0];$r->id=$i+1;$r->position=$i;$many[]=$r;}
 reject(array_replace($a,['rooms'=>$many]));
 $r=clone $a['rooms'][0];$r->heavy='false';reject(array_replace($a,['rooms'=>[$r]]));
 $r=clone $a['rooms'][0];$r->position=2;reject(array_replace($a,['rooms'=>[$r]]));
 $r=clone $a['rooms'][0];$r->size='XL';reject(array_replace($a,['rooms'=>[$r]]));
 echo "Estimator PHP vectors: $n assertions PASS\n";
}catch(Throwable $e){fwrite(STDERR,"Estimator PHP failed after $n assertions (".get_class($e).")\n");exit(1);}
