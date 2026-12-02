<?php
declare(strict_types=1);
use LiRocha\Core\Database;
use LiRocha\Core\Auth;
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/Auth.php';

function verify(bool $condition,string $label):void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS pricing: $label\n";
}
function request(string $method,string $path,?array $data=null,?string $bearer=null):array {
    $headers=['Accept: application/json','Connection: close'];
    if ($bearer!==null) $headers[]='Authorization: Bearer '.$bearer;
    if ($data!==null) $headers[]='Content-Type: application/json';
    $ctx=stream_context_create(['http'=>[
        'method'=>$method,'header'=>implode("\r\n",$headers),
        'content'=>$data===null?'':json_encode((object)$data,JSON_THROW_ON_ERROR),
        'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0,'timeout'=>10
    ]]);
    $stream=@fopen('http://api:8080'.$path,'rb',false,$ctx);
    if ($stream===false) throw new RuntimeException('Private API unavailable');
    try {
        $meta=stream_get_meta_data($stream);
        $raw=stream_get_contents($stream,1048577);
        if (!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})\b~',$meta['wrapper_data'][0]??'',$m)||!is_string($raw)||strlen($raw)>1048576) throw new RuntimeException('Invalid HTTP response');
        return [(int)$m[1],json_decode($raw,true,32,JSON_THROW_ON_ERROR)];
    } finally { fclose($stream); }
}
function mustReject(PDO $p,string $sql,string $state,string $label):void {
    try { $p->exec($sql); }
    catch (PDOException $e) {
        verify($e->getCode()===$state,$label);
        return;
    }
    throw new RuntimeException($label.' unexpectedly succeeded');
}
function counts(PDO $p):array {
    return array_map(fn($s)=>(int)$p->query($s)->fetchColumn(),[
        'estimates'=>'SELECT count(*) FROM core.estimates',
        'rooms'=>'SELECT count(*) FROM core.estimate_rooms',
        'estimate_audit'=>"SELECT count(*) FROM core.audit_events WHERE entity_type='estimate' AND action='create' AND outcome='success'"
    ]);
}
try {
    $mode=$argv[1]??'';
    verify(getenv('CORE_LAB')==='1'&&in_array($mode,['wrong-checksum','wrong-json','self-consistent-altered','canonical'],true),'explicit disposable scenario');
    $m=Database::connect('migrator');$r=Database::connect();
    verify($m->query('SELECT current_database()')->fetchColumn()==='core_lab','lab database');
    verify($r->query('SELECT current_user')->fetchColumn()==='core_runtime','runtime identity');
    verify((int)$m->query('SELECT count(*) FROM core.schema_migrations')->fetchColumn()===17,'seventeen expected migrations applied');
    verify($m->query('SELECT id FROM core.schema_migrations ORDER BY id DESC LIMIT 1')->fetchColumn()==='017_enterprise_intelligence.sql','exact seventeenth migration');
    foreach(['pricing_versions','leads','estimates','estimate_rooms','users','home_properties','home_revisions','home_access_events','profit_policies','smart_quotes','booking_capacity','booking_series','booking_slots','booking_cancellations','portal_accounts','portal_revocations','portal_sessions','portal_publications','portal_requests','professional_accounts','professional_revocations','professional_sessions','professional_instructions','professional_events','quality_inspections','quality_events','finance_documents','finance_entries','finance_reconciliations','inventory_products','inventory_locations','inventory_suppliers','inventory_orders','inventory_order_events','inventory_lots','inventory_requests','inventory_request_events','inventory_moves','academy_courses','academy_versions','academy_paths','academy_enrollments','academy_progress_events','academy_attempts','academy_practical_reviews','academy_certificates','academy_certificate_events','automation_rules','automation_rule_versions','automation_rule_events','automation_runs','automation_run_events','automation_tasks','rental_properties','rental_property_versions','rental_stays','rental_stay_versions','rental_turnovers','rental_turnover_events','rental_linen_checks'] as $table)
        verify((int)$m->query('SELECT count(*) FROM core.'.$table)->fetchColumn()===0,'fresh empty '.$table);
    $canonical=file_get_contents(__DIR__.'/../estimator-config.json');
    if($canonical===false)throw new RuntimeException('Missing canonical config');
    $digest=hash('sha256',$canonical);
    $config=json_decode($canonical,true,32,JSON_THROW_ON_ERROR);
    verify($config['version']===1&&$config['MIN_PRICE']===120,'canonical config identity');
    $config['MIN_PRICE']=121;
    $altered=json_encode($config,JSON_THROW_ON_ERROR);
    $json=in_array($mode,['wrong-json','self-consistent-altered'],true)?$altered:$canonical;
    $checksum=match($mode){
        'wrong-checksum'=>hash('sha256','synthetic-invalid-pricing-checksum'),
        'self-consistent-altered'=>hash('sha256',$altered),
        default=>$digest
    };
    $q=$m->prepare("INSERT INTO core.pricing_versions(version,config_json,checksum,status,published_at) VALUES (1,CAST(? AS jsonb),?,'published',now()) RETURNING id");
    $q->execute([$json,$checksum]);$pid=(int)$q->fetchColumn();
    $q=$m->prepare('SELECT status,checksum,config_json=CAST(? AS jsonb) AS canonical_json FROM core.pricing_versions WHERE id=?');
    $q->execute([$canonical,$pid]);$row=$q->fetch();
    verify($row['status']==='published','genuinely published fixture');
    verify(hash_equals($digest,trim($row['checksum']))===in_array($mode,['wrong-json','canonical'],true),'isolated checksum condition');
    verify($row['canonical_json']===in_array($mode,['wrong-checksum','canonical'],true),'isolated JSON equality condition');
    mustReject($r,"UPDATE core.pricing_versions SET checksum=repeat('0',64) WHERE id=".$pid,'42501','runtime cannot edit pricing');
    mustReject($r,'DELETE FROM core.pricing_versions WHERE id='.$pid,'42501','runtime cannot delete pricing');
    mustReject($m,"UPDATE core.pricing_versions SET checksum=repeat('0',64) WHERE id=".$pid,'P0001','published update rejected by immutable trigger');
    mustReject($m,'DELETE FROM core.pricing_versions WHERE id='.$pid,'P0001','published deletion rejected by immutable trigger');
    $password=bin2hex(random_bytes(24));
    Auth::bootstrap($m,'pricing-owner@example.invalid','owner',$password);
    $ready=false;
    for($i=0;$i<30;$i++){
        try { [$status,$body]=request('GET','/health');if($status===200&&($body['status']??null)==='ok'){$ready=true;break;} }catch(Throwable){}
        sleep(1);
    }
    verify($ready,'private HTTP health');
    [$status,$body]=request('POST','/v1/auth/login',['email'=>'pricing-owner@example.invalid','password'=>$password]);
    verify($status===200&&preg_match('/^[a-f0-9]{64}$/D',$body['token']??'')===1,'synthetic owner login');
    $bearer=$body['token'];unset($password,$body);
    [$status,$body]=request('POST','/v1/leads',['name'=>'Pricing Synthetic','email'=>'pricing-lead@example.invalid','phone'=>'5550100','city'=>'Manchester','service'=>'Residential Cleaning'],$bearer);
    verify($status===201&&is_int($body['id']??null),'valid lead through private HTTP');
    $lead=$body['id'];
    $input=['version'=>1,'rooms'=>[['id'=>1,'type'=>'bedroom','size'=>'M','heavy'=>false,'position'=>0]],'service'=>'residential','frequency'=>'onetime','city'=>'Manchester','estimated_price'=>120];
    [$status,$body]=request('POST','/v1/estimates/calculate',$input,$bearer);
    verify($status===200&&($body['price']??null)===120&&($body['time']??null)==='0h 25m','valid canonical calculation independent of fixture');
    $before=counts($m);verify($before===['estimates'=>0,'rooms'=>0,'estimate_audit'=>0],'empty estimate and audit baseline');
    [$status,$body]=request('POST','/v1/admin/estimates',$input+['lead_id'=>$lead],$bearer);
    if($mode==='canonical'){
        verify($status===201&&($body['total_cents']??null)===12000&&($body['time']??null)==='0h 25m','canonical published price accepted');
        $id=$body['id'];$q=$m->prepare('SELECT lead_id,pricing_version_id,total_cents,labor_minutes,status FROM core.estimates WHERE id=?');$q->execute([$id]);$e=$q->fetch();
        verify((int)$e['lead_id']===$lead&&(int)$e['pricing_version_id']===$pid&&(int)$e['total_cents']===12000&&(float)$e['labor_minutes']===25.0&&$e['status']==='draft','exact persisted amount, labor and pricing reference');
        $q=$m->prepare('SELECT room_type,size,heavy,quantity,position FROM core.estimate_rooms WHERE estimate_id=?');$q->execute([$id]);$room=$q->fetch();
        verify($room['room_type']==='bedroom'&&$room['size']==='M'&&$room['heavy']===false&&(int)$room['quantity']===1&&(int)$room['position']===0,'exact persisted room');
        verify(counts($m)===['estimates'=>1,'rooms'=>1,'estimate_audit'=>1],'atomic estimate, room and success audit');
    }else{
        verify($status===409&&isset($body['error'])&&!isset($body['id']),'invalid published pricing rejected with HTTP 409');
        verify(counts($m)===$before,'no estimate, room or successful audit persisted');
    }
    $q=$m->prepare('SELECT status,checksum,config_json=CAST(? AS jsonb) AS unchanged FROM core.pricing_versions WHERE id=?');$q->execute([$json,$pid]);$row=$q->fetch();
    verify($row['status']==='published'&&hash_equals($checksum,trim($row['checksum']))&&$row['unchanged']===true,'published fixture unchanged');
    [$status]=request('POST','/v1/auth/logout',[],$bearer);
    verify($status===200,'synthetic session revoked');
    echo "Pricing integrity scenario $mode: PASS\n";
}catch(Throwable $e){
    // Do not emit raw exceptions, requests, response bodies or credentials.
    fwrite(STDERR,"Pricing integrity scenario failed: ".($e instanceof PDOException?'SQLSTATE '.$e->getCode():($e instanceof RuntimeException?$e->getMessage():'Unexpected error'))."\n");
    exit(1);
}
