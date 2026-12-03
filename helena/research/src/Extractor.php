<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
final class Extractor{
 public static function extract(string $mime,string $raw):array{
  RC::text($raw,65536);
  if($mime==='text/html'){
   // Deliberately restricted inert grammar, no attributes, URLs, entities, DTD, scripts, CSS or renderer.
   if(!preg_match('/\A(?:<p>[^<>&]*<\/p>\s*){1,8}\z/uD',$raw))throw new Denied('research_parser');
   preg_match_all('/<p>([^<>&]*)<\/p>/u',$raw,$m);$parts=$m[1];
  }elseif($mime==='text/plain'){
   $parts=preg_split('/\r\n|\r|\n/u',$raw);
  }else throw new Denied('research_parser');
  $out=[];$normalized='';foreach($parts as $part){
   $part=trim(preg_replace('/\s+/u',' ',$part)??'');
   if($part==='')continue;
   RC::text($part,1600);
   if(count($out)>=8)throw new Denied('research_parser');
   if($normalized!=='')$normalized.="\n";
   $offset=strlen($normalized);$normalized.=$part;
   $out[]=['ordinal'=>count($out)+1,'start'=>$offset,'length'=>strlen($part),'body'=>$part,'sha256'=>hash('sha256',$part)];
  }
  if(!$out)throw new Denied('research_parser');
  return ['normalized'=>$normalized,'raw_sha256'=>hash('sha256',$raw),'normalized_sha256'=>hash('sha256',$normalized),'excerpts'=>$out,'trust'=>'untrusted_reference'];
 }
}
