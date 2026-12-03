<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
interface Transport{public function fetch(string $url,string $locale,string $variant):array;}
