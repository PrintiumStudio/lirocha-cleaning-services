<?php
declare(strict_types=1);
require_once __DIR__.'/contracts-locale.php';
use Synmeron\Helena\Booking\{BK,TurnoverBridge};
use Synmeron\Helena\Sales\SL;
use Synmeron\Helena\Conversation\VC;
use Synmeron\Helena\Orchestration\QuotaLedger;
$s=bookings();$e=bookEngine($s);$a=actor(71);
$r=br($e,$a,bq(null,'human review',['mode'=>'conversation','payload'=>['mode'=>'greeting','topic'=>null,'assist'=>false]]),'bridge');ck($r['data']['code']==='greeting','actual HAI06');
$q=bq(null,'human review',['mode'=>'conversation','payload'=>['mode'=>'help','topic'=>null,'assist'=>true]]);br($e,$a,$q,'pending');
$child=VC::child(SL::child(BK::child($q['id'],'conversation'),'conversation_turn'),'assistance');$ledger=new QuotaLedger(db('control'));ck($ledger->status($child)['state']==='queued','actual HAI02A queue');
br($e,$a,bq(null,'human review',['mode'=>'advance','payload'=>['id'=>$q['id']]]),'bridge');ck($ledger->status($child)['state']==='complete','explicit tick');
$id=manualDoc();$r=br($e,$a,bq(null,'human review',['mode'=>'evidence','payload'=>['topic'=>'manual']]),'bridge');ck(in_array($id,array_column($r['data']['references'],'document_id'),true),'actual HAI02 RAG');
$ev=evidence();$r=br($e,$a,bq(null,'human review',['mode'=>'evidence','payload'=>['topic'=>'safety']]),'bridge');ck(in_array($ev['document'],array_column($r['data']['references'],'document_id'),true),'HAI03 reviewed linked proof');
$pid=product(chem(),evidenceBridge(),'benign');$r=br($e,$a,bq(null,'human review',['mode'=>'chemical','payload'=>chemicalSlots($pid)['chemical']]),'bridge');ck($r['data']['status']==='fixture_validated','HAI04 actual fixture');
skill(cleaning(),'glass_mirrors');$r=br($e,$a,bq(null,'human review',['mode'=>'cleaning','payload'=>cleaningSlots()['cleaning']]),'bridge');ck($r['data']['status']==='fixture_preview','HAI05 actual fixture');
$b=actor(72);$x=bookEngine($s,['fixture-local'=>'unknown']);$q=bq(null,'human review',['mode'=>'conversation','payload'=>['mode'=>'help','topic'=>null,'assist'=>true]]);br($x,$b,$q,'pending');br($x,$b,bq(null,'human review',['mode'=>'advance','payload'=>['id'=>$q['id']]]),'review');
$linens=['sheets','pillowcases','bath_towels','hand_towels','bath_mats'];$v=['property'=>uid(),'source_revision'=>1,'checkout'=>'2027-01-10T15:00:00Z','next_arrival'=>'2027-01-10T20:00:00Z','buffer_minutes'=>30,'cleaning_minutes'=>120,'required'=>array_fill_keys($linens,1),'counts'=>array_fill_keys($linens,['clean'=>1,'dirty'=>0,'damaged'=>0,'missing'=>0]),'facts'=>array_fill_keys(['current_plan','current_service','completed','inspection_finalized','inspection_passed'],true)];
$r=br($e,$a,bq(null,'turnover',['expected'=>0,'input'=>$v]),'turnover');ck($r['data']['window']['available_minutes']===270&&$r['data']['readiness']['eligible']&&!$r['data']['actual_completion_verified'],'actual RentalPlanner and linen result');
$v['next_arrival']=null;$r=TurnoverBridge::assess($v);ck(!$r['window']['feasible']&&!$r['readiness']['eligible'],'unknown deadline');
$v['next_arrival']='2027-01-10T20:00:00Z';$v['counts']['sheets']['clean']=0;ck(!TurnoverBridge::assess($v)['readiness']['eligible'],'linen shortage');
echo "Actual HAI01-06 bridge, explicit fixture assistance, RAG and chemical/cleaning, Airbnb window/linen/readiness: PASS\n";

