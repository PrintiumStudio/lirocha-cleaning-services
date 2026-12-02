<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class SmartAIFault extends \RuntimeException{function __construct(public readonly int $status){parent::__construct('Smart AI request rejected');}}
final class SmartAIPolicy {
 const FIELDS=[
 'smart-quote'=>['property_id','property_revision','policy_version','service','frequency','city','crew','travel_minutes','distance_hundredths','extras','proposed_cents'],
 'smart-logistics'=>['job_id','start_date','days','context_revision','planning'],
 'smart-booking'=>['quote_id','start_date','start_minute','count','team_ids','state','locality_key','area_revision','route','replace_id'],
 'home-dna'=>['id'],'quality-inspector'=>['days'],'finance-analyst'=>['from','through'],'inventory-manager'=>[],'academy-coach'=>[],'customer-experience'=>['client_id','after_id','limit'],'business-intelligence'=>['from','through','days'],
 'crm-overview'=>[],'coverage-status'=>[],'tracking-status'=>['job_id'],'automation-status'=>['after_id','limit'],'airbnb-review'=>['from','through'],'enterprise-review'=>['from','through'],'governance-status'=>[],
 'my-quotes'=>['after_id','limit'],'my-services'=>['after_id','limit'],'my-requests'=>['after_id','limit'],'my-workday'=>['after_id','limit'],'my-quality'=>['after_id','limit'],'my-training'=>['after_id','limit'],'my-supplies'=>['job_id','assignment_version'],'my-site-tickets'=>['after_id','limit','site_id']];
 static function id(mixed $v):int{return FinanceLedger::id($v);}
 static function num(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;}
 static function object(mixed $v):array{return AutomationPolicy::object($v);}
 static function digest(mixed $v):string{return AutomationPolicy::digest($v);}
 static function confirmed(array $a):void{AutomationPolicy::confirm($a);}
 static function key(string $action,array $a):array{return ['request_key'=>FinanceLedger::key($a['request_key']??null),'payload_hash'=>AutomationPolicy::hash([$action,(object)$a])];}
 static function date(mixed $v):string{return EnterprisePolicy::date($v);}
 static function period(array $a,int $max=31):array{[$from,$to]=EnterprisePolicy::range($a,$max);return [$from,$to];}
 // Reject uncontrolled text even in ephemeral canonical preview inputs. Source handlers enforce their own exact schemas.
 private static function bounded(mixed $v,int $depth=0):void{
  if($depth>8)throw new InvalidArgumentException();
  if(is_string($v)){if(strlen($v)>160||!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.:+-]*$/D',$v)||preg_match('/(?:ignore|system prompt|javascript:|https?:|file:|select\s|union\s|drop\s|--)/i',$v))throw new InvalidArgumentException();return;}
  if(is_int($v)||is_bool($v)||$v===null)return;
  if(is_float($v)){if(!is_finite($v))throw new InvalidArgumentException();return;}
  if(is_array($v)||$v instanceof \stdClass){if(count((array)$v)>250)throw new InvalidArgumentException();foreach((array)$v as $k=>$x){if(is_string($k)&&!preg_match('/^[A-Za-z0-9_:-]{1,100}$/D',$k))throw new InvalidArgumentException();self::bounded($x,$depth+1);}return;}
  throw new InvalidArgumentException();
 }
 static function params(string $id,mixed $v):array{
  $a=self::object($v);FinanceLedger::exact($a,self::FIELDS[$id]);self::bounded($v);
  foreach(['id','job_id','client_id','site_id'] as $k)if(array_key_exists($k,$a))self::id($a[$k]);
  if(isset($a['after_id']))self::num($a['after_id'],0,9007199254740991);
  if(isset($a['limit']))self::num($a['limit'],1,$id==='automation-status'?50:25);
  if(array_key_exists('from',$a))self::period($a);
  if(isset($a['days'])&&in_array($id,['quality-inspector','business-intelligence'],true)&&!in_array($a['days'],[30,90],true))throw new InvalidArgumentException();
  if(isset($a['assignment_version']))self::digest($a['assignment_version']);
  return $a;
 }
 static function version(mixed $v):int{return self::num($v,0,1000000);}
}
