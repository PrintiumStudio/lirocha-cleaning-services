import http from 'node:http';
import {realpath,lstat,readFile,readdir} from 'node:fs/promises';
import {join} from 'node:path';
import {loopback} from './gateway.mjs';
export const platformPaths=new Set('auth/login auth/logout me organizations/create organizations/list organizations/get organizations/event plans/create plans/version plans/list plans/get licenses/issue licenses/event licenses/list licenses/get branding/revise branding/get modules/event modules/get provision/status audit/list dashboard catalog'.split(' ').map(x=>'/api/v1/platform/'+x));
const bodyLimit=16384,responseLimit=1048576;
function reply(res,status,v){if(res.headersSent){res.destroy();return;}const b=Buffer.from(JSON.stringify(v));res.writeHead(status,{'Content-Type':'application/json; charset=utf-8','Content-Length':b.length});res.end(b);}
async function bounded(req,max){const parts=[];let n=0;for await(const chunk of req){n+=chunk.length;if(n>max)return null;parts.push(Buffer.from(chunk));}return Buffer.concat(parts);}
export async function startPlatformGateway(upstream,dist,unified=false){
 upstream=loopback(upstream);const root=await realpath(dist),assets=join(root,'assets'),files=new Map();
 if((await lstat(assets)).isSymbolicLink())throw Error('Invalid assets');
 const load=async(name,mime)=>{const p=join(root,name);if(!(await lstat(p)).isFile()||await realpath(p)!==p)throw Error('Invalid static file');const b=await readFile(p);if(b.length>2097152)throw Error('Static file too large');return {b,mime};};
 const entry=unified?'unified-platform.html':'platform.html';const page=await load(entry,'text/html; charset=utf-8');files.set('/',page);files.set('/'+entry,page);
 for(const name of await readdir(assets)){if(!/^[A-Za-z0-9_-]+\.(js|css)$/.test(name))throw Error('Invalid asset');files.set('/assets/'+name,await load('assets/'+name,name.endsWith('.js')?'text/javascript; charset=utf-8':'text/css; charset=utf-8'));}
 let origin='';const server=http.createServer({requestTimeout:18000,headersTimeout:5000,maxHeaderSize:8192},async(req,res)=>{
 res.setHeader('Cache-Control','no-store');res.setHeader('X-Content-Type-Options','nosniff');res.setHeader('X-Frame-Options','DENY');res.setHeader('Referrer-Policy','no-referrer');res.setHeader('Permissions-Policy','camera=(), microphone=(), geolocation=()');res.setHeader('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'none'; worker-src 'none'; frame-ancestors 'none'");
 try{const path=req.url??'',method=req.method,site=req.headers['sec-fetch-site'],supplied=req.headers.origin;if(req.headers.host!==new URL(origin).host||(supplied!==undefined&&supplied!==origin)||(site!==undefined&&!['same-origin','none'].includes(site))){reply(res,403,{error:'Origin denied'});return;}
 if(files.has(path)){if(method!=='GET'){reply(res,405,{error:'Method denied'});return;}const f=files.get(path);res.writeHead(200,{'Content-Type':f.mime,'Content-Length':f.b.length});res.end(f.b);return;}
 if(!platformPaths.has(path)){reply(res,404,{error:'Platform route denied'});return;}if(method!=='POST'){reply(res,405,{error:'Method denied'});return;}if(supplied!==origin){reply(res,403,{error:'Origin required'});return;}
 const auth=req.headers.authorization,login=path.endsWith('/auth/login');if(!login&&!(typeof auth==='string'&&/^Bearer [a-f0-9]{64}$/.test(auth))){reply(res,401,{error:'Authentication required'});return;}
 if(!/^application\/json(?:\s*;|$)/i.test(req.headers['content-type']??'')){reply(res,415,{error:'JSON required'});return;}const len=req.headers['content-length'];if(len!==undefined&&(!/^\d+$/.test(len)||Number(len)>bodyLimit)){req.resume();reply(res,413,{error:'Request too large'});return;}
 const body=await bounded(req,bodyLimit);if(body===null){reply(res,413,{error:'Request too large'});return;}let json;try{json=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(body));}catch{reply(res,400,{error:'Invalid JSON'});return;}if(!json||typeof json!=='object'||Array.isArray(json)){reply(res,400,{error:'Invalid JSON'});return;}
 const headers={Origin:upstream,'Content-Type':'application/json',Accept:'application/json',...(!login?{Authorization:auth}:{})};const response=await fetch(upstream+path,{method:'POST',headers,body,redirect:'manual',signal:AbortSignal.timeout(13000)});
 if(response.status>=300&&response.status<400||!/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type')??'')||!response.headers.get('cache-control')?.includes('no-store')||!response.body){await response.body?.cancel();reply(res,502,{error:'Invalid upstream response'});return;}
 const reader=response.body.getReader();let size=0;const chunks=[];try{for(;;){const v=await reader.read();if(v.done)break;size+=v.value.length;if(size>responseLimit){reply(res,502,{error:'Response too large'});return;}chunks.push(Buffer.from(v.value));}}finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
 const parsed=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(Buffer.concat(chunks)));if(!parsed||typeof parsed!=='object'||Array.isArray(parsed)){reply(res,502,{error:'Invalid upstream response'});return;}reply(res,response.status,response.ok?parsed:{error:'Platform request rejected'});
 }catch{reply(res,503,{error:'Platform unavailable'});}
 });await new Promise((resolve,reject)=>{server.once('error',reject);server.listen(0,'127.0.0.1',resolve);});origin='http://127.0.0.1:'+server.address().port;return {origin,close:()=>new Promise(resolve=>{server.close(resolve);server.closeAllConnections();})};
}
