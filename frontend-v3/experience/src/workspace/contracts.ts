import {isModule,type ModuleId} from './navigation';
export type Role='owner'|'staff'|'viewer';
export type Actor={id:number;role:Role};
export type TenantContext={organization_id:string;slug:string;segment:string;active:boolean;effective_modules:ModuleId[];branding:{version:number;name:string;tagline:string;primary:string;accent:string;monogram:string};plan_id:string|null;seats:number|null;commercial_billing_enabled:false};
export type Overview={leads:Record<string,number>;clients:number;estimates:Record<string,number>;jobs:Record<string,number>;upcoming:number};
export type Login={token:string;expires_in:number};
export class ContractError extends Error{constructor(){super('Invalid API response');this.name='ContractError';}}
function obj(v:unknown,keys:readonly string[]):Record<string,unknown>{if(!v||typeof v!=='object'||Array.isArray(v)||Object.keys(v).length!==keys.length||!keys.every(k=>Object.prototype.hasOwnProperty.call(v,k)))throw new ContractError();return v as Record<string,unknown>;}
function int(v:unknown,min=0,max=Number.MAX_SAFE_INTEGER):number{if(typeof v!=='number'||!Number.isSafeInteger(v)||v<min||v>max)throw new ContractError();return v;}
function str(v:unknown,re:RegExp):string{if(typeof v!=='string'||!re.test(v))throw new ContractError();return v;}
const slug=/^[a-z][a-z0-9-]{2,39}$/;
const uuid=/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
const color=/^#[a-fA-F0-9]{6}$/;
export function decodeContext(v:unknown):TenantContext{
 const r=obj(v,['organization_id','slug','segment','active','effective_modules','branding','plan_id','seats','commercial_billing_enabled']);
 const b=obj(r.branding,['version','name','tagline','primary','accent','monogram']);
 if(typeof r.active!=='boolean'||r.commercial_billing_enabled!==false||!Array.isArray(r.effective_modules)||r.effective_modules.length>18||!r.effective_modules.every(isModule)||new Set(r.effective_modules).size!==r.effective_modules.length)throw new ContractError();
 const segment=str(r.segment,/^(cleaning|painting|construction|framing|epoxy|landscape)$/);
 const plan=r.plan_id===null?null:str(r.plan_id,slug),seats=r.seats===null?null:int(r.seats,1,250);
 if((plan===null)!==(seats===null)||(r.active&&(segment!=='cleaning'||plan===null))||(!r.active&&r.effective_modules.length))throw new ContractError();
 return {organization_id:str(r.organization_id,uuid),slug:str(r.slug,slug),segment,active:r.active,effective_modules:[...r.effective_modules],branding:{version:int(b.version),name:str(b.name,/^[A-Za-z0-9 .,&!()_-]{2,80}$/),tagline:str(b.tagline,/^[A-Za-z0-9 .,&!()_-]{0,100}$/),primary:str(b.primary,color),accent:str(b.accent,color),monogram:str(b.monogram,/^[A-Z0-9]{1,4}$/)},plan_id:plan,seats,commercial_billing_enabled:false};
}
export function decodeLogin(v:unknown):Login{const r=obj(v,['token','expires_in']);return {token:str(r.token,/^[a-f0-9]{64}$/),expires_in:int(r.expires_in,3600,3600)};}
export function decodeActor(v:unknown):Actor{const r=obj(v,['id','role']);return {id:int(r.id,1),role:str(r.role,/^(owner|staff|viewer)$/) as Role};}
function counts(v:unknown,keys:readonly string[]):Record<string,number>{
 if(Array.isArray(v)){if(v.length===0)return {};throw new ContractError();}
 if(!v||typeof v!=='object')throw new ContractError();
 const out:Record<string,number>={};let total=0;
 for(const [k,n] of Object.entries(v)){if(!keys.includes(k))throw new ContractError();out[k]=int(n);total+=out[k];if(!Number.isSafeInteger(total))throw new ContractError();}
 return out;
}
export function decodeOverview(v:unknown):Overview{const r=obj(v,['leads','clients','estimates','jobs','upcoming']);return {leads:counts(r.leads,['new','contacted','converted','closed']),clients:int(r.clients),estimates:counts(r.estimates,['draft','requested','accepted','declined','expired']),jobs:counts(r.jobs,['pending','scheduled','active','completed','cancelled']),upcoming:int(r.upcoming)};}
export function decodeLogout(v:unknown):true{if(obj(v,['success']).success!==true)throw new ContractError();return true;}
export function total(counts:Record<string,number>):number{return Object.values(counts).reduce((sum,v)=>sum+v,0);}
