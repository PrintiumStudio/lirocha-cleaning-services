<?php
declare(strict_types=1);
namespace LiRocha\Core;
use InvalidArgumentException;
final class QualityPolicy {
 public const VERSION=1;
 public const TARGETS=['score'=>95,'completion'=>100,'satisfaction'=>4.8,'rework_rate'=>3];
 public const REASONS=['not_present','not_in_scope','access_denied'];
 public const FAILURES=['missed_task','residue','dust','streaks','safety','damage','other'];
 public static function checklist(array $profile):array{
  $out=[['key'=>'safety','label'=>'Verify product restrictions and safe working conditions','weight'=>5,'mandatory'=>true,'room'=>null,'category'=>'safety']];
  $common=['floor'=>'Clean floor','surfaces'=>'Dust and wipe accessible surfaces','waste'=>'Empty waste and replace liner if applicable'];
  $extra=['kitchen'=>['sink'=>'Clean sink and fixtures','counters'=>'Clean counters','appliances'=>'Wipe appliance exteriors'],'bath'=>['fixtures'=>'Clean and sanitize fixtures','mirror'=>'Clean mirror','toilet'=>'Clean toilet'],'bedroom'=>['dust'=>'Dust furniture and baseboards'],'living'=>['dust'=>'Dust furniture and baseboards'],'dining'=>['table'=>'Wipe dining surfaces'],'office'=>['desk'=>'Dust accessible work surfaces'],'laundry'=>['lint'=>'Remove accessible lint and debris'],'hall'=>['edges'=>'Clean edges and baseboards']];
  foreach($profile['rooms'] as $r){
   $id=(int)$r['key'];$type=$r['type'];foreach($common+($extra[$type]??[]) as $code=>$label)$out[]=['key'=>'room-'.$id.'-'.$code,'label'=>$label,'weight'=>$code==='floor'?3:2,'mandatory'=>false,'room'=>$id,'category'=>$type.':'.$code];
   if($r['delicate'])$out[]=['key'=>'room-'.$id.'-delicate','label'=>'Use surface-safe methods on delicate items','weight'=>4,'mandatory'=>true,'room'=>$id,'category'=>$type.':delicate'];
  }
  if(count($out)>200||count($out)<2)throw new InvalidArgumentException();
  return $out;
 }
 public static function score(array $checklist,array $results):array{
  $possible=0;$earned=0;$answered=0;$failed=0;$na=0;
  foreach($checklist as $i){$r=$results[$i['key']]??null;if($r===null)continue;$answered++;
   if($r==='na'){$na++;continue;}$possible+=$i['weight'];if($r==='pass')$earned+=$i['weight'];else $failed++;
  }
  return ['score'=>$answered===count($checklist)&&$possible>0?(int)round(100*$earned/$possible):null,'answered'=>$answered,'total'=>count($checklist),'failed'=>$failed,'not_applicable'=>$na,'earned_weight'=>$earned,'applicable_weight'=>$possible];
 }
 // Deterministic synthetic PNG of a tiled surface; never accept real photo bytes.
 public static function fixture():string{
  $w=96;$h=64;$raw='';
  for($y=0;$y<$h;$y++){$raw.="\x00";for($x=0;$x<$w;$x++){$grout=$x%24===0||$y%16===0;$shade=$grout?190:232+(($x+$y)%7);$raw.=chr($shade).chr($grout?194:$shade).chr($grout?198:min(255,$shade+5));}}
  $chunk=static fn(string $type,string $bytes):string=>pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));
  return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$w,$h,8,2,0,0,0)).$chunk('IDAT',gzcompress($raw,9)).$chunk('IEND','');
 }
}
