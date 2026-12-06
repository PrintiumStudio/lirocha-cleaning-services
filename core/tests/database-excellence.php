<?php
declare(strict_types=1);
use LiRocha\Core\{Database,PlatformDatabase,PlatformProvisioning};
require_once __DIR__.'/../src/Database.php';
require_once __DIR__.'/../src/PlatformProvisioning.php';

/** Stage 12: catalog-only audit, explicitly restricted to existing disposable labs. */
final class DatabaseExcellence {
 private static int $checks=0;
 /** Compare a multiset of complete logical catalog records; do not assume names are unique.
  * All values (including constraint names, column positions and effective ACL) remain hashed.
  * Diagnostic output is restricted to identifiers and field names, never row data or definitions.
  */
 private static function section(array $rows):array{
  $out=[];
  foreach($rows as $row){
   ksort($row,SORT_STRING);
   $raw=json_encode($row,JSON_THROW_ON_ERROR);
   $out[]=['digest'=>hash('sha256',$raw),'row'=>$row];
  }
  usort($out,fn(array $a,array $b)=>strcmp($a['digest'],$b['digest']));
  return $out;
 }
 private static function identity(array $row):array{
  return array_intersect_key($row,array_flip(['relname','attname','conname','indexname','tgname','proname','args','owner']));
 }
 public static function compareCatalog(array $live,array $copy,string $label):void{
  $equal=$live['sha256']===$copy['sha256']&&$live['tables']===$copy['tables'];
  foreach($live['sections'] as $name=>$before){
   $after=$copy['sections'][$name]??[];
   $a=array_column($before,'digest');$b=array_column($after,'digest');
   if($a===$b)continue;
   $onlyA=array_diff_assoc(array_count_values($a),array_count_values($b));
   $onlyB=array_diff_assoc(array_count_values($b),array_count_values($a));
   $examples=[];
   foreach([['source',$before,$onlyA],['restore',$after,$onlyB]] as [$side,$rows,$diff]){
    $n=0;
    foreach($rows as $entry){
     if(!isset($diff[$entry['digest']]))continue;
     $row=$entry['row'];$changed=[];
     $peers=$side==='source'?$after:$before;
     foreach($peers as $peer){
      if(self::identity($row)!==self::identity($peer['row']))continue;
      foreach($row as $k=>$v)if(!array_key_exists($k,$peer['row'])||$peer['row'][$k]!==$v)$changed[]=$k;
     }
     $examples[]=['side'=>$side,'object'=>self::identity($row),'fields'=>array_values(array_unique($changed)),'sha256'=>$entry['digest']];
     if(++$n>=12)break;
    }
   }
   echo 'DB12 CATALOG DIFF '.json_encode(['plane'=>$label,'section'=>$name,'source_count'=>count($a),'restore_count'=>count($b),'source_differing_signatures'=>count($onlyA),'restore_differing_signatures'=>count($onlyB),'examples'=>$examples],JSON_THROW_ON_ERROR)."\n";
   $equal=false;
  }
  self::check($equal,$label.' source and restored catalog/ACL SHA256 identical');
 }
 public static function check(bool $ok,string $label):void {
  if(!$ok)throw new RuntimeException($label);
  self::$checks++;echo "PASS DB12 ".$label."\n";
 }
 public static function count():int{return self::$checks;}
 public static function rows(PDO $p,string $sql,array $args=[]):array {
  $q=$p->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);
 }
 public static function scalar(PDO $p,string $sql,array $args=[]):mixed {
  $q=$p->prepare($sql);$q->execute($args);return $q->fetchColumn();
 }
 public static function read(PDO $p,callable $fn):mixed {
  $p->beginTransaction();
  try{
   $p->exec("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY; SET LOCAL search_path=pg_catalog");
   $out=$fn($p);$p->commit();return $out;
  }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
 }
 public static function guard(string $mode):void {
  if(PHP_SAPI!=='cli'||getenv('CORE_LAB')!=='1'||getenv('SYNMERON_MODE')!==$mode)throw new RuntimeException('Disposable audit only');
 }
 public static function catalog(PDO $p,string $schema,int $expected):array {
  if(!in_array($schema,['core','platform'],true))throw new RuntimeException('Invalid catalog');
  return self::read($p,function(PDO $p)use($schema,$expected){
   $v=(int)self::scalar($p,"SHOW server_version_num");
   self::check($v>=180000&&$v<190000,'PostgreSQL 18');
   self::check(self::scalar($p,"SHOW transaction_read_only")==='on','catalog transaction read-only');
   $tables=self::rows($p,"SELECT c.relname,c.relkind,pg_get_userbyid(c.relowner) owner FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND c.relkind IN ('r','p') ORDER BY c.relname",[$schema]);
   self::check(count($tables)===$expected,'exact table count '.$expected);
   $cols=self::rows($p,"SELECT c.relname,a.attnum,a.attname,format_type(a.atttypid,a.atttypmod) datatype,a.attnotnull,a.attidentity,a.attgenerated,pg_get_expr(d.adbin,d.adrelid) default_expr FROM pg_attribute a JOIN pg_class c ON c.oid=a.attrelid JOIN pg_namespace n ON n.oid=c.relnamespace LEFT JOIN pg_attrdef d ON d.adrelid=a.attrelid AND d.adnum=a.attnum WHERE n.nspname=? AND c.relkind IN ('r','p') AND a.attnum>0 AND NOT a.attisdropped ORDER BY c.relname,a.attnum",[$schema]);
   $constraints=self::rows($p,"SELECT c.relname,k.conname,k.contype,k.convalidated,k.conenforced,k.connoinherit,k.condeferrable,k.condeferred,pg_get_constraintdef(k.oid) definition FROM pg_constraint k JOIN pg_class c ON c.oid=k.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? ORDER BY c.relname,k.conname",[$schema]);
   self::check(count($constraints)>0&&!in_array(false,array_column($constraints,'convalidated'),true)&&!in_array(false,array_column($constraints,'conenforced'),true),'all catalogued constraints validated and enforced');
   $indexes=self::rows($p,"SELECT c.relname,x.relname indexname,i.indisvalid,i.indisready,i.indislive,pg_get_indexdef(i.indexrelid) definition FROM pg_index i JOIN pg_class c ON c.oid=i.indrelid JOIN pg_class x ON x.oid=i.indexrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? ORDER BY c.relname,x.relname",[$schema]);
   self::check(count($indexes)>0&&!in_array(false,array_column($indexes,'indisvalid'),true)&&!in_array(false,array_column($indexes,'indisready'),true)&&!in_array(false,array_column($indexes,'indislive'),true),'all catalogued indexes valid and ready');
   $triggers=self::rows($p,"SELECT c.relname,t.tgname,t.tgenabled,pg_get_triggerdef(t.oid) definition FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND NOT t.tgisinternal ORDER BY c.relname,t.tgname",[$schema]);
   self::check(!in_array('D',array_column($triggers,'tgenabled'),true),'no disabled application trigger');
   $functions=self::rows($p,"SELECT p.proname,pg_get_function_identity_arguments(p.oid) args,pg_get_userbyid(p.proowner) owner,p.prosecdef,p.proconfig,pg_get_functiondef(p.oid) definition FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname=? AND p.prokind IN ('f','p','w') ORDER BY p.proname,pg_get_function_identity_arguments(p.oid)",[$schema]);
   $roles=$schema==='core'?['core_runtime','core_backup']:['platform_runtime','platform_backup'];
   $acl=[];
   foreach($roles as $role){
    $acl[$role]=self::rows($p,"SELECT c.relname,has_table_privilege(?::text,c.oid,'SELECT') sel,has_table_privilege(?::text,c.oid,'INSERT') ins,has_table_privilege(?::text,c.oid,'UPDATE') upd,has_table_privilege(?::text,c.oid,'DELETE') del,has_table_privilege(?::text,c.oid,'TRUNCATE') trunc FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND c.relkind IN ('r','p') ORDER BY c.relname",[$role,$role,$role,$role,$role,$schema]);
    $acl[$role.'_columns']=self::rows($p,"SELECT c.relname,a.attname,has_column_privilege(?::text,c.oid,a.attnum,'SELECT') sel,has_column_privilege(?::text,c.oid,a.attnum,'INSERT') ins,has_column_privilege(?::text,c.oid,a.attnum,'UPDATE') upd,has_column_privilege(?::text,c.oid,a.attnum,'REFERENCES') refs FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid WHERE n.nspname=? AND c.relkind IN ('r','p') AND a.attnum>0 AND NOT a.attisdropped ORDER BY c.relname,a.attnum",[$role,$role,$role,$role,$schema]);
    $acl[$role.'_functions']=self::rows($p,"SELECT p.proname,pg_get_function_identity_arguments(p.oid) args,has_function_privilege(?::text,p.oid,'EXECUTE') allowed FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname=? ORDER BY p.proname,pg_get_function_identity_arguments(p.oid)",[$role,$schema]);
    $acl[$role.'_sequences']=self::rows($p,"SELECT c.relname,has_sequence_privilege(?::text,c.oid,'SELECT') sel,has_sequence_privilege(?::text,c.oid,'USAGE') use,has_sequence_privilege(?::text,c.oid,'UPDATE') upd FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND c.relkind='S' ORDER BY c.relname",[$role,$role,$role,$schema]);
    self::check(self::scalar($p,"SELECT has_schema_privilege(?::text,?::text,'CREATE')",[$role,$schema])===false,'role cannot create schema objects');
   }
   $backup=$roles[1];
   foreach($acl[$backup] as $row)if(!$row['sel']||$row['ins']||$row['upd']||$row['del']||$row['trunc'])throw new RuntimeException('Backup table ACL');
   foreach($acl[$backup.'_columns'] as $row)if($row['ins']||$row['upd']||$row['refs'])throw new RuntimeException('Backup column write ACL');
   foreach($acl[$backup.'_sequences'] as $row)if(!$row['sel']||$row['use']||$row['upd'])throw new RuntimeException('Backup sequence ACL');
   self::check(true,'backup catalog grants read-only across all tables and sequences');
   foreach($acl[$roles[0]] as $row)if($row['trunc'])throw new RuntimeException('Runtime truncate grant');
   self::check(true,'runtime has no table truncate grant');
   $fk=self::rows($p,"SELECT c.relname,k.conname FROM pg_constraint k JOIN pg_class c ON c.oid=k.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? AND k.contype='f' AND NOT EXISTS (SELECT 1 FROM pg_index i WHERE i.indrelid=k.conrelid AND i.indisvalid AND i.indisready AND i.indpred IS NULL AND i.indnkeyatts>=cardinality(k.conkey) AND (string_to_array(i.indkey::text,' ')::smallint[])[1:cardinality(k.conkey)] @> k.conkey) ORDER BY c.relname,k.conname",[$schema]);
   // A candidate is not a defect: review workload, selectivity, write cost and plan before proposing DDL.
   $dups=self::rows($p,"SELECT c.relname,count(*) n FROM pg_index i JOIN pg_class c ON c.oid=i.indrelid JOIN pg_class ix ON ix.oid=i.indexrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname=? GROUP BY c.relname,ix.relam,i.indkey::text,i.indclass::text,i.indcollation::text,i.indoption::text,i.indnkeyatts,i.indisunique,i.indnullsnotdistinct,pg_get_expr(i.indexprs,i.indrelid),pg_get_expr(i.indpred,i.indrelid) HAVING count(*)>1 ORDER BY c.relname,n",[$schema]);
   echo 'DB12 INDEX REVIEW '.json_encode(['schema'=>$schema,'foreign_key_candidates'=>$fk,'same_signature_groups'=>$dups],JSON_THROW_ON_ERROR)."\n";
   $sections=[];
   foreach(['tables'=>$tables,'columns'=>$cols,'constraints'=>$constraints,'indexes'=>$indexes,'triggers'=>$triggers,'functions'=>$functions]+$acl as $name=>$records)$sections[$name]=self::section($records);
   $digests=[];
   foreach($sections as $name=>$records)$digests[$name]=hash('sha256',json_encode(array_column($records,'digest'),JSON_THROW_ON_ERROR));
   $fingerprint=hash('sha256',json_encode($digests,JSON_THROW_ON_ERROR));
   echo 'DB12 SECTION DIGESTS '.json_encode($digests,JSON_THROW_ON_ERROR)."\n";
   echo 'DB12 CATALOG '.json_encode(['schema'=>$schema,'tables'=>count($tables),'columns'=>count($cols),'constraints'=>count($constraints),'indexes'=>count($indexes),'functions'=>count($functions),'triggers'=>count($triggers),'sha256'=>$fingerprint],JSON_THROW_ON_ERROR)."\n";
   return ['sha256'=>$fingerprint,'tables'=>count($tables),'sections'=>$sections];
  });
 }
 public static function identities(PDO $p,array $roles,string $schema,string $otherSchema,string $database,string $quarantine):void{
  self::read($p,function(PDO $p)use($roles,$schema,$otherSchema,$database,$quarantine){
   self::check(self::scalar($p,'SELECT current_database()')===$database,'expected isolated database');
   self::check(self::scalar($p,"SELECT to_regnamespace(?::text) IS NULL",[$otherSchema])===true,'other plane schema absent');
   self::check(self::scalar($p,"SELECT NOT EXISTS(SELECT 1 FROM pg_namespace n CROSS JOIN LATERAL aclexplode(coalesce(n.nspacl,acldefault('n',n.nspowner))) a WHERE n.nspname=? AND a.grantee=0)",[$schema])===true,'no public business schema privilege');
   foreach($roles as $role){
    $row=self::rows($p,"SELECT rolcanlogin,rolsuper,rolcreatedb,rolcreaterole,rolreplication,rolbypassrls,rolinherit FROM pg_roles WHERE rolname=?",[$role]);
    self::check(count($row)===1&&$row[0]['rolcanlogin']&&!$row[0]['rolsuper']&&!$row[0]['rolcreatedb']&&!$row[0]['rolcreaterole']&&!$row[0]['rolreplication']&&!$row[0]['rolbypassrls']&&!$row[0]['rolinherit'],'least-privilege role flags');
    self::check(self::scalar($p,"SELECT has_database_privilege(?::text,?::text,'CONNECT')",[$role,$quarantine])===false,'non-admin quarantine connection denied');
   }
  });
 }
 public static function plans(PDO $p,array $queries,string $label):void {
  self::read($p,function(PDO $p)use($queries,$label){
   foreach($queries as $name=>$sql){
    $ms=[];
    for($i=0;$i<20;$i++){
     $start=hrtime(true);
     $raw=self::scalar($p,'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql);
     $ms[]=(hrtime(true)-$start)/1000000;
     $plan=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
     if(!is_array($plan[0]['Plan']??null)||!is_numeric($plan[0]['Execution Time']??null))throw new RuntimeException('Invalid execution plan');
    }
    sort($ms,SORT_NUMERIC);$p95=$ms[18];
    self::check($p95<=2000,'bounded synthetic read '.$name);
    echo 'DB12 PLAN '.json_encode(['plane'=>$label,'query'=>$name,'n'=>20,'p50_ms'=>round($ms[9],3),'p95_ms'=>round($p95,3),'p99_ms'=>round($ms[19],3),'errors'=>0],JSON_THROW_ON_ERROR)."\n";
   }
  });
 }
 public static function lock(PDO $one,PDO $two):void{
  $key=random_int(1,2147483647);
  $sql='SELECT pg_try_advisory_xact_lock(120012,?::integer)';
  try{
   $one->beginTransaction();$two->beginTransaction();
   self::check(self::scalar($one,$sql,[$key])===true,'first transaction obtains disposable advisory lock');
   self::check(self::scalar($two,$sql,[$key])===false,'competing transaction cannot obtain held lock');
   $one->rollBack();
   self::check(self::scalar($two,$sql,[$key])===true,'rollback releases transaction lock');
  }finally{if($one->inTransaction())$one->rollBack();if($two->inTransaction())$two->rollBack();}
 }
}
function runTenantDatabaseExcellence():void{
 DatabaseExcellence::guard('tenant');
 $p=Database::connect('admin');$rest=Database::connect('admin','core_restore');
 DatabaseExcellence::identities($p,['core_runtime','core_backup','core_migrator'],'core','platform','core_lab','core_restore');
 foreach([$p,$rest] as $db){
  DatabaseExcellence::read($db,function(PDO $db){
   PlatformProvisioning::verifyLegacy($db);
   DatabaseExcellence::check(true,'exact 18 legacy migration checksums');
   $binding=DatabaseExcellence::rows($db,'SELECT organization_id,manifest_hash FROM core.tenant_binding WHERE singleton');
   DatabaseExcellence::check(count($binding)===1&&$binding[0]['organization_id']===getenv('SYNMERON_ORGANIZATION_ID')&&trim($binding[0]['manifest_hash'])===PlatformProvisioning::manifest(),'immutable tenant binding and manifest');
   DatabaseExcellence::check((int)DatabaseExcellence::scalar($db,"SELECT count(*) FROM core.users u JOIN core.roles r ON r.id=u.role_id WHERE u.active AND r.name='owner'")===1,'exactly one active owner');
   DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT has_table_privilege('core_runtime','core.users','INSERT') OR has_table_privilege('core_runtime','core.tenant_binding','UPDATE') OR has_table_privilege('core_runtime','core.tenant_member_invites','SELECT') OR has_column_privilege('core_runtime','core.audit_events','safe_metadata','SELECT')")===false,'restricted identity and audit data grants');
  });
 }
 $live=DatabaseExcellence::catalog($p,'core',100);$copy=DatabaseExcellence::catalog($rest,'core',100);
 DatabaseExcellence::compareCatalog($live,$copy,'tenant');
 $guard=PlatformDatabase::connect('tenant_guard');
 DatabaseExcellence::read($guard,function(PDO $db){
  $context=json_decode((string)DatabaseExcellence::scalar($db,'SELECT platform.tenant_context()'),true,16,JSON_THROW_ON_ERROR);
  DatabaseExcellence::check(($context['organization_id']??null)===getenv('SYNMERON_ORGANIZATION_ID'),'guard returns only bound company');
  DatabaseExcellence::check(DatabaseExcellence::scalar($db,"SELECT NOT EXISTS(SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='platform' AND c.relkind IN ('r','p') AND (has_table_privilege(c.oid,'SELECT,INSERT,UPDATE,DELETE,TRUNCATE') OR has_any_column_privilege(c.oid,'SELECT,INSERT,UPDATE,REFERENCES')))")===true,'guard has no control table or column data grants');
 });
 $runtime=Database::connect();
 DatabaseExcellence::plans($runtime,['crm_lead_status'=>"SELECT id FROM core.leads WHERE status='new' ORDER BY created_at LIMIT 25",'schedule_window'=>"SELECT id FROM core.schedules WHERE starts_at>=now() ORDER BY starts_at LIMIT 25"],'tenant');
 DatabaseExcellence::lock($runtime,Database::connect());
 echo 'DB12 tenant audit PASS checks='.DatabaseExcellence::count()."\n";
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
 try{runTenantDatabaseExcellence();}catch(Throwable $e){fwrite(STDERR,"DB12 tenant audit failed: ".($e instanceof PDOException?'SQLSTATE '.$e->getCode():($e instanceof RuntimeException?$e->getMessage():get_class($e)))."\n");exit(1);}
}
