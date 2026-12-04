<?php
declare(strict_types=1);
namespace Synmeron\Helena\Cleaning;
require_once __DIR__.'/Contracts.php';
use Synmeron\Helena\Denied;
use Synmeron\Helena\Chemical\CC;
final class SkillRegistry{
 public static function all():array{
  $s=file_get_contents(__DIR__.'/../config/skills.json',false,null,0,32769);
  if($s===false||strlen($s)>32768)throw new Denied('cleaning_registry');
  $r=json_decode($s,true,8,JSON_THROW_ON_ERROR);
  if(($r['schema']??null)!==1||($r['mode']??null)!=='fixture_only'||!is_array($r['skills']??null)||array_column($r['skills'],'id')!==SC::SKILLS)throw new Denied('cleaning_registry');
  foreach($r['skills'] as $v){
   if(array_keys($v)!==['id','title','academy','site','surface','equipment','focus']||!is_string($v['title'])||strlen($v['title'])>100||!preg_match('/^[a-z_]{1,40}$/D',$v['focus']))throw new Denied('cleaning_registry');
   SC::one($v['academy'],['fundamentals','chemical_safety','residential','deep_cleaning','equipment','quality','customer','operations','turnover','leadership']);
   SC::one($v['site'],CC::SITES);SC::one($v['equipment'],SC::EQUIPMENT);SC::one($v['surface'],['general','restricted','glass','steel','wood_laminate','tile','stone','textile']);
  }return $r['skills'];
 }
 public static function get(string $id):array{SC::one($id,SC::SKILLS);foreach(self::all() as $r)if($r['id']===$id)return $r;throw new Denied('cleaning_registry');}
}
