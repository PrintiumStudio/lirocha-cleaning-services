// Disposable same-origin workspace gateway. No connection to databases, no production use.
import http from 'node:http';
import {readFile,readdir,realpath,lstat} from 'node:fs/promises';
import {join} from 'node:path';
const paths=new Map([
 ['/api/v1/tenant/context','GET'],['/api/v1/auth/login','POST'],['/api/v1/me','GET'],['/api/v1/admin/overview','GET'],['/api/v1/auth/logout','POST']
]);
const anon=new Set(['/api/v1/tenant/context','/api/v1/auth/login']);
const limit=1048576,reqLimit=16384;
export function loopback(raw){
 if(typeof raw!=='string'||!/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(raw))throw Error('Disposable loopback origin required');
 const u=new URL(raw);if(!u.port||u.origin!==raw)throw Error('Invalid loopback port');return u.origin;
}
function reply(res,status,data){if(res.headersSent){res.destroy();return;}const body=Buffer.from(JSON.stringify(data));res.writeHead(status,{'Content-Type':'application/json; charset=utf-8','Content-Length':body.length});res.end(body);}
function headers(res){
 res.setHeader('Cache-Control','no-store');res.setHeader('X-Content-Type-Options','nosniff');res.setHeader('X-Frame-Options','DENY');res.setHeader('Referrer-Policy','no-referrer');res.setHeader('Permissions-Policy','camera=(), microphone=(), geolocation=()');
 res.setHeader('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'; worker-src 'none'; frame-ancestors 'none'");
}
async function bodyOf(req){
 const parts=[];let size=0;
 const declared=req.headers['content-length'];if(declared!==undefined&&(!/^[0-9]+$/.test(declared)||Number(declared)>reqLimit)){req.resume();return null;}
 for await(const chunk of req){size+=chunk.length;if(size>reqLimit){req.resume();return null;}parts.push(chunk);}
 return Buffer.concat(parts);
}
async function responseBody(response){
 if(!response.body)return null;
 const reader=response.body.getReader();let size=0;const parts=[];
 try{while(true){const r=await reader.read();if(r.done)break;size+=r.value.length;if(size>limit)return null;parts.push(Buffer.from(r.value));}return Buffer.concat(parts);}
 finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
}
export async function startGateway(upstream,dist){
 upstream=loopback(upstream);const root=await realpath(dist),assets=join(root,'assets');if((await lstat(assets)).isSymbolicLink())throw Error('Invalid asset directory');
 const files=new Map();
 const load=async(name,mime)=>{const path=join(root,name);if(!(await lstat(path)).isFile()||await realpath(path)!==path)throw Error('Invalid static file');const bytes=await readFile(path);if(bytes.length>2097152)throw Error('Static file too large');return {bytes,mime};};
 const html=await load('workspace.html','text/html; charset=utf-8');files.set('/',html);files.set('/workspace.html',html);
 for(const name of await readdir(assets)){if(!/^[A-Za-z0-9_-]+\.(?:js|css)$/.test(name))throw Error('Unexpected workspace asset');files.set('/assets/'+name,await load('assets/'+name,name.endsWith('.js')?'text/javascript; charset=utf-8':'text/css; charset=utf-8'));}
 let origin='';
 const server=http.createServer({requestTimeout:18000,headersTimeout:5000,maxHeaderSize:8192},async(req,res)=>{
  headers(res);
  try{
   if(req.headers.host!==new URL(origin).host){reply(res,403,{error:'Host denied'});return;}
   const supplied=req.headers.origin,site=req.headers['sec-fetch-site'];
   if((supplied!==undefined&&supplied!==origin)||(site!==undefined&&!['same-origin','none'].includes(site))){reply(res,403,{error:'Origin denied'});return;}
   const path=req.url??'',method=req.method??'';
   if(files.has(path)){if(method!=='GET'){reply(res,405,{error:'Method denied'});return;}const f=files.get(path);res.writeHead(200,{'Content-Type':f.mime,'Content-Length':f.bytes.length});res.end(f.bytes);return;}
   if(!paths.has(path)){reply(res,404,{error:'Unknown workspace path'});return;}
   if(paths.get(path)!==method){reply(res,405,{error:'Method denied'});return;}
   if(method==='POST'&&supplied!==origin){reply(res,403,{error:'Origin required'});return;}
   const auth=req.headers.authorization;
   if(!anon.has(path)&&!(typeof auth==='string'&&/^Bearer [a-f0-9]{64}$/.test(auth))){reply(res,401,{error:'Authentication required'});return;}
   const forward={Accept:'application/json',Origin:upstream};
   if(!anon.has(path))forward.Authorization=auth;
   let body;
   if(method==='POST'){
    if(typeof req.headers['content-type']!=='string'||!/^application\/json(?:\s*;|$)/i.test(req.headers['content-type'])){reply(res,415,{error:'JSON required'});return;}
    body=await bodyOf(req);if(body===null){reply(res,413,{error:'Request too large'});return;}forward['Content-Type']='application/json';
   }else if(req.headers['content-length']||req.headers['transfer-encoding']){reply(res,400,{error:'Unexpected body'});return;}
   const response=await fetch(upstream+path,{method,headers:forward,body,redirect:'manual',signal:AbortSignal.timeout(13000)});
   if(response.status>=300&&response.status<400){await response.body?.cancel();reply(res,502,{error:'Unexpected redirect'});return;}
   if(!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type')??'')||!/\bno-store\b/i.test(response.headers.get('cache-control')??'')){await response.body?.cancel();reply(res,502,{error:'Invalid gateway response'});return;}
   const data=await responseBody(response);
   if(data===null){reply(res,502,{error:'Invalid gateway response'});return;}
   let parsed;try{parsed=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(data));}catch{reply(res,502,{error:'Invalid gateway response'});return;}
   if(!parsed||Array.isArray(parsed)||typeof parsed!=='object'){reply(res,502,{error:'Invalid gateway response'});return;}
   if(response.status>=400){reply(res,response.status,{error:'Workspace request rejected'});return;}
   reply(res,response.status,parsed);
  }catch{reply(res,503,{error:'Workspace gateway unavailable'});}
 });
 await new Promise((resolve,reject)=>{server.once('error',reject);server.listen(0,'127.0.0.1',resolve);});origin='http://127.0.0.1:'+server.address().port;
 return {origin,close:()=>new Promise(resolve=>{server.close(resolve);server.closeAllConnections();})};
}
