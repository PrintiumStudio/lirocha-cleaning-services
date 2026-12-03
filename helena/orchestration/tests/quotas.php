<?php
declare(strict_types=1);
require_once __DIR__.'/routing.php';
use Synmeron\Helena\Orchestration\{OC,QuotaLedger,RequestQueue};
$d=db('control');$l=new QuotaLedger($d);$mode=$argv[1]??'race';
if($mode==='enqueue'){$id=$argv[2];$q=request(['id'=>$id,'purpose'=>'cleaning.safety','input_tokens'=>100,'max_output_tokens'=>100]);(new RequestQueue($d))->enqueue($q);exit;}
if($mode==='race'){
 $id=$argv[2];$r=$l->reserve($id,['fixture-a','fixture-b']);echo $r['state']."\n";
 if($r['state']==='reserved')echo $r['attempt']."\n";
 exit;
}
if($mode==='foreign'){$r=$l->status($argv[2]);ck($r['state']==='not_found','foreign control job invisible');echo "Control tenant scope: PASS\n";exit;}
if($mode==='expired'){$r=$l->reserve($argv[2],['fixture-a']);ck($r['state']==='expired','TTL');echo "Queue TTL: PASS\n";exit;}
throw new RuntimeException('invalid test mode');
