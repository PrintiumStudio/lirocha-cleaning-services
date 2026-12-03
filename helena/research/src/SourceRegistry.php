<?php
declare(strict_types=1);
namespace Synmeron\Helena\Research;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
use PDO;
final class SourceRegistry{
 private array $sources=[];
 public function __construct(string $path=__DIR__.'/../config/sources.json'){
  $s=file_get_contents($path,false,null,0,16385);if($s===false||strlen($s)>16384)throw new Denied('research_source');
  try{$r=json_decode($s,true,12,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new Denied('research_source');}
  if(!is_array($r)||($r['schema']??null)!==1||($r['mode']??null)!=='fixture_only'||($r['manufacturer_onboarding']??null)!=='separate_approval'||!is_array($r['sources']??null))throw new Denied('research_source');
  foreach($r['sources'] as $v){
   if(!is_array($v)||array_keys($v)!==['id','institution','url','kind','enabled']||!is_string($v['id'])||!preg_match('/^[a-z0-9-]{1,64}$/D',$v['id'])||isset($this->sources[$v['id']])||!is_bool($v['enabled']))throw new Denied('research_source');
   RC::text($v['institution'],100);RC::text($v['url'],512);
   $fixture=match($v['id']){'fixture-manual'=>'https://manual.example.invalid/cleaning','fixture-safety'=>'https://safety.example.invalid/cleaning',default=>null};
   if($fixture!==null?($v['url']!==$fixture||$v['kind']!=='fixture'||!$v['enabled']):($v['enabled']||!in_array($v['kind'],['academic','regulatory','public_health','professional'],true)))throw new Denied('research_source');
   $this->sources[$v['id']]=$v;
  }
  foreach(['fixture-manual','fixture-safety','mit','harvard','yale-chemical','yale-sds','yale-hygiene','yale-public-health','yale-medicine','yale-facilities'] as $id)if(!isset($this->sources[$id]))throw new Denied('research_source');
 }
 public function all():array{return array_values($this->sources);}
 public function fixture(PDO $db,string $id):array{
  $s=$this->sources[$id]??null;
  if(!$s||!$s['enabled']||$s['kind']!=='fixture')throw new Denied('research_source_disabled');
  $q=$db->prepare('SELECT canonical_url,enabled,kind FROM research.research_sources WHERE id=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
  if(!$r||$r['enabled']!==true||$r['canonical_url']!==$s['url']||$r['kind']!=='fixture')throw new Denied('research_source_disabled');return $s;
 }
}
