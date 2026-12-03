<?php
declare(strict_types=1);
namespace Synmeron\Helena;
final class Gateway {
 public function __construct(private readonly Provider $provider){}
 public function answer(array $request):array{
  try{$r=Contract::response($this->provider->respond($request));}catch(\Throwable){throw new Denied('provider_invalid');}
  $expected=match($request['intent']){'cleaning.help'=>'help_fixture','cleaning.safety'=>'safety_handoff','skill.preview'=>'preview_contract_only',default=>throw new Denied('invalid_shape')};
  if($r['code']!==$expected)throw new Denied('provider_invalid');
  return $r;
 }
}
