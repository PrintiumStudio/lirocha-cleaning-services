import {ContractError} from '../contracts';
import {prepare,decodeOperation,defaults,InputError,record,type Data,type FormValues,type RecordData,type Prepared} from '../operations/schemas';
import {operation} from '../operations/registry';
import type {AdvancedOperation} from './registry';

export const roomTypes=['bedroom','bath','kitchen','living','dining','office','laundry','hall'] as const;
export const floors=['hardwood','tile','carpet','laminate','vinyl','stone','other'] as const;
export const surfaces=['wood','glass','steel','stone','laminate','ceramic','fabric','other'] as const;
export const pets=['dog','cat','bird','other'] as const;
export const restrictions=['no_bleach','no_ammonia','no_fragrance','no_abrasives','no_acidic_cleaners'] as const;
export const preferences=['shoes_off','quiet_cleaning','eco_products','avoid_moving_furniture','close_doors','prioritize_kitchen','prioritize_bathrooms'] as const;
export type Room={key:number;type:string;size:string;heavy:boolean;sqft:string;floor:string;surfaces:string[];delicate:boolean};
export const newRoom=(key=1):Room=>({key,type:'bedroom',size:'M',heavy:false,sqft:'160',floor:'hardwood',surfaces:['wood'],delicate:false});
function fail(label:string):never{throw new InputError(label);}
function enumValue(v:unknown,list:readonly string[],label:string):string{if(typeof v!=='string'||!list.includes(v))return fail(label);return v;}
function integer(v:unknown,min:number,max:number,label:string):number{if(typeof v!=='number'&&!(typeof v==='string'&&/^\d+$/.test(v)))return fail(label);const n=Number(v);if(!Number.isSafeInteger(n)||n<min||n>max)return fail(label);return n;}
function bool(v:unknown,label:string):boolean{if(v===true||v==='true')return true;if(v===false||v==='false')return false;return fail(label);}
function json(v:string|undefined,label:string):unknown{try{return JSON.parse(v??'');}catch{return fail(label);}}
function choices(v:unknown,allowed:readonly string[],label:string):string[]{if(!Array.isArray(v)||v.length>allowed.length||new Set(v).size!==v.length)return fail(label);return v.map(x=>enumValue(x,allowed,label));}
export function parseRooms(values:FormValues,mode:'estimate'|'property'):RecordData[]{
 const raw=json(values.rooms,'Rooms');if(!Array.isArray(raw)||raw.length<1||raw.length>40)return fail('Rooms (1–40)');
 const keys=new Set<number>();
 const rows:RecordData[]=[];
 for(const [i,x] of raw.entries()){
  if(!record(x))return fail('Room '+(i+1));
  const type=enumValue(x.type,roomTypes,'Room type'),size=enumValue(x.size,['S','M','L'],'Room size'),heavy=bool(x.heavy,'Heavy cleaning');
  if(mode==='estimate'){
   const estimateRoom:RecordData={id:i+1,type,size,heavy,position:i};
   rows.push(estimateRoom);
   continue;
  }
  const key=integer(x.key,1,2147483647,'Room key');
  if(keys.has(key))return fail('Unique room keys');
  keys.add(key);
  const propertyRoom:RecordData={key,type,size,heavy,sqft:integer(x.sqft,1,100000,'Room square feet'),floor:enumValue(x.floor,floors,'Floor'),surfaces:choices(x.surfaces,surfaces,'Surfaces'),delicate:bool(x.delicate,'Delicate surfaces')};
  rows.push(propertyRoom);
 }
 return rows;
}
export function advancedDefaults(op:AdvancedOperation):FormValues{
 const v=defaults(op);
 if(op.id==='crm.schedule'){v.starts_at='';v.ends_at='';}
 if(op.id==='booking.save')v.start_date='';
 if(op.structured==='property'||op.structured==='estimate')v.rooms=JSON.stringify([newRoom()]);
 if(op.structured==='property'){v.pets='[]';v.restrictions='[]';v.preferences='[]';}
 if(op.structured==='weekdays')v.weekdays=JSON.stringify([1,2,3,4,5]);
 return v;
}
export function localInstant(raw:string):number{
 if(!/^20\d{2}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/.test(raw))return fail('Date and UTC offset');
 const time=Date.parse(raw);if(!Number.isFinite(time))return fail('Date and UTC offset');
 const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'}).formatToParts(time);
 const part=(key:string)=>parts.find(p=>p.type===key)?.value;
 const wall=part('year')+'-'+part('month')+'-'+part('day')+'T'+part('hour')+':'+part('minute')+':'+part('second');
 if(wall!==raw.slice(0,19))return fail('Valid New York local time and explicit offset');
 return time;
}
function transition(from:Data,to:Data,allowed:Record<string,string[]>){if(typeof from!=='string'||typeof to!=='string'||!allowed[from]?.includes(to))fail('Valid state transition');}
export function prepareAdvanced(op:AdvancedOperation,values:FormValues,requestKey?:string):Prepared{
 const p=prepare(op,values),b=p.body;
 if(!b)return p;
 if(op.structured==='estimate')b.rooms=parseRooms(values,'estimate');
 if(op.structured==='property'){
  if(!record(b.profile))return fail('Property');const rooms=parseRooms(values,'property');
  if(rooms.reduce((sum,r)=>sum+Number(r.sqft),0)>Number(b.profile.sqft))return fail('Room area cannot exceed property area');
  b.profile={...b.profile,rooms,pets:choices(json(values.pets,'Pets'),pets,'Pets'),restrictions:choices(json(values.restrictions,'Restrictions'),restrictions,'Restrictions'),preferences:choices(json(values.preferences,'Preferences'),preferences,'Preferences')};
 }
 if(op.structured==='weekdays'){
  if(!record(b.config))return fail('Capacity');
  const raw=json(values.weekdays,'Weekdays');if(!Array.isArray(raw)||!raw.length||raw.length>7||new Set(raw).size!==raw.length)return fail('Weekdays');
  b.config.weekdays=raw.map(v=>integer(v,1,7,'Weekday')).sort((a,b)=>a-b);
  const {work_start,break_start,break_end,work_end}=b.config;
  if(!(Number(work_start)<Number(break_start)&&Number(break_start)<Number(break_end)&&Number(break_end)<Number(work_end)))return fail('Work and break ordering');
 }
 if(op.id==='crm.estimate-transition')transition(b.expected_status,b.status,{draft:['requested','expired'],requested:['accepted','declined','expired']});
 if(op.id==='crm.job-transition')transition(b.expected_status,b.status,{pending:['cancelled'],scheduled:['active','cancelled'],active:['completed','cancelled']});
 if(op.id==='crm.schedule'&&localInstant(String(b.starts_at))>=localInstant(String(b.ends_at)))return fail('End must follow start');
 if(op.id==='booking.save'&&(!Array.isArray(b.team_ids)||b.team_ids.length!==1))return fail('One eligible team');
 if(op.id==='governance.team-update'){b.active=bool(b.active,'Active');b.expected_active=bool(b.expected_active,'Current active state');}
 if(op.id==='quality.event'){
  const kind=enumValue(b.kind,['assess','verify','finalize'],'Event');
  if(kind==='finalize'){b.item_key=null;b.result=null;b.reason=null;}
  else{
   if(typeof b.item_key!=='string'||!/^(safety|room-[1-9]\d*-[a-z]+)$/.test(b.item_key))return fail('Checklist item');
   const result=enumValue(b.result,kind==='verify'?['pass','fail']:['pass','fail','na'],'Assessment result');
   if(result==='pass'){if(b.reason!=='none')return fail('No reason for passing item');b.reason=null;}
   else enumValue(b.reason,result==='na'?['not_present','not_in_scope','access_denied']:['missed_task','residue','dust','streaks','safety','damage','other'],'Assessment reason');
  }
 }
 if(op.id==='inventory.product'){
  b.contains_bleach=bool(b.contains_bleach,'Contains bleach');
  if(!/^[A-Z0-9][A-Z0-9-]{0,31}$/.test(String(b.sku))||(b.kind==='equipment')!==(b.category==='equipment')||b.kind==='equipment'&&b.unit!=='each'||Number(b.min_qty)>Number(b.max_qty))return fail('Product classification or quantity');
  if(b.category==='chemical'){if(typeof b.sds_ref!=='string'||!/^SYN-[A-Z0-9][A-Z0-9-]{0,63}$/.test(b.sds_ref))return fail('SDS reference');}
  else if(b.sds_ref!==null||b.hazard!=='none'||b.contains_bleach!==false)return fail('Nonchemical product metadata');
 }
 if(op.id==='inventory.location'&&(['vehicle','team'].includes(String(b.kind))!==(b.team_id!==null)||(b.kind==='property')!==(b.property_id!==null)))return fail('Location reference');
 if(op.id==='inventory.supplier'&&!/^SYN-[A-Z0-9][A-Z0-9-]{0,27}$/.test(String(b.code)))return fail('Supplier code');
 if(op.keyed&&requestKey!==undefined){if(!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(requestKey))return fail('Request key');b.request_key=requestKey;}
 if(new TextEncoder().encode(JSON.stringify(b)).length>16384)return fail('Request too large');
 return p;
}
export function decodeAdvanced(op:AdvancedOperation,raw:unknown):RecordData{
 const result=decodeOperation(op,raw);
 for(const k of ['event_id','schedule_id','team_id'])if(op.required.includes(k)){const n=Number(result[k]);if(!Number.isSafeInteger(n)||n<1)throw new ContractError();}
 if(op.required.includes('total_cents')&&(!Number.isSafeInteger(result.total_cents)||Number(result.total_cents)<0))throw new ContractError();
 if(op.id==='booking.save'&&result.status!=='proposed')throw new ContractError();
 if(op.id==='booking.cancel'&&result.status!=='cancelled')throw new ContractError();
 if(op.id==='crm.estimate-create'&&result.status!=='draft')throw new ContractError();
 if(op.id==='crm.job-create'&&result.status!=='pending')throw new ContractError();
 if(op.id==='crm.schedule'&&result.status!=='scheduled')throw new ContractError();
 if(op.id==='booking.capacity-save'&&!record(result.config))throw new ContractError();
 return result;
}
export function previewValues(op:AdvancedOperation,v:FormValues):FormValues{
 if(!op.preview)throw Error('No preview available');const read=operation(op.preview);
 return Object.fromEntries(read.fields.map(f=>[f.key,v[f.key]??'']));
}
// Review evidence contains only the normalized server projection. No token, no persistence.
function canonical(v:Data):string{if(Array.isArray(v))return '['+v.map(canonical).join(',')+']';if(record(v))return '{'+Object.keys(v).sort().map(k=>JSON.stringify(k)+':'+canonical(v[k])).join(',')+'}';return JSON.stringify(v);}
export function reviewEvidence(op:AdvancedOperation,values:FormValues,result:RecordData):string{
 if(op.preview==='quote.calculate'){
  if(!record(result.result)||result.result.booking_authorized!==false||Number(result.property_revision)!==Number(values.property_revision)||Number(result.policy_version)!==Number(values.policy_version))throw Error('Quote preview is not current.');
 }else if(op.preview==='booking.preview'){
  const team=Number(values.team_ids);if(!Array.isArray(result.options)||result.options.length!==1||!record(result.options[0])||Number(result.options[0].team_id)!==team||Number(result.options[0].capacity_revision)!==Number(values.capacity_revision)||result.booking_authorized!==false)throw Error('No current eligible team. Review capacity and proposal.');
 }else throw Error('No preview available');
 return canonical({fields:previewValues(op,values),capacity:values.capacity_revision??'',response:result});
}
