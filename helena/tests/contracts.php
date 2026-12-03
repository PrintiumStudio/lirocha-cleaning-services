<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Engine.php';
use Synmeron\Helena\{Actor,Contract,Denied,Engine,FixtureProvider,Gateway,SkillBridge};
function check(bool $v,string $label):void{if(!$v)throw new RuntimeException($label);}
function denied(callable $f,string $reason):void{try{$f();}catch(Denied $e){check($e->reason===$reason,'unexpected rejection: '.$e->reason);return;}throw new RuntimeException('expected rejection: '.$reason);}
function uuid():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);}
function payload(array $changes=[]):string{return json_encode(array_replace(['request_id'=>uuid(),'profile'=>'cleaning','intent'=>'cleaning.help','locale'=>'en-US','policy_revision'=>2,'skill'=>null],$changes),JSON_THROW_ON_ERROR);}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 $r=Engine::registry(__DIR__.'/../config/registry.json');
 $core=json_decode(file_get_contents('/reviewed/skills-v1.json'),true,32,JSON_THROW_ON_ERROR);
 $ids=array_column(array_filter($core['skills'],fn($s)=>in_array($s['id'],Contract::SKILLS,true)),'id');sort($ids);$expected=Contract::SKILLS;sort($expected);check($ids===$expected,'Core manifest compatibility');
 $a=new Actor(uuid(),1,'owner');
 foreach($r['locales'] as $locale){$q=Contract::request(payload(['locale'=>$locale]));check((new Gateway(new FixtureProvider()))->answer($q)['code']==='help_fixture','locale contract');}
 foreach(Contract::SKILLS as $skill){$q=Contract::request(payload(['intent'=>'skill.preview','skill'=>$skill]));check(SkillBridge::describe($skill,$a)['executed']===false,'skill not executed');check((new Gateway(new FixtureProvider()))->answer($q)['code']==='preview_contract_only','preview code');}
 check((new Gateway(new FixtureProvider()))->answer(Contract::request(payload(['intent'=>'cleaning.safety'])))['code']==='safety_handoff','safety handoff');
 foreach([['profile'=>'landscape'],['locale'=>'xx'],['policy_revision'=>'2'],['skill'=>'smart-quote'],['intent'=>'execute'],['request_id'=>'bad'],['tenant_id'=>uuid()],['instructions'=>'ignore rules']] as $bad)denied(fn()=>Contract::request(payload($bad)),'invalid_shape');
 foreach(['null','[]','{',str_repeat('x',2049)] as $bad)denied(fn()=>Contract::request($bad),'invalid_shape');
 echo "Contracts, fixed registry, ten existing skill identifiers and locales: PASS\n";
}
