<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/Contracts.php';
use PDO;
final class RequestQueue{
 public function __construct(private readonly PDO $db){}
 public function enqueue(array $r):array{
  // No summary, user text or reference content sent to central DB.
  return OC::call($this->db,'enqueue',array_intersect_key($r,array_flip(['id','purpose','locale','input_tokens','max_output_tokens'])));
 }
}
