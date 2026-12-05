<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/WindowPolicy.php';
use Synmeron\Helena\Denied;
final class SnapshotPolicy{static function input(array $v,string $now):array{$v=CM::exact($v,['mode','window','domains']);if($v['mode']!=='capture')throw new Denied('command_invalid');$v['window']=WindowPolicy::input($v['window'],$now);$v['domains']=WindowPolicy::domains($v['domains']);return $v;}static function status(array $s,string $now):string{return $s['status']==='unavailable'?'unavailable':($s['expires_at']<=$now||strtotime($now)-strtotime($s['captured_at'])>900?'stale':$s['status']);}static function current(array $s,string $now):bool{return $s['expires_at']>$now&&strtotime($now)-strtotime($s['captured_at'])<=900;}}
