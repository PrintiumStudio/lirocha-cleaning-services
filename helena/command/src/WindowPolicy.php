<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class WindowPolicy{static function input(array $v,string $now):array{$v=CM::exact($v,['from','until','as_of']);foreach($v as $x)CM::date($x);if($v['from']>=$v['until']||$v['as_of']<$v['from']||$v['as_of']>$now||strtotime($v['until'])-strtotime($v['from'])>7776000)throw new Denied('command_window');return $v;}static function domains(array $v):array{if(!array_is_list($v)||!$v||count($v)>7)throw new Denied('command_invalid');foreach($v as $d)CM::one($d,CM::DOMAINS);if(count(array_unique($v))!==count($v))throw new Denied('command_invalid');return array_values(array_intersect(CM::DOMAINS,$v));}}
