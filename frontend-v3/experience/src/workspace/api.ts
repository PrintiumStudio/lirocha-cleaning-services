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
export const api=Object.freeze({
 context:(signal:AbortSignal)=>request('tenant/context','GET',decodeContext,signal),
 login:(email:string,password:string,signal:AbortSignal)=>request('auth/login','POST',decodeLogin,signal,undefined,{email,password}),
 me:(token:string,signal:AbortSignal)=>request('me','GET',decodeActor,signal,token),
 overview:(token:string,signal:AbortSignal)=>request('admin/overview','GET',decodeOverview,signal,token),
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
