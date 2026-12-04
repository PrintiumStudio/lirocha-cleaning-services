<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\{Actor,Denied};
final class ReviewPolicy{
 public static function check(Actor $a,array $proposal,?string $last,string $decision):void{
  SL::one($decision,['approve','reject','revoke']);
  if($a->role!=='owner'||(int)$proposal['reviewer_id']!==$a->id||(int)$proposal['author_id']===$a->id)throw new Denied('sales_independent_review');
  if($decision==='revoke'?$last!=='approve':$last!==null)throw new Denied('sales_review_conflict');
 }
}
