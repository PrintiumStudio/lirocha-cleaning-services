<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class EnterpriseFault extends \RuntimeException { public function __construct(public int $status){parent::__construct('Enterprise request rejected');} }
final class EnterprisePolicy {
 const PRIORITIES=['low','normal','high','urgent'];
 const CATEGORIES=['quality','safety','supplies','access','schedule','other'];
 static function id(mixed $v):int{return self::number($v,1,9007199254740991);}
 static function number(mixed $v,int $min,int $max):int{if(!is_int($v)||$v<$min||$v>$max)throw new InvalidArgumentException();return $v;}
 static function choice(mixed $v,array $choices):string{if(!is_string($v)||!in_array($v,$choices,true))throw new InvalidArgumentException();return $v;}
 static function text(mixed $v,int $max,bool $empty=false):string{if(!is_string($v)||strlen($v)>$max||preg_match('/[\x00-\x1f\x7f]/',$v)||(!$empty&&trim($v)===''))throw new InvalidArgumentException();return trim($v);}
 static function object(mixed $v,array $keys):array{if(!$v instanceof \stdClass)throw new InvalidArgumentException();$a=(array)$v;FinanceLedger::exact($a,$keys);return $a;}
 static function date(mixed $v):string{if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))throw new InvalidArgumentException();$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('America/New_York'));if(!$d||$d->format('Y-m-d')!==$v||$v<'2020-01-01'||$v>'2099-12-31')throw new InvalidArgumentException();return $v;}
 static function range(array $a,int $days):array{$from=self::date($a['from']);$to=self::date($a['through']);if($from>$to||$from<FinanceLedger::shift($to,-($days-1)))throw new InvalidArgumentException();return [$from,$to];}
 static function confirmed(array $a):void{if(($a['confirmed']??null)!==true)throw new InvalidArgumentException();}
 static function key(string $action,array $a):array{return ['request_key'=>FinanceLedger::key($a['request_key']??null),'payload_hash'=>self::hash([$action,(object)$a])];}
 static function hash(mixed $v):string{return hash('sha256',AutomationPolicy::json($v));}
 static function uuid():string{$x=bin2hex(random_bytes(16));return substr($x,0,8).'-'.substr($x,8,4).'-4'.substr($x,13,3).'-a'.substr($x,17,3).'-'.substr($x,20);}
 static function childKey():array{return ['request_key'=>self::uuid(),'payload_hash'=>hash('sha256',random_bytes(32))];}
 static function site(mixed $v):array{$a=self::object($v,['home_revision','label','site_type']);return ['home_revision'=>self::number($a['home_revision'],1,1000000),'label'=>self::text($a['label'],80),'site_type'=>self::choice($a['site_type'],['office','clinic','restaurant','residential','warehouse','other'])];}
 static function contract(mixed $v):array{
  $a=self::object($v,['status','starts_on','ends_on','frequency','service','billing_basis','reference_cents','renewal_days','sla','site_ids']);
  $a['status']=self::choice($a['status'],['draft','active','closed']);$a['starts_on']=self::date($a['starts_on']);$a['ends_on']=self::date($a['ends_on']);
  if($a['ends_on']<$a['starts_on']||$a['starts_on']<FinanceLedger::shift($a['ends_on'],-3650))throw new InvalidArgumentException();
  $a['frequency']=self::choice($a['frequency'],['daily','weekly','biweekly','monthly','custom']);$a['service']=self::choice($a['service'],['commercial','residential','deep','post_construction','other']);$a['billing_basis']=self::choice($a['billing_basis'],['visit','monthly']);$a['reference_cents']=self::number($a['reference_cents'],0,1000000000);$a['renewal_days']=self::number($a['renewal_days'],0,365);
  $sla=self::object($a['sla'],self::PRIORITIES);foreach(self::PRIORITIES as $p){$x=self::object($sla[$p],['response_minutes','resolution_minutes']);$n=self::number($x['response_minutes'],1,43200);$sla[$p]=['response_minutes'=>$n,'resolution_minutes'=>self::number($x['resolution_minutes'],$n,43200)];}$a['sla']=AutomationPolicy::json($sla);
  if(!is_array($a['site_ids'])||!array_is_list($a['site_ids'])||count($a['site_ids'])<1||count($a['site_ids'])>50)throw new InvalidArgumentException();
  $ids=array_map(self::id(...),$a['site_ids']);if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException();sort($ids);$a['site_ids']=$ids;return $a;
 }
 static function page(array $a):array{return [self::number($a['after_id'],0,9007199254740991),self::number($a['limit'],1,50)];}
}
