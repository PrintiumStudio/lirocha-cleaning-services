<?php
declare(strict_types=1);
namespace Synmeron\Helena\Sales;
require_once __DIR__.'/ConsentPolicy.php';
use Synmeron\Helena\Denied;
final class FollowUpPolicy{
 private static function local(string $t):\DateTimeImmutable{return (new \DateTimeImmutable(SL::date($t)))->setTimezone(new \DateTimeZone('America/New_York'));}
 public static function quiet(string $t):bool{$d=self::local($t);return (int)$d->format('N')>5||(int)$d->format('G')<9||(int)$d->format('G')>=17;}
 public static function suggest(string $now,string $due,array $previous):array{
  $n=self::local($now);$d=self::local($due);
  // 1-30 local calendar days, not a guarantee of quote validity on that date.
  $days=(int)$n->setTime(0,0)->diff($d->setTime(0,0))->format('%r%a');
  if($days<1||$days>30||$d<=$n||self::quiet($due)||count($previous)>=3)throw new Denied('sales_followup_window');
  foreach($previous as $t)if(abs(strtotime($due)-strtotime($t))<259200)throw new Denied('sales_followup_spacing');
  return ['due_at'=>$due,'local_due'=>$d->format('Y-m-d H:i T'),'timezone'=>'America/New_York','dispatch_authorized'=>false];
 }
 public static function visible(string $now,string $due,bool $consent,bool $current):bool{
  return $consent&&$current&&strtotime(SL::date($due))<=strtotime(SL::date($now))&&!self::quiet($now);
 }
}
