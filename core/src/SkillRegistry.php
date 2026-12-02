<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
use RuntimeException;
final class SkillRegistry {
 public const DEVELOPMENT=['saas-architect','github-debugger','quality-gate','database-migration','security-auditor','backup-restore','routing-cache','documentation','sentinel-sync','regression-testing'];
 public const BUSINESS=['smart-quote','smart-logistics','smart-booking','home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','customer-experience','business-intelligence'];
 private array $skills=[];public readonly string $hash;
 public function __construct(?string $manifest=null){
  $raw=$manifest??file_get_contents(__DIR__.'/skills-v1.json');
  if(!is_string($raw)||strlen($raw)>32768)throw new RuntimeException('Invalid skill registry');
  $this->hash=hash('sha256',$raw);
  $a=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
  if(!is_array($a)||array_keys($a)!==['schema','skills']||$a['schema']!==1||!is_array($a['skills'])||!array_is_list($a['skills'])||count($a['skills'])!==20)throw new RuntimeException('Invalid skill registry');
  foreach($a['skills'] as $s){
   if(!is_array($s))throw new RuntimeException('Invalid skill entry');
   FinanceLedger::exact($s,['id','kind','version','description','sha256','handler']);
   $id=$s['id'];$dev=in_array($id,self::DEVELOPMENT,true);$business=in_array($id,self::BUSINESS,true);
   if((!$dev&&!$business)||isset($this->skills[$id])||$s['kind']!==($dev?'development':'business')||$s['handler']!==($dev?null:$id)||$s['version']!=='1.0.0'||!is_string($s['description'])||!preg_match('/^[A-Za-z0-9 ,.-]{1,120}$/D',$s['description'])||!is_string($s['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$s['sha256']))throw new RuntimeException('Invalid skill entry');
   $this->skills[$id]=$s;
  }
 }
 public function catalog():array{return array_values($this->skills);}
 public function business(mixed $id):array{
  if(!is_string($id)||!in_array($id,self::BUSINESS,true))throw new InvalidArgumentException('Unknown business skill');
  return $this->skills[$id];
 }
}
