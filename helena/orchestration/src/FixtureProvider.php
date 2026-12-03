<?php
declare(strict_types=1);
namespace Synmeron\Helena\Orchestration;
require_once __DIR__.'/Contracts.php';
final class FixtureProvider{
 public function __construct(private readonly array $outcomes=[]){}
 public function invoke(string $provider,int $reserved):array{
  $o=$this->outcomes[$provider]??'success';
  return ['outcome'=>$o,'tokens'=>$o==='success'?min($reserved,20):0,'retry_after'=>$o==='rate_limited'?2:0];
 }
}
