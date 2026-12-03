<?php
declare(strict_types=1);
namespace Synmeron\Helena;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/Policy.php';
require_once __DIR__.'/Gateway.php';
require_once __DIR__.'/FixtureProvider.php';
require_once __DIR__.'/SkillBridge.php';
require_once __DIR__.'/Ledger.php';
final class Engine {
 public function __construct(private readonly Ledger $ledger,private readonly Gateway $gateway){}
 public static function registry(string $path):array{
  $raw=file_get_contents($path,false,null,0,8193);
  if($raw===false||strlen($raw)>8192)throw new Denied('configuration_invalid');
  try{$r=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('configuration_invalid');}
  if(!is_array($r)||$r!==['schema'=>1,'profile'=>'cleaning','provider'=>'fixture','intents'=>Contract::INTENTS,'skills'=>Contract::SKILLS,'locales'=>['en-US','pt-BR','es-US']])throw new Denied('configuration_invalid');
  return $r;
 }
 public function handle(Actor $actor,string $raw):array{return $this->ledger->run($actor,Contract::request($raw),$this->gateway);}
}
