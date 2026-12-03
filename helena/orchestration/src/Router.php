<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/ProviderRegistry.php';
final class Router{
 // DB makes the atomic final decision. Local fixture handles help only; safety/preview require mock remote capability.
 public function candidates(string $purpose):array{return match($purpose){'cleaning.help'=>['fixture-local','fixture-a','fixture-b'],'cleaning.safety','skill.preview'=>['fixture-a','fixture-b'],default=>[]};}
}
