<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Command\{AlertPolicy,RiskPolicy,CM};
$s=commandStore();$e=commandEngine($s);$a=actor(107);configPolicy($e,$a,['finance_negative_margin'=>0,'finance_overdue_receivable'=>500]);publishFixture($e,$a,financeFixture());$x=captureFixture($e,$a,['finance','quality']);$r=cr($e,$a,cq('alerts',['mode'=>'list'],$x['snapshot']),'alerts');ck(count($r['alerts'])===3&&$r['alerts'][0]['rule']==='source_missing','coverage priority');$o=findAlert($e,$a,$x['snapshot'],'finance_negative_margin');cr($e,$a,cq('alerts',['mode'=>'acknowledge','ordinal'=>$o],$x['snapshot']),'alerts');$r=cr($e,$a,cq('alerts',['mode'=>'list'],$x['snapshot']),'alerts');ck($r['alerts'][$o-1]['lifecycle']==='acknowledge','not resolution');echo "Deterministic alert priority, explicit thresholds, lifecycle, missing data not green: PASS\n";
