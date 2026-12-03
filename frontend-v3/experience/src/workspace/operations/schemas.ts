import {ContractError} from '../contracts';
import type {Operation,FieldSpec} from './registry';
export type Scalar=string|number|boolean|null;
export interface RecordData{[key:string]:Data}
export type Data=Scalar|Data[]|RecordData;
export type FormValues=Record<string,string>;
export type Prepared={path:string;method:'GET'|'POST';body?:RecordData};
export class InputError extends Error{constructor(public readonly field:string){super('Check '+field+'.');this.name='InputError';}}
export function record(v:unknown):v is RecordData{return !!v&&typeof v==='object'&&!Array.isArray(v);}
const safeKey=/^[A-Za-z0-9_ .:\/-]{1,180}$/;
function put(target:RecordData,path:string,value:Data){
 const keys=path.split('.');let t=target;
 for(const k of keys.slice(0,-1)){if(!record(t[k]))t[k]={};t=t[k] as RecordData;}
 t[keys[keys.length-1]]=value;
}
const day=()=>new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
export function defaults(op:Operation):FormValues{return Object.fromEntries(op.fields.map(f=>[f.key,f.initial==='@today'?day():f.initial??'']));}
function parse(field:FieldSpec,value:string):Data{
 const v=value.trim(),bad=():never=>{throw new InputError(field.label);};
 if(!v){if(field.nullable)return null;if(field.optional)return '';bad();}
 if(field.kind==='int'||field.kind==='decimal'){
  if(!(field.kind==='int'?/^-?\d+$/:/^-?\d+(?:\.\d+)?$/).test(v))bad();
  const n=Number(v);if(!Number.isFinite(n)||(field.kind==='int'&&!Number.isSafeInteger(n))||n<(field.min??0)||n>(field.max??Number.MAX_SAFE_INTEGER))bad();return n;
 }
 if(field.kind==='ids'){const parts=v.split(',').map(x=>x.trim());if(parts.length>25||parts.some(x=>!/^[1-9]\d{0,15}$/.test(x)||!Number.isSafeInteger(Number(x)))||new Set(parts).size!==parts.length)bad();return parts.map(Number);}
 if(field.kind==='legs'){
  const rows=v.split(';').map(x=>x.trim()).filter(Boolean);if(rows.length>180)bad();
  const node=(s:string)=>s==='HQ'?'HQ':/^[1-9]\d{0,15}$/.test(s)&&Number.isSafeInteger(Number(s))?Number(s):bad();
  return rows.map(row=>{const a=row.split(',').map(x=>x.trim());if(a.length!==4||!a.slice(2).every(x=>/^\d{1,4}$/.test(x))||Number(a[2])>360||Number(a[3])>3000)bad();return {from:node(a[0]),to:node(a[1]),minutes:Number(a[2]),tenths_mile:Number(a[3])} as RecordData;});
 }
 if(field.kind==='choice'){if(!field.options?.includes(v))bad();return field.numeric?Number(v):v;}
 if(field.kind==='date'){if(!/^20\d{2}-\d{2}-\d{2}$/.test(v)||!Number.isFinite(Date.parse(v+'T00:00:00Z'))||new Date(v+'T00:00:00Z').toISOString().slice(0,10)!==v)bad();return v;}
 if(v.length>(field.max??120)||/[\u0000-\u001f\u007f]/.test(v)||(field.pattern&&!new RegExp(field.pattern).test(v))||(field.kind==='email'&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)))bad();
 return v;
}
export function prepare(op:Operation,values:FormValues):Prepared{
 const body:RecordData={};let path=op.path;
 for(const field of op.fields){const v=parse(field,values[field.key]??'');
  if(field.key==='id'&&path.includes('{id}')){if(typeof v!=='number'||!Number.isSafeInteger(v)||v<1)throw new InputError(field.label);path=path.replace('{id}',String(v));}
  else put(body,field.key,v);
 }
 for(const [k,v] of Object.entries(op.fixed??{}))put(body,k,v as Data);
 if(op.method==='GET'){
  if(op.page==='offset')path+='?limit='+body.limit+'&offset='+body.offset;
  return {method:'GET',path};
 }
 return {method:'POST',path,body};
}
const privateKey=/(?:^|_)(?:password|token|credential|secret|authorization|api_key|answer_key|correct_answer|base64)(?:_|$)/i;
function clean(v:unknown,depth:number,count:{n:number}):Data{
 if(++count.n>80000||depth>16)throw new ContractError();
 if(v===null||typeof v==='boolean')return v;
 if(typeof v==='number'){if(!Number.isFinite(v)||Math.abs(v)>Number.MAX_SAFE_INTEGER)throw new ContractError();return v;}
 if(typeof v==='string'){if(v.length>65536)throw new ContractError();return v;}
 if(Array.isArray(v)){if(v.length>2000)throw new ContractError();return v.map(x=>clean(x,depth+1,count));}
 if(!v||typeof v!=='object')throw new ContractError();
 const out:RecordData={};
 for(const [k,x] of Object.entries(v)){if(!safeKey.test(k)||['__proto__','constructor','prototype'].includes(k))throw new ContractError();if(privateKey.test(k))continue;out[k]=clean(x,depth+1,count);}
 return out;
}
function validId(v:Data|undefined){return typeof v==='number'&&Number.isSafeInteger(v)&&v>0||typeof v==='string'&&/^[1-9]\d{0,15}$/.test(v)&&Number.isSafeInteger(Number(v));}
const arrayKeys=new Set(['items','skills','intents','profiles','options','rejected','recommendations','excluded_days','required_legs','courses','enrollments','imports']);
const objectKeys=new Set(['profile','result','snapshot','summary','pnl','cash_flow','balance','metrics','candidate','planning','recommendation','service_performance']);
const boolKeys=new Set(['active','partial','booking_authorized','dry_run','scheduler_enabled']);
export function decodeOperation(op:Operation,raw:unknown):RecordData{
 if(!record(raw))throw new ContractError();const value=clean(raw,0,{n:0});if(!record(value)||'error' in value)throw new ContractError();
 for(const key of op.required){
  if(!Object.prototype.hasOwnProperty.call(value,key))throw new ContractError();
  const v=value[key];if(arrayKeys.has(key)&&!Array.isArray(v))throw new ContractError();
  if(objectKeys.has(key)&&!record(v)&&!(Array.isArray(v)&&v.length===0))throw new ContractError();
  if(boolKeys.has(key)&&typeof v!=='boolean')throw new ContractError();
  if(['id','job_id','client_id','property_id','rental_id','revision','property_revision','policy_version'].includes(key)&&!validId(v))throw new ContractError();
  if(['status','phase','decision','kind','skill','engine','context_revision'].includes(key)&&(typeof v!=='string'||!v))throw new ContractError();
  if(['properties','inspections','finalized','low_stock_count','pending_requests','open_orders_count'].includes(key)&&(typeof v!=='number'||!Number.isSafeInteger(v)||v<0))throw new ContractError();
  if(key==='currency'&&v!=='USD')throw new ContractError();
  if(['policy','capacity','position'].includes(key)&&v!==null&&!record(v))throw new ContractError();
 }
 if(Array.isArray(value.items)&&value.items.some(x=>!record(x)))throw new ContractError();
 if('next_after_id' in value&&value.next_after_id!==null&&!(Number.isSafeInteger(value.next_after_id)&&Number(value.next_after_id)>=0)&&!validId(value.next_after_id))throw new ContractError();
 if('has_more' in value&&typeof value.has_more!=='boolean')throw new ContractError();
 if('booking_authorized' in value&&value.booking_authorized!==false)throw new ContractError();
 if('dry_run' in value&&value.dry_run!==true)throw new ContractError();
 const selected:RecordData={};for(const key of [...op.show,'next_after_id','next_before_revision','has_more'])if(Object.prototype.hasOwnProperty.call(value,key))selected[key]=value[key];
 return selected;
}
