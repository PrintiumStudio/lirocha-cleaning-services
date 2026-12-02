<?php
declare(strict_types=1);
namespace LiRocha\Core;
final class EnterpriseSLA {
 static function deadlines(?array $contract,string $priority,int $now):array{
  if(!$contract)return ['contract_version_id'=>null,'response_due_at'=>null,'resolution_due_at'=>null];
  $p=json_decode($contract['sla'],true,16,JSON_THROW_ON_ERROR)[$priority];return ['contract_version_id'=>(int)$contract['id'],'response_due_at'=>gmdate('c',$now+60*$p['response_minutes']),'resolution_due_at'=>gmdate('c',$now+60*$p['resolution_minutes'])];
 }
 static function project(array $t,array $events,int $now):array{
  $state='open';$response=null;$resolved=null;$breached=false;$reopens=0;$responseDue=$t['response_due_at']===null?null:strtotime($t['response_due_at']);$resolutionDue=$t['resolution_due_at']===null?null:strtotime($t['resolution_due_at']);
  foreach($events as &$e){$at=strtotime($e['created_at']);$e['id']=(int)$e['id'];$e['professional_account_id']=$e['professional_account_id']===null?null:(int)$e['professional_account_id'];$state=$e['kind'];if($state==='acknowledge'&&$response===null)$response=$at;if($state==='resolve'){$resolved=$at;if($resolutionDue!==null&&$at>$resolutionDue)$breached=true;}if($state==='reopen'){$resolved=null;$reopens++;if($resolutionDue!==null&&$at>$resolutionDue)$breached=true;}}unset($e);
  $last=$events?end($events):null;$end=$state==='cancel'?strtotime($last['created_at']):$now;$rb=$responseDue===null?null:($response??$end)>$responseDue;$sb=$resolutionDue===null?null:($breached||($resolved??$end)>$resolutionDue);
  return ['id'=>(int)$t['id'],'site_id'=>(int)$t['site_id'],'contract_version_id'=>$t['contract_version_id']===null?null:(int)$t['contract_version_id'],'priority'=>$t['priority'],'category'=>$t['category'],'note'=>$t['note'],'created_at'=>$t['created_at'],'state'=>$state,'response_due_at'=>$t['response_due_at'],'resolution_due_at'=>$t['resolution_due_at'],'response_breached'=>$rb,'resolution_breached'=>$sb,'reopen_count'=>$reopens,'last_event_id'=>$last['id']??null,'events'=>$events,'clock'=>'elapsed_24x7'];
 }
}
