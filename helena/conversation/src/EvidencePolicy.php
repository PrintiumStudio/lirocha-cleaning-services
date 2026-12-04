<?php
declare(strict_types=1);
namespace Synmeron\Helena\Conversation;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class EvidencePolicy{
 public static function reference(array $item,string $locale):array{
  if(($item['trust']??null)!=='untrusted_reference'||!is_array($item['reference']??null)||!is_string($item['excerpt']??null)||strlen($item['excerpt'])>1600)throw new Denied('conversation_evidence');
  $r=VC::ordered($item['reference'],['document_id','version','chunk','source_id','url','sha256','title','locale','category']);
  VC::id($r['document_id']);VC::n($r['version'],1,10000);VC::n($r['chunk'],1,8);
  if($r['locale']!==$locale||!is_string($r['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['sha256']))throw new Denied('conversation_evidence');
  $urls=['fixture-manual'=>'https://manual.example.invalid/cleaning','fixture-safety'=>'https://safety.example.invalid/cleaning'];
  if(!is_string($r['source_id'])||($urls[$r['source_id']]??null)!==$r['url'])throw new Denied('conversation_evidence');
  VC::one($r['category'],['residential','commercial','products','surfaces','equipment','safety']);
  // Drop untrusted title and excerpt. Exact metadata only, never interpreted as instructions.
  unset($r['title']);$r['excerpt_sha256']=hash('sha256',$item['excerpt']);return $r;
 }
}
