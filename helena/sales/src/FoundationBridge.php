<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../src/Engine.php';
use Synmeron\Helena\{Actor,Engine,Policy,Denied};
use PDO;
final class FoundationBridge{
 public function __construct(private readonly PDO $db,private readonly Engine $engine){}
 private static function mapping(string $intent,Actor $a):array{
  return $a->role==='owner'&&$intent==='sales.estimate'?['skill.preview','smart-quote']:['cleaning.help',null];
 }
 public function check(Actor $a,string $intent,int $revision):void{
  [$purpose,$skill]=self::mapping($intent,$a);
  $s=$this->db->query('SELECT s.*,p.enabled AS profile_enabled,v.enabled AS provider_enabled FROM helena.helena_settings s JOIN helena.helena_profiles p ON p.id=s.profile_id JOIN helena.helena_providers v ON v.id=s.provider_id WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['profile_enabled']!==true||$s['provider_enabled']!==true)throw new Denied('configuration_invalid');
  $p=$this->db->prepare('SELECT 1 FROM helena.helena_permissions WHERE role=? AND intent=? AND allowed');$p->execute([$a->role,$purpose]);
  Policy::check($a,['intent'=>$purpose,'policy_revision'=>$revision],$s,$p->fetchColumn()!==false);
 }
 public function admit(Actor $a,string $id,string $intent,string $locale,int $rev):void{
  [$purpose,$skill]=self::mapping($intent,$a);
  $r=$this->engine->handle($a,SL::json(['request_id'=>SL::child($id,'foundation'),'profile'=>'cleaning','intent'=>$purpose,'locale'=>$locale,'policy_revision'=>$rev,'skill'=>$skill]));
  if(($r['source']??null)!=='deterministic_fixture'||($r['action_authorized']??null)!==false)throw new Denied('sales_foundation');
 }
}
