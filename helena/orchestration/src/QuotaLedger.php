<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/CostPolicy.php';
use PDO;
final class QuotaLedger{
 public function __construct(private readonly PDO $db){}
 public function reserve(string $id,array $providers):array{return OC::call($this->db,'reserve',['id'=>OC::id($id),'providers'=>$providers]);}
 public function finish(string $id,string $attempt,array $result):array{return OC::call($this->db,'finish',['id'=>OC::id($id),'attempt'=>OC::id($attempt),'outcome'=>$result['outcome'],'tokens'=>$result['tokens'],'retry_after'=>$result['retry_after']]);}
 public function reconcile(string $id,string $attempt,int $tokens):array{return OC::call($this->db,'reconcile',['id'=>OC::id($id),'attempt'=>OC::id($attempt),'tokens'=>OC::integer($tokens,0,200)]);}
 public function status(string $id):array{return OC::call($this->db,'status',['id'=>OC::id($id)]);}
}
