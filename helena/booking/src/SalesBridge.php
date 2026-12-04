<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../sales/src/ProposalPolicy.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Sales\{SL,QuoteBridge,ProposalPolicy,ScopePolicy};
use PDO;
final class SalesBridge{
 public function __construct(private readonly PDO $db){}
 private function row(string $sql,array $args):array{$p=$this->db->prepare($sql);$p->execute($args);$r=$p->fetch(PDO::FETCH_ASSOC);if(!$r)throw new Denied('booking_sales_stale');return $r;}
 public function proof(int $owner,string $op,string $proposal,string $now):array{
  BK::id($op);BK::id($proposal);BK::instant($now);
  $o=$this->row('SELECT id,actor_id,owner_id,state,revision,expires_at FROM sales.sales_opportunities WHERE id=? AND owner_id=?',[$op,$owner]);
  if($o['state']!=='simulated_won'||strtotime($o['expires_at'])<=strtotime($now))throw new Denied('booking_sales_stale');
  $n=$this->row('SELECT opportunity_id,revision,payload,sha256 FROM sales.sales_needs WHERE opportunity_id=? AND revision=?',[$op,$o['revision']]);
  $need=BK::decode($n['payload']);if(!hash_equals($n['sha256'],SL::digest($need)))throw new Denied('booking_sales_integrity');
  $e=$this->row('SELECT id,opportunity_id,version,property_revision,policy_version,decision,payload,sha256,expires_at FROM sales.sales_estimates WHERE opportunity_id=? ORDER BY version DESC LIMIT 1',[$op]);
  if((int)$e['property_revision']!==(int)$o['revision']||(int)$e['policy_version']!==1||$e['decision']!=='eligible_for_review'||strtotime($e['expires_at'])<=strtotime($now))throw new Denied('booking_sales_stale');
  $quote=BK::decode($e['payload']);if(!hash_equals($e['sha256'],SL::digest($quote)))throw new Denied('booking_sales_integrity');
  try{$quote=QuoteBridge::verify($quote,$need,(int)$o['revision']);}catch(\Throwable){throw new Denied('booking_sales_stale');}
  $p=$this->row('SELECT id,opportunity_id,version,estimate_id,estimate_sha256,author_id,reviewer_id,payload,sha256,expires_at FROM sales.sales_proposals WHERE opportunity_id=? ORDER BY version DESC LIMIT 1',[$op]);
  if($p['id']!==$proposal||$p['estimate_id']!==$e['id']||!hash_equals($p['estimate_sha256'],$e['sha256'])||(int)$p['author_id']===(int)$p['reviewer_id']||strtotime($p['expires_at'])<=strtotime($now))throw new Denied('booking_sales_stale');
  $preview=BK::decode($p['payload']);if(!hash_equals($p['sha256'],SL::digest($preview))||!hash_equals(SL::digest($preview),SL::digest(ProposalPolicy::preview($quote,$need,BK::stamp($p['expires_at'])))))throw new Denied('booking_sales_integrity');
  $r=$this->row('SELECT proposal_id,seq,reviewer_id,decision FROM sales.sales_reviews WHERE proposal_id=? ORDER BY seq DESC LIMIT 1',[$proposal]);
  if($r['decision']!=='approve'||(int)$r['seq']!==1||(int)$r['reviewer_id']!==(int)$p['reviewer_id'])throw new Denied('booking_sales_stale');
  $out=$this->row('SELECT opportunity_id,proposal_id,outcome,value_cents,evidence,created_at FROM sales.sales_outcomes WHERE opportunity_id=?',[$op]);
  if($out['proposal_id']!==$proposal||$out['outcome']!=='won'||$out['evidence']!=='synthetic_acceptance'||(int)$out['value_cents']!==$preview['price_cents']||strtotime($out['created_at'])>strtotime($now))throw new Denied('booking_sales_stale');
  $expires=min(strtotime($o['expires_at']),strtotime($e['expires_at']),strtotime($p['expires_at']));
  return ['opportunity'=>$op,'proposal'=>$proposal,'estimate'=>$e['id'],'proof_sha256'=>BK::digest([$o,$n,$e,$p,$r,$out]),'expires_at'=>BK::stamp('@'.$expires),'city'=>BK::one($need['city'],BK::CITIES),'frequency'=>$need['frequency'],'window'=>$need['window'],'quote'=>$quote,'price_cents'=>$preview['price_cents']];
 }
}
