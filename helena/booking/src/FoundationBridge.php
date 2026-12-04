<?php
declare(strict_types=1);
namespace Synmeron\Helena\Booking;
require_once __DIR__.'/Contracts.php';
require_once __DIR__.'/../../src/Engine.php';
use Synmeron\Helena\{Actor,Engine,Policy,Denied};
use PDO;
final class FoundationBridge{
 public function __construct(private readonly PDO $db,private readonly Engine $engine){}
 private static function mapping(Actor $a,string $i):array{return $a->role==='owner'&&in_array($i,['booking.preview','booking.recurring','booking.dispatch'],true)?['skill.preview',$i==='booking.dispatch'?'smart-logistics':'smart-booking']:['cleaning.help',null];}
 public function check(Actor $a,string $i,int $rev):void{
  [$purpose,$skill]=self::mapping($a,$i);$s=$this->db->query('SELECT s.*,p.enabled AS profile_enabled,v.enabled AS provider_enabled FROM helena.helena_settings s JOIN helena.helena_profiles p ON p.id=s.profile_id JOIN helena.helena_providers v ON v.id=s.provider_id WHERE singleton')->fetch(PDO::FETCH_ASSOC);
  if(!$s||$s['tenant_id']!==$a->tenant||$s['profile_enabled']!==true||$s['provider_enabled']!==true)throw new Denied('configuration_invalid');
  $p=$this->db->prepare('SELECT 1 FROM helena.helena_permissions WHERE role=? AND intent=? AND allowed');$p->execute([$a->role,$purpose]);Policy::check($a,['intent'=>$purpose,'policy_revision'=>$rev],$s,$p->fetchColumn()!==false);
 }
 public function admit(Actor $a,string $id,string $i,string $l,int $rev):void{
  [$purpose,$skill]=self::mapping($a,$i);$r=$this->engine->handle($a,BK::json(['request_id'=>BK::child($id,'foundation'),'profile'=>'cleaning','intent'=>$purpose,'locale'=>$l,'policy_revision'=>$rev,'skill'=>$skill]));
  if(($r['source']??null)!=='deterministic_fixture'||($r['action_authorized']??null)!==false)throw new Denied('booking_foundation');
 }
}
