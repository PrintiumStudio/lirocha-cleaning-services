<?php
declare(strict_types=1);
// Disposable private admin gateway. No database or credentials mounted here.
// Only explicit same-origin paths to the existing private Core are proxied.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
function reply(int $code,array $value):never{
    http_response_code($code);header('Content-Type: application/json; charset=utf-8');
    echo json_encode($value,JSON_THROW_ON_ERROR);exit;
}
if(getenv('CORE_LAB')!=='1')reply(503,['error'=>'Private lab only']);
$host=$_SERVER['HTTP_HOST']??'';
if(!preg_match('/^127\.0\.0\.1:[0-9]{1,5}$/D',$host))reply(403,['error'=>'Loopback required']);
$method=$_SERVER['REQUEST_METHOD']??'';
$uri=$_SERVER['REQUEST_URI']??'/';
$path=parse_url($uri,PHP_URL_PATH);
if(!is_string($path))reply(400,['error'=>'Invalid path']);
// Disabled by default; local public road geometry only; never a GPS history endpoint.
if(preg_match('~^/tracking-map/(1[0-8])/([0-9]{1,6})/([0-9]{1,6})\.png$~D',$path,$tile)){
 if($method!=='GET'||parse_url($uri,PHP_URL_QUERY)!==null)reply(405,['error'=>'Method not allowed']);
 if(isset($_SERVER['HTTP_ORIGIN'])&&$_SERVER['HTTP_ORIGIN']!=='http://'.$host)reply(403,['error'=>'Origin denied']);
 if(($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')==='cross-site')reply(403,['error'=>'Origin denied']);
 $z=(int)$tile[1];$x=(int)$tile[2];$y=(int)$tile[3];
 if($x>=2**$z||$y>=2**$z)reply(404,['error'=>'Tile unavailable']);
 $file='/maps/tiles/'.$z.'/'.$x.'/'.$y.'.png';$real=realpath($file);$attribution=getenv('LR_MAP_ATTRIBUTION');
 if(getenv('LR_LOCAL_MAP')!=='1'||!is_string($attribution)||trim($attribution)===''||strlen($attribution)>200||preg_match('/[\x00-\x1f\x7f]/',$attribution)||$real===false||$real!==$file||!is_file($file)||filesize($file)>1048576)reply(404,['error'=>'Tile unavailable']);
 $info=@getimagesize($file);if(!$info||$info[0]!==256||$info[1]!==256||$info[2]!==IMAGETYPE_PNG)reply(404,['error'=>'Tile unavailable']);
 header('Content-Type: image/png');header('X-Map-Attribution: '.$attribution);readfile($file);exit;
}
$tenantMode=getenv('SYNMERON_MODE')==='tenant';
$files=['/'=>'index.html','/app.js'=>'app.js','/style.css'=>'style.css','/tracking'=>'tracking.html','/tracking.js'=>'tracking.js','/tracking.css'=>'tracking.css','/service-areas'=>'service-areas.html','/service-areas.js'=>'service-areas.js','/home-dna'=>'home-dna.html','/home-dna.js'=>'home-dna.js','/smart-quote'=>'smart-quote.html','/smart-quote.js'=>'smart-quote.js','/smart-booking'=>'smart-booking.html','/smart-booking.js'=>'smart-booking.js','/customer-portal'=>'customer-portal.html','/customer-portal.js'=>'customer-portal.js','/professional-portal'=>'professional-portal.html','/professional-portal.js'=>'professional-portal.js','/professional-offline.js'=>'professional-offline.js','/professional-sw.js'=>'professional-sw.js','/professional.webmanifest'=>'professional.webmanifest','/quality'=>'quality.html','/quality.js'=>'quality.js','/finance'=>'finance.html','/finance.js'=>'finance.js','/inventory'=>'inventory.html','/inventory.js'=>'inventory.js','/academy'=>'academy.html','/academy.js'=>'academy.js','/automation'=>'automation.html','/automation.js'=>'automation.js','/airbnb'=>'airbnb.html','/airbnb.js'=>'airbnb.js','/enterprise'=>'enterprise.html','/enterprise.js'=>'enterprise.js','/smart-ai'=>'smart-ai.html','/smart-ai.js'=>'smart-ai.js'];
if($tenantMode&&in_array($path,['/tenant-brand.js','/tenant-brand.css'],true)){if($method!=='GET')reply(405,['error'=>'Method not allowed']);header('Content-Type: '.($path==='/tenant-brand.js'?'text/javascript':'text/css').'; charset=utf-8');readfile(__DIR__.$path);exit;}
if($path==='/professional-icon.svg'){
 if($method!=='GET'||parse_url($uri,PHP_URL_QUERY)!==null)reply(405,['error'=>'Method not allowed']);
 header('Content-Type: image/svg+xml; charset=utf-8');
 echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" rx="96" fill="#081d70"/><path d="M128 256l85 85 171-171" fill="none" stroke="#fff" stroke-width="36" stroke-linecap="round" stroke-linejoin="round"/></svg>';exit;
}
if(isset($files[$path])){
    if($method!=='GET')reply(405,['error'=>'Method not allowed']);
    $mime=['index.html'=>'text/html; charset=utf-8','app.js'=>'text/javascript; charset=utf-8','style.css'=>'text/css; charset=utf-8','tracking.html'=>'text/html; charset=utf-8','tracking.js'=>'text/javascript; charset=utf-8','tracking.css'=>'text/css; charset=utf-8','service-areas.html'=>'text/html; charset=utf-8','service-areas.js'=>'text/javascript; charset=utf-8','home-dna.html'=>'text/html; charset=utf-8','home-dna.js'=>'text/javascript; charset=utf-8','smart-quote.html'=>'text/html; charset=utf-8','smart-quote.js'=>'text/javascript; charset=utf-8','smart-booking.html'=>'text/html; charset=utf-8','smart-booking.js'=>'text/javascript; charset=utf-8','customer-portal.html'=>'text/html; charset=utf-8','customer-portal.js'=>'text/javascript; charset=utf-8','professional-portal.html'=>'text/html; charset=utf-8','professional-portal.js'=>'text/javascript; charset=utf-8','professional-offline.js'=>'text/javascript; charset=utf-8','professional-sw.js'=>'text/javascript; charset=utf-8','professional.webmanifest'=>'application/manifest+json; charset=utf-8','quality.html'=>'text/html; charset=utf-8','quality.js'=>'text/javascript; charset=utf-8','finance.html'=>'text/html; charset=utf-8','finance.js'=>'text/javascript; charset=utf-8','inventory.html'=>'text/html; charset=utf-8','inventory.js'=>'text/javascript; charset=utf-8','academy.html'=>'text/html; charset=utf-8','academy.js'=>'text/javascript; charset=utf-8','automation.html'=>'text/html; charset=utf-8','automation.js'=>'text/javascript; charset=utf-8','airbnb.html'=>'text/html; charset=utf-8','airbnb.js'=>'text/javascript; charset=utf-8','enterprise.html'=>'text/html; charset=utf-8','enterprise.js'=>'text/javascript; charset=utf-8','smart-ai.html'=>'text/html; charset=utf-8','smart-ai.js'=>'text/javascript; charset=utf-8'];
    if(str_starts_with($path,'/professional')){
      if(parse_url($uri,PHP_URL_QUERY)!==null)reply(400,['error'=>'Invalid query']);
      if($path==='/professional-portal'){
       header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; worker-src 'self'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
       header('Permissions-Policy: camera=(), microphone=(), geolocation=(self)');
      }
      if($path==='/professional-sw.js')header('Service-Worker-Allowed: /professional-portal');
    }
    if($path==='/quality')header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('Content-Type: '.$mime[$files[$path]]);if($tenantMode&&str_ends_with($files[$path],'.html')){echo str_replace('</head>','<link rel="stylesheet" href="/tenant-brand.css"><script defer src="/tenant-brand.js"></script></head>',file_get_contents(__DIR__.'/'.$files[$path]));}else readfile(__DIR__.'/'.$files[$path]);exit;
}
$routes=['/v1/auth/login'=>['POST'],'/v1/auth/logout'=>['POST'],'/v1/me'=>['GET'],'/v1/leads'=>['GET','POST'],'/v1/estimates/calculate'=>['POST']];
$target=str_starts_with($path,'/api/')?substr($path,4):'';
// OSRM itself is never proxied. Only the existing authenticated logistics API can request estimates.
$allowed=$routes[$target]??(preg_match('~^/v1/(?:leads|pricing/versions)/[1-9][0-9]{0,17}$~D',$target)?['GET']:null);
if(preg_match('~^/v1/admin/(overview|clients|estimates|jobs|schedules|audit)$~D',$target,$m))$allowed=in_array($m[1],['estimates','jobs'],true)?['GET','POST']:['GET'];
if(preg_match('~^/v1/admin/(clients|estimates|jobs)/[1-9][0-9]{0,17}$~D',$target))$allowed=['GET'];
if(preg_match('~^/v1/admin/(?:leads/[1-9][0-9]{0,17}/(?:transition|convert)|estimates/[1-9][0-9]{0,17}/transition|jobs/[1-9][0-9]{0,17}/(?:transition|schedule))$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/governance/(billing|team|assignments|content|consents|notifications|catalog|billing-summary)$~D',$target,$m))$allowed=in_array($m[1],['catalog','billing-summary'],true)?['GET']:['GET','POST'];
if(preg_match('~^/v1/admin/governance/(billing|team|content)/[1-9][0-9]{0,17}$~D',$target))$allowed=['GET'];
if(preg_match('~^/v1/admin/governance/(?:billing/[1-9][0-9]{0,17}/transition|team/[1-9][0-9]{0,17}/update|content/[1-9][0-9]{0,17}/discard|notifications/[1-9][0-9]{0,17}/cancel)$~D',$target))$allowed=['POST'];
if(in_array($target,['/v1/admin/logistics/context','/v1/admin/logistics/recommend'],true))$allowed=['POST'];
if(preg_match('~^/v1/tracking/(issue|owner|revoke|customer|cleaner)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/service-areas/(states|search|manual|get|save|team|evaluate)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/home-dna/(list|create|get|revise|history|access|access-state)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/smart-quote/(policy|save-policy|calculate|save|get|list)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/smart-booking/(capacity|save-capacity|preview|save|get|list|cancel)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/customer-portal/(login|logout|me|properties|quotes|services|requests|submit)$~D',$target)||preg_match('~^/v1/admin/customer-portal/(issue|revoke|publish|requests)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/professional-portal/(login|logout|me|schedule|instructions|submit|location)$~D',$target)||preg_match('~^/v1/admin/professional-portal/(issue|revoke|instructions|events)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/quality/(create|list|get|event|metrics|evidence)$~D',$target)||preg_match('~^/v1/(customer-portal|professional-portal)/quality/(list|get|event)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/finance/(issue|settle|capital|reverse|reconcile|list|get|report|export)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/inventory/(product|location|supplier|order|order-event|opening|receive|move|reverse|review|list|report|export)$~D',$target)||preg_match('~^/v1/professional-portal/inventory/(list|request)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/smart-ai/(catalog|preview|prepare|review|run-get|run-list|policy-get|policy-event|feedback|dashboard)$~D',$target)||preg_match('~^/v1/(customer-portal|professional-portal)/smart-ai/(catalog|preview)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/enterprise/(account-create|account-list|site-create|site-revise|site-list|site-get|contract-create|contract-revise|contract-list|contract-get|access-event|access-list|service-link|ticket-create|ticket-event|ticket-list|ticket-get|dashboard|statement-preview|statement-issue|statement-list|statement-get|statement-export)$~D',$target)||preg_match('~^/v1/professional-portal/enterprise/(site-list|site-get|ticket-create|ticket-list|ticket-get|ticket-event)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/airbnb/(profile-create|profile-revise|profile-get|profile-list|stay-create|stay-revise|stay-cancel|stay-get|stay-list|turnover-preview|turnover-prepare|turnover-list|turnover-get|turnover-event|linen-check|dashboard)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/automation/(catalog|rule-create|rule-version|rule-state|rule-list|preview|prepare|evaluate|approve|execute|cancel|resolve|run-get|run-list)$~D',$target))$allowed=['POST'];
if(preg_match('~^/v1/admin/academy/(seed|course|version|path|enroll|enroll-path|curriculum|practical|certify|revoke|report|verify|get)$~D',$target)||preg_match('~^/v1/professional-portal/academy/(list|get|lesson|review|attempt)$~D',$target))$allowed=['POST'];
if($tenantMode&&$target==='/v1/tenant/context')$allowed=['GET'];
if($tenantMode&&getenv('CORE_LAB')==='1'&&getenv('SYNMERON_HELENA_COMMAND_PILOT')==='1'&&$target==='/v1/admin/helena/command-center')$allowed=['GET'];
if($tenantMode&&preg_match('~^/v1/tenant/members/(list|invite|redeem|revoke-invite|deactivate)$~D',$target))$allowed=['POST'];
if($allowed===null)reply(404,['error'=>'Not found']);
if(!in_array($method,$allowed,true))reply(405,['error'=>'Method not allowed']);
if(isset($_SERVER['HTTP_ORIGIN'])&&$_SERVER['HTTP_ORIGIN']!=='http://'.$host)reply(403,['error'=>'Origin denied']);
if(($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')==='cross-site')reply(403,['error'=>'Origin denied']);
if($method==='POST'&&($_SERVER['HTTP_ORIGIN']??'')!=='http://'.$host)reply(403,['error'=>'Origin required']);
$auth=$_SERVER['HTTP_AUTHORIZATION']??'';
$anonymous=in_array($target,['/v1/auth/login','/v1/customer-portal/login','/v1/professional-portal/login'],true)||($tenantMode&&in_array($target,['/v1/tenant/context','/v1/tenant/members/redeem'],true));
if(!$anonymous&&!preg_match('/^Bearer [a-f0-9]{64}$/D',$auth))reply(401,['error'=>'Authentication required']);
$query=parse_url($uri,PHP_URL_QUERY);
if($query!==null&&(!in_array($target,['/v1/leads','/v1/admin/clients','/v1/admin/estimates','/v1/admin/jobs','/v1/admin/schedules','/v1/admin/audit','/v1/admin/governance/billing','/v1/admin/governance/team','/v1/admin/governance/assignments','/v1/admin/governance/content','/v1/admin/governance/consents','/v1/admin/governance/notifications'],true)||$method!=='GET'||!preg_match('/^(?:limit=[0-9]{1,2}|offset=[0-9]{1,5})(?:&(?:limit=[0-9]{1,2}|offset=[0-9]{1,5}))?$/D',$query)))reply(400,['error'=>'Invalid query']);
$headers=['Accept: application/json','Connection: close'];
if(!$anonymous)$headers[]='Authorization: '.$auth;
$body='';
if($method==='POST'){
    if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))!=='application/json')reply(415,['error'=>'JSON required']);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if(!is_string($raw)||strlen($raw)>16384)reply(413,['error'=>'Request too large']);
    $body=$raw;$headers[]='Content-Type: application/json';
}
$ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>12,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0]]);
$stream=@fopen('http://api:8080'.$target.($query!==null?'?'.$query:''),'rb',false,$ctx);
if($stream===false)reply(503,['error'=>'Private Core unavailable']);
$meta=stream_get_meta_data($stream);$response=stream_get_contents($stream,1048577);fclose($stream);
$status=$meta['wrapper_data'][0]??'';
if(!preg_match('~^HTTP/\S+ ([1-5][0-9]{2})\b~',$status,$match)||!is_string($response)||strlen($response)>1048576)reply(502,['error'=>'Invalid Core response']);
// Automation carries typed JSON objects, including empty rule params. Preserve
// nested object identity on this new route family; retain legacy response behavior.
if(str_starts_with($target,'/v1/admin/automation/')||str_starts_with($target,'/v1/admin/airbnb/')||str_starts_with($target,'/v1/admin/enterprise/')||str_starts_with($target,'/v1/professional-portal/enterprise/')||preg_match('~^/v1/(admin|customer-portal|professional-portal)/smart-ai/~',$target)){
    try{$typed=json_decode($response,false,32,JSON_THROW_ON_ERROR);}catch(Throwable){reply(502,['error'=>'Invalid Core response']);}
    if(!$typed instanceof stdClass)reply(502,['error'=>'Invalid Core response']);
    reply((int)$match[1],(array)$typed);
}
try{$data=json_decode($response,true,32,JSON_THROW_ON_ERROR);}catch(Throwable){reply(502,['error'=>'Invalid Core response']);}
if(!is_array($data))reply(502,['error'=>'Invalid Core response']);
reply((int)$match[1],$data);
