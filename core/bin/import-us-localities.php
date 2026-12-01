<?php
declare(strict_types=1);
use LiRocha\Core\Database;
require __DIR__.'/../src/Database.php';
// Offline import: reviewed TSV files from the official 2026 national ZIPs,
// no HTTP, no arbitrary SQL, never run on a production database.
if($argc!==5||getenv('CORE_LAB')!=='1'){fwrite(STDERR,"Usage: php import-us-localities.php places.tsv SHA256 cousub.tsv SHA256\n");exit(2);}
$p=Database::connect('migrator');$states=$p->query('SELECT code FROM core.us_states')->fetchAll(PDO::FETCH_COLUMN);
try{Database::transaction($p,function()use($p,$argv,$states){
 $p->exec("SELECT pg_advisory_xact_lock(881210)");
 $q=$p->prepare("INSERT INTO core.us_localities(key,state,name,kind,geoid,lat,lon,vintage) VALUES (?,?,?,?,?,?,?,'2026') ON CONFLICT(key) DO UPDATE SET name=EXCLUDED.name,lat=EXCLUDED.lat,lon=EXCLUDED.lon,vintage=EXCLUDED.vintage");$total=0;
 foreach(['place'=>1,'cousub'=>3] as $kind=>$i){
  $file=$argv[$i];$sha=$argv[$i+1];if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||!is_file($file)||filesize($file)>40000000||!hash_equals($sha,hash_file('sha256',$file)))throw new RuntimeException('Input checksum or size invalid');
  $fp=fopen($file,'rb');$header=fgetcsv($fp,0,"\t",'"','');if(!$header)throw new RuntimeException('No header');$header=array_map(fn($x)=>trim($x,"\xEF\xBB\xBF \r\n\t"),$header);$idx=array_flip($header);
  foreach(['USPS','GEOID','NAME','INTPTLAT','INTPTLONG'] as $col)if(!isset($idx[$col]))throw new RuntimeException('Missing Census field');
  $seen=[];$count=0;$seenStates=[];
  while(($r=fgetcsv($fp,0,"\t",'"',''))!==false){if(count($r)!==count($header))throw new RuntimeException('Malformed row');$s=trim($r[$idx['USPS']]);if(!in_array($s,$states,true)){if($s==='PR')continue;throw new RuntimeException('Unexpected state');}
   $id=trim($r[$idx['GEOID']]);$name=trim($r[$idx['NAME']]);$lat=trim($r[$idx['INTPTLAT']]);$lon=trim($r[$idx['INTPTLONG']]);$len=$kind==='place'?7:10;
   if(!preg_match('/^[0-9]{'.$len.'}$/D',$id)||isset($seen[$id])||$name===''||strlen($name)>240||!preg_match('//u',$name)||!is_numeric($lat)||!is_numeric($lon)||(float)$lat < -90||(float)$lat > 90||(float)$lon < -180||(float)$lon > 180)throw new RuntimeException('Invalid Census row');
   $seen[$id]=true;$seenStates[$s]=true;$q->execute([$kind.':'.$id,$s,$name,$kind,$id,$lat,$lon]);$count++;
  }fclose($fp);if($count<10000||count($seenStates)<50)throw new RuntimeException('National catalog incomplete');$total+=$count;
 }
 $q=$p->prepare("INSERT INTO core.us_catalog_imports(vintage,place_sha,cousub_sha,row_count) VALUES ('2026',?,?,?) ON CONFLICT(vintage) DO UPDATE SET place_sha=EXCLUDED.place_sha,cousub_sha=EXCLUDED.cousub_sha,row_count=EXCLUDED.row_count,imported_at=now()");$q->execute([$argv[2],$argv[4],$total]);echo "Imported national locality rows: $total\n";
});}catch(Throwable $e){fwrite(STDERR,"Catalog import failed; transaction rolled back\n");exit(1);}
