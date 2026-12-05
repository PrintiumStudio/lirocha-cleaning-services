<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/MetricRegistry.php';
require_once __DIR__.'/../../src/SkillBridge.php';
require_once '/app/src/EnterpriseSLA.php';
use Synmeron\Helena\{Actor,Denied,SkillBridge};
use LiRocha\Core\EnterpriseSLA;
final class CoreFixtureBridge{
 static function day(string $at):string{return (new \DateTimeImmutable($at))->setTimezone(new \DateTimeZone('America/New_York'))->format('Y-m-d');}
 static function input(Actor $a,array $v,string $now):array{
  $v=CM::exact($v,['domain','expected','confirmed','captured_at','expires_at','status','period','metrics']);$d=CM::one($v['domain'],['finance','quality','inventory','academy','enterprise']);CM::n($v['expected'],0,4);if($v['confirmed']!==true)throw new Denied('command_confirmation');CM::date($v['captured_at']);CM::date($v['expires_at']);if($v['captured_at']>$now||strtotime($now)-strtotime($v['captured_at'])>900||$v['expires_at']<=$now||strtotime($v['expires_at'])-strtotime($v['captured_at'])>86400)throw new Denied('command_source');CM::one($v['status'],['current','partial','unavailable']);
  $r=SkillBridge::describe(match($d){'finance'=>'finance-analyst','quality'=>'quality-inspector','inventory'=>'inventory-manager','academy'=>'academy-coach','enterprise'=>'business-intelligence'},$a);if($r['executed']!==false||$r['action_authorized']!==false)throw new Denied('command_source');
  $p=$v['period'];if(!is_array($p)||!is_array($v['metrics']))throw new Denied('command_invalid');
  if($d==='finance'){$p=CM::exact($p,['from','through','currency']);foreach(['from','through'] as $k)CM::date($p[$k].'T00:00:00Z');if($p['from']>$p['through']||$p['through']>self::day($v['captured_at'])||$p['currency']!=='USD')throw new Denied('command_source');}
  elseif($d==='quality'){$p=CM::exact($p,['days']);if(!in_array($p['days'],[30,90],true))throw new Denied('command_invalid');}
  elseif($d==='inventory'||$d==='academy'){$p=CM::exact($p,$d==='inventory'?['as_of','currency']:['as_of']);if($p['as_of']!==self::day($v['captured_at'])||($d==='inventory'&&$p['currency']!=='USD'))throw new Denied('command_source');}
  else{$p=CM::exact($p,['as_of']);if($p['as_of']!==$v['captured_at'])throw new Denied('command_source');}
  if($v['status']==='unavailable'){if($v['metrics']!==[])throw new Denied('command_source');}
  elseif($d==='enterprise')$v['metrics']=self::enterprise($v['metrics'],$v['captured_at']);
  else{$v['metrics']=MetricRegistry::validate($d,$v['metrics']);foreach($v['metrics'] as $k=>$n)if(str_ends_with($k,'_cents')&&abs($n)>2000000000)throw new Denied('command_limit');}
  $v['period']=$p;return $v;
 }
 static function enterprise(array $tickets,string $asOf):array{
  if(!array_is_list($tickets)||count($tickets)>20)throw new Denied('command_limit');$m=['tickets'=>count($tickets),'known_sla'=>0,'response_breaches'=>0,'resolution_breaches'=>0,'unknown_sla'=>0];$i=0;
  foreach($tickets as $t){$t=CM::exact($t,['priority','created_at','sla','events']);$priority=CM::one($t['priority'],['low','normal','high','urgent']);$at=CM::date($t['created_at']);if($at>$asOf||!is_array($t['events'])||!array_is_list($t['events'])||count($t['events'])>20)throw new Denied('command_source');$contract=null;if($t['sla']!==null){$sla=CM::exact($t['sla'],['response_minutes','resolution_minutes']);CM::n($sla['response_minutes'],1,10080);CM::n($sla['resolution_minutes'],$sla['response_minutes'],43200);$contract=['id'=>1,'sla'=>CM::json([$priority=>$sla])];}
  $es=[];$last=$at;$state='open';foreach($t['events'] as $e){$e=CM::exact($e,['kind','at']);CM::date($e['at']);if($e['at']<$last||$e['at']>$asOf)throw new Denied('command_source');$k=CM::one($e['kind'],['acknowledge','resolve','reopen','cancel']);if(!in_array($k,match($state){'open','reopen'=>['acknowledge','resolve','cancel'],'acknowledge'=>['resolve','cancel'],'resolve'=>['reopen'],default=>[]},true))throw new Denied('command_source');$state=$k;$last=$e['at'];$es[]=['id'=>count($es)+1,'kind'=>$k,'created_at'=>$last,'professional_account_id'=>null];}
  $r=EnterpriseSLA::project(['id'=>++$i,'site_id'=>1,'priority'=>$priority,'category'=>'fixture','note'=>'','created_at'=>$at]+EnterpriseSLA::deadlines($contract,$priority,strtotime($at)),$es,strtotime($asOf));if($r['response_breached']===null||$r['resolution_breached']===null)$m['unknown_sla']++;else{$m['known_sla']++;$m['response_breaches']+=(int)$r['response_breached'];$m['resolution_breaches']+=(int)$r['resolution_breached'];}}
  return MetricRegistry::validate('enterprise',$m);
 }
}
