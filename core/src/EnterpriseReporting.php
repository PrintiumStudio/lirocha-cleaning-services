<?php
declare(strict_types=1);
namespace LiRocha\Core;
final class EnterpriseReporting {
 function __construct(private EnterpriseLedger $l){}
 static function line(array $x):array{foreach(['document_id','site_id','job_id','opening_cents','movement_cents','closing_cents'] as $k)$x[$k]=(int)$x[$k];return $x;}
 function snapshot(int $o,int $account,string $from,string $to):array{
  $a=$this->l->account($o,$account);
  $docs=$this->l->q("SELECT d.* FROM core.finance_documents d LEFT JOIN core.jobs j ON j.id=d.job_id WHERE d.owner_id=? AND d.issued_on<=? AND (d.client_id=? OR j.client_id=?) ORDER BY d.id LIMIT 201",[$o,$to,$a['client_id'],$a['client_id']])->fetchAll();if(count($docs)>200)throw new EnterpriseFault(503);
  $lines=[];$sources=[];$excluded=0;$excludedIds=[];
  foreach($docs as $d){$job=$d['job_id']===null?null:(int)$d['job_id'];$link=$job===null?null:$this->l->lastLink($o,$job);if(!$link||$link['kind']!=='link'){$excluded++;$excludedIds[]=(int)$d['id'];continue;}$site=$this->l->site($o,(int)$link['site_id']);
   if($site['account_id']!==$account||($d['client_id']!==null&&(int)$d['client_id']!==$a['client_id'])||($d['property_id']!==null&&(int)$d['property_id']!==$site['property_id'])){$excluded++;$excludedIds[]=(int)$d['id'];continue;}
   $entries=$this->l->q('SELECT id,effective_on,debit,credit,amount_cents FROM core.finance_entries WHERE owner_id=? AND document_id=? AND effective_on<=? ORDER BY id LIMIT 1001',[$o,$d['id'],$to])->fetchAll();if(count($entries)>1000)throw new EnterpriseFault(503);
   $opening=0;$movement=0;$ledger=$d['kind']==='invoice'?'receivable':'payable';$sign=$d['kind']==='invoice'?1:-1;
   foreach($entries as $e){$n=$sign*(($e['debit']===$ledger?(int)$e['amount_cents']:0)-($e['credit']===$ledger?(int)$e['amount_cents']:0));if($e['effective_on']<$from)$opening+=$n;else $movement+=$n;}
   if($opening<0||$opening+$movement<0)throw new EnterpriseFault(409);
   $lines[]=self::line(['document_id'=>$d['id'],'site_id'=>$site['id'],'job_id'=>$job,'kind'=>$d['kind'],'opening_cents'=>$opening,'movement_cents'=>$movement,'closing_cents'=>$opening+$movement]);
   $sources[]=['document_id'=>(int)$d['id'],'link_id'=>(int)$link['id'],'entries'=>$entries];
  }
  $prior=$this->l->q('SELECT id FROM core.enterprise_statements WHERE owner_id=? AND account_id=? AND from_on=? AND through_on=? ORDER BY id DESC LIMIT 1',[$o,$account,$from,$to])->fetchColumn();
  $snapshot=['account_id'=>$account,'from'=>$from,'through'=>$to,'lines'=>$lines,'excluded_count'=>$excluded,'source_hash'=>EnterprisePolicy::hash([$sources,$excludedIds]),'supersedes'=>$prior===false?null:(int)$prior,'currency'=>'USD','internal_only'=>true];
  return $snapshot;
 }

