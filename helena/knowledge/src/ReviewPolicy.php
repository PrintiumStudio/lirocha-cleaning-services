<?php
declare(strict_types=1);
namespace Synmeron\Helena\Knowledge;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class ReviewPolicy{
 public static function check(int $author,int $reviewer,?string $previous,string $decision,bool $fresh,bool $sourceEnabled):void{
  if($author===$reviewer)throw new Denied('independent_review_required');
  if(!in_array($decision,['approve','reject','revoke'],true))throw new Denied('knowledge_invalid');
  if($previous===null&&in_array($decision,['approve','reject'],true)){
   if($decision==='approve'&&(!$fresh||!$sourceEnabled))throw new Denied('source_or_version_inactive');
   return;
  }
  if($previous==='approve'&&$decision==='revoke')return;
  throw new Denied('review_conflict');
 }
}
