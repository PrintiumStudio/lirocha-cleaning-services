<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/SkillStore.php';
use Synmeron\Helena\{Actor,Denied};
final class ReviewPolicy{
 public function __construct(private readonly SkillStore $s){}
 public function review(Actor $a,string $id,int $v,string $decision):void{
  SC::one($id,SC::SKILLS);SC::n($v,1,10000);SC::one($decision,['approve','reject','revoke']);
  $this->s->tx($a,function()use($a,$id,$v,$decision){
   if($this->s->latest($id)!==$v)throw new Denied('version_conflict');$r=$this->s->snapshot($id,$v);if($r['author_id']===$a->id)throw new Denied('independent_review_required');
   $last=$this->s->last($id,$v);
   if(!($last===false&&in_array($decision,['approve','reject'],true))&&!($last==='approve'&&$decision==='revoke'))throw new Denied('review_conflict');
   if($decision==='approve')$this->s->current($a,$id,$v,false);
   $this->s->q('INSERT INTO cleaning.cleaning_reviews(skill_id,version,seq,reviewer_id,decision) VALUES (?,?,?,?,?)',[$id,$v,$last===false?1:2,$a->id,$decision]);$this->s->audit($id.':'.$v,$decision,$a->id);
  },true,$decision!=='revoke');
 }
}