 function dashboard(int $o,string $from,string $to):array{
  $links=$this->l->q("SELECT l.*,s.account_id,s.property_id FROM core.enterprise_service_links l JOIN core.enterprise_sites s ON s.id=l.site_id AND s.owner_id=l.owner_id WHERE l.owner_id=? AND l.kind='link' AND l.id=(SELECT max(id) FROM core.enterprise_service_links WHERE owner_id=l.owner_id AND job_id=l.job_id) AND (l.starts_at AT TIME ZONE 'America/New_York')::date BETWEEN ? AND ? ORDER BY l.id LIMIT 201",[$o,$from,$to])->fetchAll();if(count($links)>200)throw new EnterpriseFault(503);
  $sites=[];foreach($links as $l){$sid=(int)$l['site_id'];$site=$this->l->site($o,$sid);$sites[$sid]??=['site_id'=>$sid,'label'=>$site['label'],'linked_jobs'=>0,'stale_links'=>0,'completed_jobs'=>0,'finalized_inspections'=>0,'quality_score_total'=>0,'posted_revenue_cents'=>0,'posted_expenses_cents'=>0,'posted_document_entries'=>0,'excluded_document_entries'=>0];$s=&$sites[$sid];$s['linked_jobs']++;$current=$this->l->linkCurrent($l);if(!$current)$s['stale_links']++;
   $job=$this->l->q('SELECT client_id,status FROM core.jobs WHERE id=?',[$l['job_id']])->fetch();if($job['status']==='completed')$s['completed_jobs']++;
   if($current){$q=$this->l->q("SELECT q.id FROM core.quality_inspections q WHERE q.owner_id=? AND q.job_id=? AND q.property_id=? AND q.property_revision=? AND q.assignment_id=? AND q.assignment_updated_at=? AND q.schedule_id=? AND q.starts_at=? AND q.ends_at=? ORDER BY q.id DESC LIMIT 1",[$o,$l['job_id'],$l['property_id'],$l['home_revision'],$l['assignment_id'],$l['assignment_updated_at'],$l['schedule_id'],$l['starts_at'],$l['ends_at']])->fetchColumn();if($q){$event=$this->l->q("SELECT kind,data FROM core.quality_events WHERE inspection_id=? AND kind IN ('finalize','reopen') ORDER BY id DESC LIMIT 1",[$q])->fetch();if($event&&$event['kind']==='finalize'){$data=json_decode($event['data'],true,16,JSON_THROW_ON_ERROR);$score=$data['score']??null;if(is_int($score)&&$score>=0&&$score<=100){$s['finalized_inspections']++;$s['quality_score_total']+=$score;}}}}
   $entries=$this->l->q("SELECT e.debit,e.credit,e.amount_cents,d.client_id,d.property_id FROM core.finance_entries e JOIN core.finance_documents d ON d.id=e.document_id AND d.owner_id=e.owner_id WHERE e.owner_id=? AND d.job_id=? AND e.effective_on BETWEEN ? AND ? ORDER BY e.id LIMIT 1001",[$o,$l['job_id'],$from,$to])->fetchAll();if(count($entries)>1000)throw new EnterpriseFault(503);
   foreach($entries as $e){if(($e['client_id']!==null&&(int)$e['client_id']!==(int)$job['client_id'])||($e['property_id']!==null&&(int)$e['property_id']!==(int)$l['property_id'])){$s['excluded_document_entries']++;continue;}$n=(int)$e['amount_cents'];$s['posted_document_entries']++;if($e['credit']==='revenue')$s['posted_revenue_cents']+=$n;if($e['debit']==='revenue')$s['posted_revenue_cents']-=$n;if(in_array($e['debit'],FinanceLedger::EXPENSES,true))$s['posted_expenses_cents']+=$n;if(in_array($e['credit'],FinanceLedger::EXPENSES,true))$s['posted_expenses_cents']-=$n;}unset($s);
  }
  foreach($sites as &$s){$s['average_quality_score']=$s['finalized_inspections']?round($s['quality_score_total']/$s['finalized_inspections'],2):null;unset($s['quality_score_total']);$s['posted_profit_cents']=$s['posted_document_entries']?$s['posted_revenue_cents']-$s['posted_expenses_cents']:null;$s['margin_bps']=$s['posted_revenue_cents']>0?(int)round(10000*$s['posted_profit_cents']/$s['posted_revenue_cents']):null;}unset($s);
  return ['sites'=>array_values($sites),'scope'=>'linked_services_scheduled_in_period_and_postings_in_period','unallocated_company_costs_included'=>false,'currency'=>'USD'];
 }
 static function totals(array $lines):array{$v=[];foreach(['invoice','bill'] as $kind){$v[$kind]=['opening_cents'=>0,'movement_cents'=>0,'closing_cents'=>0];}foreach($lines as $l)foreach(['opening_cents','movement_cents','closing_cents'] as $k)$v[$l['kind']][$k]+=$l[$k];return $v;}
 static function csv(array $s):string{$csv="document_id,site_id,job_id,kind,opening_cents,movement_cents,closing_cents,currency\n";foreach($s['lines'] as $l)$csv.=implode(',',[$l['document_id'],$l['site_id'],$l['job_id'],$l['kind'],$l['opening_cents'],$l['movement_cents'],$l['closing_cents'],'USD'])."\n";return $csv;}
}
