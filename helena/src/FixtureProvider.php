<?php
declare(strict_types=1);
namespace Synmeron\Helena;
final class FixtureProvider implements Provider {
 public function respond(array $request):array{
  return ['code'=>match($request['intent']){
   'cleaning.help'=>'help_fixture',
   'cleaning.safety'=>'safety_handoff',
   'skill.preview'=>'preview_contract_only',
   default=>throw new Denied('invalid_shape')
  },'source'=>'deterministic_fixture','action_authorized'=>false];
 }
}
