<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ProviderRegistry{
 public const CONFIG=['schema'=>1,'mode'=>'fixture_only','providers'=>[
  ['id'=>'fixture-a','account'=>'shared-account','project'=>'shared-project','model'=>'fixture-v1','price_micro'=>2,'price_version'=>1],
  ['id'=>'fixture-b','account'=>'shared-account','project'=>'shared-project','model'=>'fixture-v2','price_micro'=>3,'price_version'=>1],
  ['id'=>'fixture-local','account'=>'local-account','project'=>'local-project','model'=>'local-fixture-v1','price_micro'=>0,'price_version'=>1]
 ]];
 public function __construct(string $path=__DIR__.'/../config/providers.json'){
  $raw=file_get_contents($path,false,null,0,4097);
  if($raw===false||strlen($raw)>4096)throw new Denied('provider_invalid');
  try{$r=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('provider_invalid');}
  if($r!==self::CONFIG)throw new Denied('provider_invalid');
 }
 public function get(string $id):array{foreach(self::CONFIG['providers'] as $p)if($p['id']===$id)return $p;throw new Denied('provider_invalid');}
}
