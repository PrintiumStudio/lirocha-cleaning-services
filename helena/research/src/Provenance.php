<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/Extractor.php';
require_once __DIR__.'/UrlPolicy.php';
use Synmeron\Helena\{Contract,Denied};
final class Provenance{
 public static function verify(array $v,array $source,string $locale):array{
  Contract::exact($v,['url','mime','body','title','author','locale','category','published_at','updated_at','retrieved_at','expires_at','license','evidence_type','jurisdiction','applicability','limitations','conflict','retracted','synthetic']);
  if($v['synthetic']!==true||$v['url']!==$source['url']||$v['locale']!==$locale||$v['author']!=='Synthetic laboratory'||!is_bool($v['conflict'])||!is_bool($v['retracted']))throw new Denied('research_provenance');
  UrlPolicy::fixture($v['url']);RC::locale($v['locale']);RC::text($v['title'],200);
  if(!in_array($v['category'],['safety','surfaces'],true)||!in_array($v['license'],['fixture_permission','unknown'],true)||!in_array($v['evidence_type'],['label_fixture','study_fixture'],true)||$v['jurisdiction']!=='US_fixture'||$v['applicability']!=='synthetic_only'||$v['limitations']!=='no_real_claims')throw new Denied('research_provenance');
  foreach(['published_at','updated_at','retrieved_at','expires_at'] as $k)RC::date($v[$k]);
  $pub=strtotime($v['published_at']);$upd=strtotime($v['updated_at']);$ret=strtotime($v['retrieved_at']);$exp=strtotime($v['expires_at']);
  if($pub>$upd||$upd>$ret||$ret>time()+5||$ret<time()-300||$exp>$ret+30*86400)throw new Denied('research_provenance');
  $x=Extractor::extract($v['mime'],$v['body']);
  $meta=$v;unset($meta['body']);
  // Deterministic ordered evidence envelope; hash is integrity, not source authenticity.
  $x['metadata_sha256']=hash('sha256',RC::json($meta));
  $x['metadata']=$meta;
  return $x;
 }
}
