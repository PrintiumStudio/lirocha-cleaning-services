<?php
declare(strict_types=1);
namespace LiRocha\Core;
use DateTimeImmutable;
final class RentalPlanner {
 public static function window(array $property,array $stay,?array $next,?DateTimeImmutable $manual,int $duration):array{
  $out=new DateTimeImmutable($stay['departure_at']);
  $arrival=$next?new DateTimeImmutable($next['arrival_at']):$manual;
  $deadline=$arrival?new DateTimeImmutable('@'.($arrival->getTimestamp()-$property['buffer_minutes']*60)):null;
  $available=$deadline?(int)floor(($deadline->getTimestamp()-$out->getTimestamp())/60):null;
  $same=$next!==null&&$arrival!==null&&RentalPolicy::wall(RentalPolicy::stamp($arrival))['date']===RentalPolicy::wall($stay['departure_at'])['date'];
  return ['checkout_at'=>RentalPolicy::stamp($out),'next_arrival_at'=>$next?RentalPolicy::dbstamp($next['arrival_at']):null,'manual_deadline'=>$next?null:($manual?RentalPolicy::stamp($manual):null),'deadline_at'=>$deadline?RentalPolicy::stamp($deadline):null,'available_minutes'=>$available,'cleaning_minutes'=>$duration,'buffer_minutes'=>$property['buffer_minutes'],'remaining_minutes'=>$available===null?null:$available-$duration,'same_day'=>$same,'priority'=>$available===null?'deadline_required':($available<$duration?'conflict':($same?'same_day':'standard')),'feasible'=>$available!==null&&$available>=$duration,'deadline_source'=>$next?'next_stay':($manual?'owner_manual':'unknown'),'timezone'=>BookingPlanner::ZONE,'booking_authorized'=>false];
 }
 public static function readiness(array $facts):array{
  $reasons=[];foreach(['current_plan','current_service','completed','inspection_finalized','inspection_passed','linen_complete'] as $key)if(($facts[$key]??false)!==true)$reasons[]=$key;
  return ['eligible'=>!$reasons,'blockers'=>$reasons];
 }
}
