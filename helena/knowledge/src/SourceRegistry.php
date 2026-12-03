<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class SourceRegistry {
 private const ALLOWED=['fixture-manual'=>'https://manual.example.invalid/cleaning','fixture-safety'=>'https://safety.example.invalid/cleaning'];
 public function __construct(string $path=__DIR__.'/../config/sources.json'){
  $raw=file_get_contents($path,false,null,0,4097);
  if($raw===false||strlen($raw)>4096)throw new Denied('source_invalid');
  try{$r=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('source_invalid');}
  if($r!==['schema'=>1,'mode'=>'synthetic_only','sources'=>self::ALLOWED])throw new Denied('source_invalid');
 }
 public function url(string $id):string{return self::ALLOWED[$id]??throw new Denied('source_invalid');}
}
