<?php
declare(strict_types=1);
namespace Synmeron\Helena;

final class Denied extends \RuntimeException {
 public function __construct(public readonly string $reason){parent::__construct($reason);}
}
final readonly class Actor {
 // Construct only in a trusted server adapter after authentication and tenant/license checks.
 // This lab has no HTTP adapter; clients must never construct this identity from JSON.
 public function __construct(public string $tenant,public int $id,public string $role){
  if(!Contract::uuid($tenant)||$id<1||$id>9007199254740991||!in_array($role,['owner','staff','viewer'],true))throw new Denied('identity_invalid');
 }
}
final class Contract {
 public const SKILLS=['smart-quote','smart-logistics','smart-booking','home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','customer-experience','business-intelligence'];
 public const INTENTS=['cleaning.help','cleaning.safety','skill.preview'];
 public static function uuid(mixed $v):bool{return is_string($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$v)===1;}
 public static function exact(array $a,array $keys):void{if(count($a)!==count($keys)||array_diff($keys,array_keys($a)))throw new Denied('invalid_shape');}
 public static function request(string $raw):array{
  if(strlen($raw)>2048)throw new Denied('invalid_shape');
  try{$a=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('invalid_shape');}
  if(!is_array($a)||array_is_list($a))throw new Denied('invalid_shape');
  self::exact($a,['request_id','profile','intent','locale','policy_revision','skill']);
  if(!self::uuid($a['request_id'])||$a['profile']!=='cleaning'||!in_array($a['intent'],self::INTENTS,true)||!in_array($a['locale'],['en-US','pt-BR','es-US'],true)||!is_int($a['policy_revision'])||$a['policy_revision']<1||$a['policy_revision']>2147483647)throw new Denied('invalid_shape');
  if($a['intent']==='skill.preview'?!in_array($a['skill'],self::SKILLS,true):$a['skill']!==null)throw new Denied('invalid_shape');
  return $a;
 }
 public static function response(array $r):array{
  self::exact($r,['code','source','action_authorized']);
  if(!in_array($r['code'],['help_fixture','safety_handoff','preview_contract_only'],true)||$r['source']!=='deterministic_fixture'||$r['action_authorized']!==false)throw new Denied('provider_invalid');
  return $r;
 }
}
interface Provider {public function respond(array $request):array;}
