<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/ResearchStore.php';
require_once __DIR__.'/FixtureTransport.php';
use Synmeron\Helena\{Actor,Denied};
final class ResearchQueue{
 public function __construct(private readonly ResearchStore $store,private readonly FixtureTransport $transport){}
 public function enqueue(Actor $a,string $raw):array{
  $q=RC::request($raw);
  return $this->store->tx($a,function()use($a,$q){
   $this->store->q("UPDATE research.research_jobs SET state='expired' WHERE state='queued' AND expires_at<=clock_timestamp()");
   $old=$this->store->q('SELECT * FROM research.research_jobs WHERE id=?',[$q['id']])->fetch(\PDO::FETCH_ASSOC);
   if($old){
    if((int)$old['actor_id']!==$a->id||$old['template']!==$q['template']||$old['locale']!==$q['locale']||$old['assist']!==$q['assist'])throw new Denied('research_job_conflict');return ['id'=>$q['id'],'state'=>$old['state']];
   }
   if((int)$this->store->q("SELECT count(*) FROM research.research_jobs WHERE state='queued'")->fetchColumn()>=20)throw new Denied('research_queue_full');
   $this->store->q("INSERT INTO research.research_jobs(id,actor_id,template,locale,assist,state,expires_at) VALUES (?,?,?,?,CAST(? AS boolean),'queued',statement_timestamp()+interval '300 seconds')",[$q['id'],$a->id,$q['template'],$q['locale'],$q['assist']?'true':'false']);
   $this->store->event($q['id'],'queued',$a->id);return ['id'=>$q['id'],'state'=>'queued'];
  });
 }
 public function collect(Actor $a,string $job,string $artifact,string $variant='valid'):array{
  RC::id($job);RC::id($artifact);
  return $this->store->tx($a,function()use($a,$job,$artifact,$variant){
   $j=$this->store->q('SELECT *,expires_at>clock_timestamp() AS fresh FROM research.research_jobs WHERE id=?',[$job])->fetch(\PDO::FETCH_ASSOC);
   if(!$j||(int)$j['actor_id']!==$a->id)throw new Denied('research_not_found');
   $old=$this->store->q('SELECT job_id,variant FROM research.research_artifacts WHERE id=?',[$artifact])->fetch(\PDO::FETCH_ASSOC);
   if($old){if($old['job_id']!==$job||$old['variant']!==$variant)throw new Denied('research_job_conflict');return ['id'=>$artifact,'state'=>'quarantined'];}
   if($j['state']!=='queued'||$j['fresh']!==true)throw new Denied('research_job_closed');
   $count=(int)$this->store->q('SELECT count(*) FROM research.research_artifacts WHERE job_id=?',[$job])->fetchColumn();
   if($count>=3)throw new Denied('research_job_closed');
   $s=$this->store->source('fixture-'.$j['template']);
   $v=$this->transport->fetch($s['url'],$j['locale'],$variant);$x=Provenance::verify($v,$s,$j['locale']);
   if($this->store->q('SELECT 1 FROM research.research_artifacts WHERE source_id=? AND locale=? AND raw_sha256=?',[$s['id'],$j['locale'],$x['raw_sha256']])->fetchColumn())throw new Denied('research_duplicate');
   $this->store->q('INSERT INTO research.research_artifacts(id,job_id,source_id,locale,variant,raw_body,metadata,raw_sha256,normalized_sha256,metadata_sha256) VALUES (?,?,?,?,?,?,?,?,?,?)',[$artifact,$job,$s['id'],$j['locale'],$variant,$v['body'],RC::json($x['metadata']),$x['raw_sha256'],$x['normalized_sha256'],$x['metadata_sha256']]);
   foreach($x['excerpts'] as $e)$this->store->q('INSERT INTO research.research_excerpts(artifact_id,ordinal,start_byte,length_bytes,body,sha256) VALUES (?,?,?,?,?,?)',[$artifact,$e['ordinal'],$e['start'],$e['length'],$e['body'],$e['sha256']]);
   $this->store->event($artifact,'collected',$a->id);
   if($count===2)$this->store->q("UPDATE research.research_jobs SET state='complete' WHERE id=?",[$job]);
   return ['id'=>$artifact,'state'=>'quarantined'];
  });
 }
 public function close(Actor $a,string $id):void{
  RC::id($id);$this->store->tx($a,function()use($a,$id){
   $q=$this->store->q("UPDATE research.research_jobs SET state='complete' WHERE id=? AND actor_id=? AND state='queued'",[$id,$a->id]);
   if($q->rowCount()!==1)throw new Denied('research_job_closed');
   $this->store->event($id,'closed',$a->id);
  });
 }
}
