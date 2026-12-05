<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';final class BriefingComposer{static function compose(array $s,string $l,array $alerts):array{CM::one($l,CM::LOCALES);$c=[];$m=[];foreach($s['sources'] as $d=>$r){$c[$d]=['kind'=>$r['kind'],'status'=>$r['status'],'period'=>$r['period'],'captured_at'=>$r['captured_at']];$m[$d]=$r['metrics'];}return ['template'=>'executive_fixture_v1','locale'=>$l,'coverage'=>$c,'metrics'=>$m,'priority_alerts'=>array_map(fn($a)=>['rule'=>$a['rule'],'domain'=>$a['domain'],'severity'=>$a['severity'],'priority'=>$a['priority'],'current'=>$a['current']??false,'lifecycle'=>$a['lifecycle']??'open'],array_slice($alerts,0,5)),'forecast'=>false,'actual_revenue'=>false];}}
