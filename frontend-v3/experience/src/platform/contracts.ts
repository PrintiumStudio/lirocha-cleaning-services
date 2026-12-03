import type {Spec} from './registry';
export type Data=Record<string,unknown>;export type Values=Record<string,string>;
export function obj(v:unknown):Data{if(!v||typeof v!=='object'||Array.isArray(v))throw Error('Invalid server object');return v as Data;}
export function str(v:unknown):string{if(typeof v!=='string'||v.length>4096)throw Error('Invalid text');return v;}
export function num(v:unknown):number{if(typeof v!=='number'||!Number.isSafeInteger(v)||v<0)throw Error('Invalid number');return v;}
export function bool(v:unknown):boolean{if(typeof v!=='boolean')throw Error('Invalid boolean');return v;}
export function rows(v:unknown,max=100):Data[]{if(!Array.isArray(v)||v.length>max)throw Error('Invalid list');return v.map(obj);}
export function strings(v:unknown,max=18):string[]{if(!Array.isArray(v)||v.length>max)throw Error('Invalid list');return v.map(str);}
function id(v:unknown){const x=str(v);if(!/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/.test(x))throw Error('Invalid ID');return x;}
function choice(v:unknown,a:readonly string[]){const x=str(v);if(!a.includes(x))throw Error('Invalid choice');return x;}
function text(v:unknown,min:number,max:number){const x=str(v);if(x.length<min||x.length>max||x.trim()!==x||!/^[A-Za-z0-9 .,&!()_-]*$/.test(x))throw Error('Invalid display text');return x;}
export function color(v:unknown){const x=str(v);if(!/^#[a-fA-F0-9]{6}$/.test(x))throw Error('Use hexadecimal color');const rgb=[1,3,5].map(i=>parseInt(x.slice(i,i+2),16)/255).map(n=>n<=0.04045?n/12.92:((n+0.055)/1.055)**2.4);if(1.05/(0.2126*rgb[0]+0.7152*rgb[1]+0.0722*rgb[2]+0.05)<4.5)throw Error('Color must meet 4.5:1 against white');return x.toLowerCase();}
export function effective(mods:string[],disabled:string[],deps:Data):string[]{let result=mods.filter(x=>!disabled.includes(x));for(;;){const next=result.filter(x=>strings(deps[x]??[]).every(d=>result.includes(d)));if(next.length===result.length)return next;result=next;}}
function brand(v:unknown){const x=obj(v);return {version:num(x.version),name:text(x.name,2,80),tagline:text(x.tagline,0,100),primary:color(x.primary),accent:color(x.accent),monogram:str(x.monogram)};}
function nullable(v:unknown,fn:(x:unknown)=>unknown){return v===null?null:fn(v);}
function org(v:unknown):Data{const x=obj(v);return {organization_id:id(x.organization_id),slug:str(x.slug),segment:str(x.segment),state:choice(x.state,['pending','active','suspended','archived']),organization_version:num(x.organization_version),provision_state:nullable(x.provision_state,str),manifest_hash:nullable(x.manifest_hash,str),license_id:nullable(x.license_id,id),license_state:nullable(x.license_state,str),license_kind:nullable(x.license_kind,str),starts_at:nullable(x.starts_at,str),ends_at:nullable(x.ends_at,str),plan_version_id:nullable(x.plan_version_id,num),seats:nullable(x.seats,num),plan_id:nullable(x.plan_id,str),licensed_modules:strings(x.licensed_modules),disabled_modules:strings(x.disabled_modules),effective_modules:strings(x.effective_modules),active:bool(x.active),branding:brand(x.branding)};}
function plan(v:unknown):Data{const x=obj(v);return {id:num(x.id),plan_id:str(x.plan_id),version:num(x.version),seats:num(x.seats),price_cents:nullable(x.price_cents,num),modules:strings(x.modules)};}
function license(v:unknown):Data{const x=obj(v);return {id:id(x.id),organization_id:id(x.organization_id),plan_version_id:num(x.plan_version_id),kind:choice(x.kind,['trial','term']),starts_at:str(x.starts_at),ends_at:str(x.ends_at),state:choice(x.state,['active','suspended','revoked']),version:num(x.version)};}
export function decode(op:string,v:unknown):Data{const x=obj(v);switch(op){
case 'me':return {id:num(x.id),role:choice(x.role,['admin','auditor'])};
case 'auth/login':if(!/^[a-f0-9]{64}$/.test(str(x.token))||x.expires_in!==3600)throw Error('Invalid session');return {token:x.token,expires_in:3600};
case 'auth/logout':if(x.success!==true)throw Error('Logout not confirmed');return {success:true};
case 'dashboard':if(x.commercial_billing_enabled!==false)throw Error('Unexpected billing');return {organizations:num(x.organizations),active_sample:num(x.active_sample),partial:bool(x.partial),plans:num(x.plans),commercial_billing_enabled:false};
case 'catalog':{const m=strings(x.modules),d=obj(x.dependencies);if(m.length!==18||new Set(m).size!==18)throw Error('Invalid catalog');const deps:Data={};for(const k of m){const a=strings(d[k]??[]);if(a.some(y=>!m.includes(y)))throw Error('Invalid dependency');deps[k]=a;}return {modules:m,dependencies:deps,segments:rows(x.segments,6).map(y=>({id:str(y.id),operational:bool(y.operational)})),plans:rows(x.plans,4).map(y=>({id:str(y.id),seats:num(y.seats),modules:strings(y.modules)}))};}
case 'organizations/list':return {items:rows(x.items).map(org)};
case 'organizations/get':case 'organizations/create':case 'organizations/event':return org(x);
case 'provision/status':return {state:nullable(x.state,str),manifest_hash:nullable(x.manifest_hash,str)};
case 'plans/list':return {items:rows(x.items).map(y=>({id:str(y.id),name:str(y.name),versions:rows(y.versions,50).map(z=>({id:num(z.id),version:num(z.version),seats:num(z.seats),price_cents:nullable(z.price_cents,num)}))}))};
case 'plans/get':case 'plans/create':case 'plans/version':return plan(x);
case 'licenses/list':return {items:rows(x.items).map(license)};
case 'licenses/get':case 'licenses/issue':case 'licenses/event':return license(x);
case 'branding/get':case 'branding/revise':return {branding:brand(x.branding)};
case 'modules/get':return {licensed_modules:strings(x.licensed_modules),disabled_modules:strings(x.disabled_modules),effective_modules:strings(x.effective_modules)};
case 'modules/event':return {module:str(x.module),version:num(x.version),effective_modules:strings(x.effective_modules)};
case 'audit/list':return {items:rows(x.items,50).map(y=>({id:num(y.id),actor_id:nullable(y.actor_id,num),action:str(y.action),entity:str(y.entity),created_at:str(y.created_at)}))};
default:throw Error('Unknown operation');}}
export function prepare(spec:Spec,values:Values,catalog:Data):Data{const out:Data={};for(const f of spec.fields){const v=values[f.key]??'';let n:unknown=v;if(f.kind==='number'){if(f.nullable&&v==='')n=null;else{if(!/^(0|[1-9][0-9]*)$/.test(v))throw Error('Enter '+f.label);n=num(Number(v));}}
if(f.kind==='choice')n=choice(v,f.choices??[]);if(f.kind==='boolean')n=choice(v,['true','false'])==='true';
if(f.kind==='modules'){n=v.split(',').map(x=>x.trim()).filter(Boolean);const a=strings(n);if(new Set(a).size!==a.length||!['crm','home-dna','quote'].every(x=>a.includes(x))||a.some(x=>!strings(catalog.modules).includes(x))||effective(a,[],obj(catalog.dependencies)).length!==a.length)throw Error('Select a dependency-complete plan');}
if(['organization_id','license_id'].includes(f.key))n=id(v);
if(['slug','plan_id'].includes(f.key)&&!/^[a-z][a-z0-9-]{2,39}$/.test(v))throw Error('Use valid lowercase slug');
if(f.key==='name')n=text(v,2,80);if(f.key==='tagline')n=text(v,0,100);if(['primary','accent'].includes(f.key))n=color(v);if(f.key==='monogram'&&!/^[A-Z0-9]{1,4}$/.test(v))throw Error('Use 1–4 uppercase letters or digits');if(f.key==='module')n=choice(v,strings(catalog.modules));if(f.key==='seats'&&(Number(n)<1||Number(n)>250))throw Error('Seats 1–250');if(f.key==='price_cents'&&n!==null&&Number(n)>100000000)throw Error('Price too large');if(f.key==='limit'&&(Number(n)<1||Number(n)>50))throw Error('Page size 1–50');if(f.key==='plan_version_id'&&Number(n)<1)throw Error('Plan version required');
if(['starts_at','ends_at'].includes(f.key)&&(!/^20[2-9][0-9]-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(v)||!Number.isFinite(Date.parse(v))||new Date(v).toISOString().replace('.000Z','Z')!==v))throw Error('Use UTC YYYY-MM-DDTHH:mm:ssZ');out[f.key]=n;}
if(spec.id==='licenses/issue'){const span=Date.parse(str(out.ends_at))-Date.parse(str(out.starts_at));if(span<=0||span>(out.kind==='trial'?30:366)*86400000||Date.parse(str(out.ends_at))<=Date.now())throw Error('Invalid license interval');}return out;}
export function defaults(spec:Spec):Values{const d:Values={};for(const f of spec.fields)d[f.key]=f.key==='after_id'?'0':f.key==='limit'?'25':f.key==='primary'?'#081d70':f.key==='accent'?'#166534':f.key==='modules'?'crm,home-dna,quote':f.choices?.[0]??(f.kind==='boolean'?'false':'');return d;}
