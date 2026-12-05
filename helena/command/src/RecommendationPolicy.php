<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';use Synmeron\Helena\{Actor,Denied};final class RecommendationPolicy{static function make(Actor $a,array $alert,int $reviewer,string $expires):array{CM::n($reviewer,1,9007199254740991);if($reviewer===$a->id||$alert['severity']!=='review')throw new Denied('command_independent_review');return ['reviewer'=>$reviewer,'action'=>$alert['action'],'reason'=>$alert['rule'],'domain'=>$alert['domain'],'priority'=>$alert['priority'],'evidence'=>$alert['evidence'],'expires_at'=>$expires,'action_authorized'=>false];}}
