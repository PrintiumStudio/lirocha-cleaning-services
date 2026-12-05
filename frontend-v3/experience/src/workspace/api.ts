import {operation} from './operations/registry';
import {prepare,decodeOperation,type FormValues} from './operations/schemas';
import {decodeActor,decodeContext,decodeLogin,decodeLogout,decodeOverview,ContractError} from './contracts';
export class ApiError extends Error{constructor(public readonly status:number){super('API request rejected');this.name='ApiError';}}
const root='/api/v1/';
const limit=1048576;
async function request<T>(path:string,method:'GET'|'POST',decode:(v:unknown)=>T,signal:AbortSignal,token?:string,body?:object):Promise<T>{
 const controller=new AbortController();const cancel=()=>controller.abort();signal.addEventListener('abort',cancel,{once:true});if(signal.aborted)cancel();
 const timer=setTimeout(cancel,14000);
 try{
  const headers:Record<string,string>={Accept:'application/json'};
  if(token){if(!/^[a-f0-9]{64}$/.test(token))throw new ContractError();headers.Authorization='Bearer '+token;}
  if(method==='POST')headers['Content-Type']='application/json';
  const response=await fetch(root+path,{method,headers,body:method==='POST'?JSON.stringify(body??{}):undefined,signal:controller.signal,credentials:'omit',mode:'same-origin',cache:'no-store',redirect:'error',referrerPolicy:'no-referrer'});
  if(!response.ok){await response.body?.cancel();throw new ApiError(response.status);}
  if(!/^application\/json(?:\s*;|$)/i.test(response.headers.get('Content-Type')??'')||!/\bno-store\b/i.test(response.headers.get('Cache-Control')??''))throw new ContractError();
  const reader=response.body?.getReader();if(!reader)throw new ContractError();const decoder=new TextDecoder('utf-8',{fatal:true});let size=0,text='';
  try{while(true){const part=await reader.read();if(part.done)break;size+=part.value.byteLength;if(size>limit)throw new ContractError();text+=decoder.decode(part.value,{stream:true});}text+=decoder.decode();}finally{await reader.cancel().catch(()=>{});reader.releaseLock();}
  let raw:unknown;try{raw=JSON.parse(text);}catch{throw new ContractError();}return decode(raw);
 }finally{clearTimeout(timer);signal.removeEventListener('abort',cancel);}
}
export type HelenaPreview = {
 organization_id: string;
 synthetic: true;
 summary: {leads: number; jobs: number};
 alerts: string[];
 sources: {name: string; status: 'current'|'unavailable'; expires_at: string|null}[];
};

function pilotRecord(value:unknown,keys:string[]):Record<string,unknown>{
 if(value===null||typeof value!=='object'||Array.isArray(value))throw new ContractError();
 const result=value as Record<string,unknown>;
 if(Object.keys(result).length!==keys.length||!keys.every(key=>Object.hasOwn(result,key)))throw new ContractError();
 return result;
}

function pilotText(value:unknown):string{
 if(typeof value!=='string'||value.length===0||value.length>200)throw new ContractError();
 return value;
}

function pilotCount(value:unknown):number{
 if(typeof value!=='number'||!Number.isSafeInteger(value)||value<0||value>256)throw new ContractError();
 return value;
}

function decodeHelena(value:unknown):HelenaPreview{
 const r=pilotRecord(value,['organization_id','synthetic','summary','alerts','sources']);
 const id=pilotText(r.organization_id);
 if(!/^[0-9a-f-]{36}$/.test(id)||r.synthetic!==true||!Array.isArray(r.alerts)||r.alerts.length>5||
    !Array.isArray(r.sources)||r.sources.length>7)throw new ContractError();
 const summary=pilotRecord(r.summary,['leads','jobs']);
 const sources=r.sources.map((item:unknown):HelenaPreview['sources'][number]=>{
  const source=pilotRecord(item,['name','status','expires_at']);
  const name=pilotText(source.name);
  if(source.status==='unavailable'&&source.expires_at===null)return {name,status:'unavailable',expires_at:null};
  if(source.status==='current'&&typeof source.expires_at==='string'&&
     /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(source.expires_at)&&Number.isFinite(Date.parse(source.expires_at))){
   return {name,status:'current',expires_at:source.expires_at};
  }
  throw new ContractError();
 });
 return {organization_id:id,synthetic:true,summary:{leads:pilotCount(summary.leads),jobs:pilotCount(summary.jobs)},
  alerts:r.alerts.map(pilotText),sources};
}

export const api=Object.freeze({
 context:(signal:AbortSignal)=>request('tenant/context','GET',decodeContext,signal),
 login:(email:string,password:string,signal:AbortSignal)=>request('auth/login','POST',decodeLogin,signal,undefined,{email,password}),
 me:(token:string,signal:AbortSignal)=>request('me','GET',decodeActor,signal,token),
 overview:(token:string,signal:AbortSignal)=>request('admin/overview','GET',decodeOverview,signal,token),
 helena:(token:string,signal:AbortSignal)=>request('admin/helena/command-center','GET',decodeHelena,signal,token),
 logout:(token:string,signal:AbortSignal)=>request('auth/logout','POST',decodeLogout,signal,token,{})
});

// Internal transport only: external callers choose a fixed operation ID, never an arbitrary URL.
export function executeOperation(id:string,values:FormValues,token:string,signal:AbortSignal){const op=operation(id),p=prepare(op,values);return request(p.path,p.method,v=>decodeOperation(op,v),signal,token,p.body);}

import {advancedOperation} from './advanced/registry';
import {prepareAdvanced,decodeAdvanced} from './advanced/contracts';
export function executeAdvanced(id:string,values:FormValues,token:string,signal:AbortSignal){
 const op=advancedOperation(id);if(!op)throw Error('Unknown advanced operation');
 const p=prepareAdvanced(op,values,op.keyed?crypto.randomUUID():undefined);
 return request(p.path,p.method,v=>decodeAdvanced(op,v),signal,token,p.body);
}
