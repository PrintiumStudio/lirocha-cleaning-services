<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/ProviderRegistry.php';
use Synmeron\Helena\Denied;
final class CostPolicy{
 public const CONFIG=['schema'=>1,'currency'=>'USD','unit'=>'microUSD','attempts'=>3,'ttl_seconds'=>120,'summary_retention_seconds'=>3600,'global_daily_micro'=>10000,'tenant_daily_micro'=>4000];
 public function __construct(string $path=__DIR__.'/../config/policy.json'){
  $raw=file_get_contents($path,false,null,0,4097);
  if($raw===false||strlen($raw)>4096)throw new Denied('policy_invalid');
  try{$p=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('policy_invalid');}
  if($p!==self::CONFIG)throw new Denied('policy_invalid');
 }
 public static function estimate(array $p,int $input,int $output):int{
  OC::integer($input,1,100);OC::integer($output,1,100);
  return ($input+$output)*OC::integer($p['price_micro'],0,100);
 }
}
