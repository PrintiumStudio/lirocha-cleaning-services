<?php
declare(strict_types=1);
namespace Synmeron\Helena;
final class Policy {
 public static function check(Actor $a,array $r,array $s,bool $grant):void{
  if($a->tenant!==$s['tenant_id'])throw new Denied('tenant_mismatch');
  if($s['enabled']!==true||$s['kill_switch']!==false)throw new Denied('paused');
  if($r['policy_revision']!==(int)$s['revision'])throw new Denied('stale_policy');
  if(!$grant||($r['intent']==='skill.preview'&&$a->role!=='owner'))throw new Denied('forbidden');
  if($s['provider_id']!=='fixture'||$s['profile_id']!=='cleaning')throw new Denied('configuration_invalid');
 }
}
