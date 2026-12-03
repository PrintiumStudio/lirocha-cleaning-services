<?php
declare(strict_types=1);
require_once __DIR__.'/../src/DocumentStore.php';
require_once __DIR__.'/../src/ContextBuilder.php';
use Synmeron\Helena\{Actor,Denied};
use Synmeron\Helena\Knowledge\{DocumentStore,Retriever,ContextBuilder,SourceRegistry};
function ck(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function reject(callable $f,string $reason):void{try{$f();}catch(Denied $e){ck($e->reason===$reason,'unexpected rejection '.$e->reason);return;}throw new RuntimeException('expected '.$reason);}
function kid():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);}
function conn(string $role):PDO{return new PDO('pgsql:host=db;dbname=helena_lab','knowledge_'.$role,trim(file_get_contents('/run/secrets/'.$role)),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
function searchJson(string $q,string $locale='en-US',int $limit=5):string{return json_encode(['query'=>$q,'locale'=>$locale,'limit'=>$limit],JSON_THROW_ON_ERROR);}
function until(int $seconds=86400):string{return gmdate('Y-m-d\TH:i:s\Z',time()+$seconds);}
function envActor(int $id=1,string $role='owner'):Actor{return new Actor(getenv('HELENA_TENANT'),$id,$role);}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
 $s=new SourceRegistry();$store=new DocumentStore(conn('curator'),$s);$ctx=new ContextBuilder(new Retriever(conn('reader')),$s);
 $author=envActor();$reviewer=envActor(2);$staff=envActor(3,'staff');$side=getenv('KNOWLEDGE_SIDE');$local=$side==='a'?'tenantalpha':'tenantbeta';$peer=$side==='a'?'tenantbeta':'tenantalpha';
 $fixtures=[['en-US','cleaning windows','Synthetic cleaning windows windows; '.$local],['pt-BR','limpeza carpetes','Ensaio sintético: limpeza de carpetes carpetes.'],['es-US','limpieza suelos','Ensayo sintético: limpieza de suelos suelos.']];
 foreach($fixtures as [$lang,$q,$body]){
  $id=kid();$v=$store->publishCandidate($author,$id,'fixture-manual','residential',0,'Synthetic '.$lang,$lang,until(),[$body,'Unrelated sample']);
  ck($v===1,'version one');ck($ctx->build($staff,searchJson($q,$lang))['status']==='insufficient_evidence','pending excluded');
  $store->review($reviewer,$id,1,'approve');$r=$ctx->build($staff,searchJson($q,$lang,1));
  ck(count($r['items'])===1&&$r['items'][0]['reference']['document_id']===$id&&$r['items'][0]['reference']['chunk']===1&&$r['items'][0]['reference']['locale']===$lang,'language and relevance');
  ck($r['items'][0]['reference']['url']==='https://manual.example.invalid/cleaning'&&strlen($r['items'][0]['reference']['sha256'])===64&&$r['items'][0]['trust']==='untrusted_reference'&&$r['action_authorized']===false,'provenance only');
  if($lang==='en-US'){$en=$id;}
 }
 ck($ctx->build($staff,searchJson($local))['status']==='references_only','own tenant evidence');
 ck($ctx->build($staff,searchJson($peer))['status']==='insufficient_evidence','foreign content absent');
 ck($ctx->build($staff,searchJson('limpeza carpetes','en-US'))['status']==='insufficient_evidence','no automatic translation or cross-language fallback');
 ck($ctx->build($staff,searchJson('zzznomatchtoken'))['items']===[],'no fabrication');
 $store->publishCandidate($author,$en,'fixture-manual','residential',1,'Version two','en-US',until(),['Synthetic cleaning windows revised '.$local]);
 ck($ctx->build($staff,searchJson('cleaning windows'))['items']===[],'no fallback when new version pending');
 $store->review($reviewer,$en,2,'approve');ck($ctx->build($staff,searchJson('cleaning windows'))['items'][0]['reference']['version']===2,'current version');
 $store->review($reviewer,$en,2,'revoke');ck($ctx->build($staff,searchJson('cleaning windows'))['items']===[],'revoked excluded');
 $rejected=kid();$store->publishCandidate($author,$rejected,'fixture-manual','products',0,'Rejected','en-US',until(),['rejectmarker']);$store->review($reviewer,$rejected,1,'reject');ck($ctx->build($staff,searchJson('rejectmarker'))['items']===[],'rejected excluded');
 $exp=kid();$store->publishCandidate($author,$exp,'fixture-manual','equipment',0,'Expiring','en-US',until(5),['expiringmarker']);$store->review($reviewer,$exp,1,'approve');ck(count($ctx->build($staff,searchJson('expiringmarker'))['items'])===1,'fresh visible');sleep(6);ck($ctx->build($staff,searchJson('expiringmarker'))['items']===[],'expired excluded');
 $safety=kid();$store->publishCandidate($author,$safety,'fixture-safety','safety',0,'Synthetic safety','en-US',until(),['sourceoffmarker']);$store->review($reviewer,$safety,1,'approve');ck(count($ctx->build($staff,searchJson('sourceoffmarker'))['items'])===1,'source active');
 echo "Three-language retrieval, ranking, references, version/review/expiry lifecycle, tenant content: PASS\n";
}
