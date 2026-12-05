<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';
final class LocaleRegistry{static function normalize(string $v):string{return strtolower(trim(preg_replace('/\s+/u',' ',$v)??''));}}
