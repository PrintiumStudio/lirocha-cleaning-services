<?php
declare(strict_types=1);
namespace Synmeron\Helena\Command;
require_once __DIR__.'/Contracts.php';use Synmeron\Helena\{Actor,Denied};final class ReviewPolicy{static function check(Actor $a,array $r,string $d,?string $last,bool $fresh):int{CM::owner($a);if((int)$r['reviewer_id']!==$a->id||(int)$r['owner_id']===$a->id)throw new Denied('command_forbidden');if($last===null&&in_array($d,['approve','reject'],true)){if($d==='approve'&&!$fresh)throw new Denied('command_stale');return 1;}if($last==='approve'&&$d==='revoke')return 2;throw new Denied('command_review_conflict');}}
