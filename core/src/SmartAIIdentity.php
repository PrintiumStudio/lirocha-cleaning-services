<?php
declare(strict_types=1);
namespace LiRocha\Core;
use PDO;
final class SmartAIIdentity{
 function __construct(private PDO $p){}
 private function q(string $sql,array $a=[]):\PDOStatement{$q=$this->p->prepare($sql);$q->execute($a);return $q;}
 function actor(string $role,string $t):array{
  if($role==='owner'){$a=(new Auth($this->p))->actor($t);if(!$a)throw new SmartAIFault(401);$o=(int)$a['id'];if($a['role']!=='owner'||(int)$this->q('SELECT owner_id FROM core.service_area WHERE singleton')->fetchColumn()!==$o)throw new SmartAIFault(403);return ['owner'=>$o,'role'=>$role,'account'=>null,'subject'=>null,'session'=>null];}
  if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$t,$m))throw new SmartAIFault(401);
  $customer=$role==='customer';$prefix=$customer?'portal':'professional';$subject=$customer?'client_id':'team_id';$team=$customer?'':'JOIN core.team_members tm ON tm.id=a.team_id AND tm.active';
  $sql="SELECT a.id,a.owner_id,a.$subject AS subject,s.id AS session FROM core.{$prefix}_sessions s JOIN core.{$prefix}_accounts a ON a.id=s.account_id JOIN core.users u ON u.id=a.owner_id AND u.active JOIN core.roles r ON r.id=u.role_id AND r.name='owner' JOIN core.service_area sa ON sa.singleton AND sa.owner_id=a.owner_id $team WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>now() AND a.expires_at>now() AND NOT EXISTS(SELECT 1 FROM core.{$prefix}_revocations x WHERE x.account_id=a.id)";
  $a=$this->q($sql,[hash('sha256',$prefix.'-session:'.$m[1])])->fetch();if(!$a)throw new SmartAIFault(401);return ['owner'=>(int)$a['owner_id'],'role'=>$role,'account'=>(int)$a['id'],'subject'=>(int)$a['subject'],'session'=>(int)$a['session']];
 }
 function check(array $actor,string $t):void{if($this->actor($actor['role'],$t)!==$actor)throw new SmartAIFault(403);}
}
