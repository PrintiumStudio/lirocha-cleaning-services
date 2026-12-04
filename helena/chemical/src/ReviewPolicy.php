<?php
declare(strict_types=1);
namespace Synmeron\Helena\Chemical;
require_once __DIR__.'/ProductCatalog.php';
use Synmeron\Helena\{Actor,Denied};
final class ReviewPolicy{
 public function __construct(private readonly ChemicalStore $s,private readonly EvidenceBridge $bridge){}
 public function review(Actor $a,string $id,int $v,string $decision):void{
  CC::id($id);CC::int($v,1,10000);CC::one($decision,['approve','reject','revoke']);
  $this->s->tx($a,function()use($a,$id,$v,$decision){
   if($this->s->latest($id)!==$v)throw new Denied('version_conflict');
   $r=$this->s->snapshot($id,$v);if($r['author_id']===$a->id)throw new Denied('independent_review_required');
   $last=$this->s->lastReview($id,$v);
   if(!($last===false&&in_array($decision,['approve','reject'],true))&&!($last==='approve'&&$decision==='revoke'))throw new Denied('review_conflict');
   if($decision==='approve'){ProductCatalog::check($r);$this->bridge->verify($a,$r['evidence']['research']);}
   $this->s->q('INSERT INTO chemical.chemical_reviews(product_id,version,seq,reviewer_id,decision) VALUES (?,?,?,?,?)',[$id,$v,$last===false?1:2,$a->id,$decision]);
   $this->s->audit($id,$v,$decision,$a->id);
  },true,$decision!=='revoke');
 }
}
