import {api,ApiError,executeOperation,executeAdvanced,type HelenaPreview} from './api';
import {advancedOperation,resolveOperation} from './advanced/registry';
import {prepareAdvanced,previewValues,reviewEvidence} from './advanced/contracts';
import {prepare,InputError,type FormValues,type RecordData} from './operations/schemas';
import {ContractError,type TenantContext,type Actor,type Overview} from './contracts';
import {allowedDestination,type Destination} from './navigation';
export type State={phase:'loading'|'signed-out'|'authenticating'|'ready'|'blocked'|'unavailable';context:TenantContext|null;actor:Actor|null;overview:Overview|null;helena:HelenaPreview|null;busy:boolean;message:string;updated:number|null;destination:Destination};
const initial:State={phase:'loading',context:null,actor:null,overview:null,helena:null,busy:true,message:'Checking tenant access…',updated:null,destination:'dashboard'};
export class Session{
 private state:State=initial;
 private listeners=new Set<()=>void>();
 private token:string|null=null;
 private expires=0;
 private identity:string|null=null;
 private epoch=0;
 private active:AbortController|null=null;
 private expiryTimer:ReturnType<typeof setTimeout>|undefined;
 private live=false;
 private operationEpoch:number|null=null;
 constructor(private readonly operational=false,private readonly advanced=false,private readonly unified=false){}
 canNavigate(){return this.operationEpoch===null&&this.state.phase==='ready'&&!this.state.busy;}
 getSnapshot=()=>this.state;
 subscribe=(listener:()=>void)=>{this.listeners.add(listener);return ()=>{this.listeners.delete(listener);};};
 private set(next:State){this.state=next;for(const fn of this.listeners)fn();}
 private invalidate(){this.operationEpoch=null;this.epoch++;this.active?.abort();this.active=null;clearTimeout(this.expiryTimer);this.token=null;this.expires=0;}
 private clear(phase:State['phase'],message:string,context:TenantContext|null=null){this.invalidate();this.set({...initial,phase,busy:false,context,message});}
 private begin(){this.active?.abort();const c=new AbortController();this.active=c;return {signal:c.signal,epoch:++this.epoch};}
 private current(e:number){return this.live&&e===this.epoch;}
 private bind(c:TenantContext){if(this.identity!==null&&this.identity!==c.organization_id)throw new ContractError();this.identity=c.organization_id;return c;}
 private scheduleExpiry(){clearTimeout(this.expiryTimer);this.expiryTimer=setTimeout(()=>{if(this.token)this.clear('signed-out','Session expired. Sign in again.',this.state.context);},Math.max(0,this.expires-Date.now()));}
 private error(err:unknown,context:TenantContext|null,login=false){
  if(err instanceof ApiError){
   if(err.status===401){this.clear('signed-out',login?'Invalid email or password.':'Session expired or revoked. Sign in again.',context);return;}
   if(err.status===429&&login){this.clear('signed-out','Too many sign-in attempts. Try again later.',context);return;}
   if(err.status===403){this.clear('blocked','Access denied. Check tenant access before signing in again.');return;}
   if(err.status===400&&login){this.clear('signed-out','Invalid sign-in details.',context);return;}
  }
  this.clear('unavailable','Connection or response unavailable. No private data retained. Check access again.');
 }
 start(){this.live=true;void this.refresh(true);}
 stop(){this.live=false;this.invalidate();this.identity=null;this.state=initial;}
 offline(){if(this.live)this.clear('unavailable','Offline. Private data cleared. Reconnect and sign in again.');}
 async refresh(force=false,requested?:Destination){
  if(!this.live)return;
  if(!navigator.onLine){this.offline();return;}
  if(this.operationEpoch!==null||this.state.phase==='authenticating'||(this.state.busy&&!force))return;
  if(this.token&&Date.now()>=this.expires){this.clear('signed-out','Session expired. Sign in again.',this.state.context);return;}
  const token=this.token,previous=this.state,dest=requested??previous.destination;
  const op=this.begin();
  this.set({...previous,busy:true,overview:null,helena:null,updated:null,message:'Checking tenant access…'});
  let context:TenantContext|null=null;
  try{
   const raw=await api.context(op.signal);if(!this.current(op.epoch))return;context=this.bind(raw);
   if(!context.active){this.clear('blocked','Tenant access is inactive. Contact your administrator.',context);return;}
   if(!token){this.set({...initial,phase:'signed-out',context,busy:false,message:'Sign in to your company workspace.'});return;}
   const actor=await api.me(token,op.signal);if(!this.current(op.epoch))return;
   let overview:Overview|null=null;
   if(context.effective_modules.includes('crm')){
    try{overview=await api.overview(token,op.signal);}
    catch(e){if(!(e instanceof ApiError&&e.status===403))throw e;const next=await api.context(op.signal);if(!this.current(op.epoch))return;context=this.bind(next);if(!context.active){this.clear('blocked','Tenant access is inactive. Contact your administrator.',context);return;}if(context.effective_modules.includes('crm'))throw e;}
   }
   if(!this.current(op.epoch))return;
   if(Date.now()>=this.expires){this.clear('signed-out','Session expired. Sign in again.',context);return;}
   let helena:HelenaPreview|null=null;
   if(this.unified&&dest==='dashboard'&&actor.role==='owner'&&context.effective_modules.includes('smart-ai')){
    try{
     helena=await api.helena(token,op.signal);
     if(!this.current(op.epoch))return;
     if(helena.organization_id!==context.organization_id)throw new ContractError();
    }catch(e){if(!(e instanceof ApiError&&e.status===404))throw e;}
   }
   if(!this.current(op.epoch))return;
   if(Date.now()>=this.expires){this.clear('signed-out','Session expired. Sign in again.',context);return;}
   this.set({phase:'ready',context,actor,overview,helena,busy:false,updated:Date.now(),message:'Access verified.',destination:allowedDestination(dest,context.active,context.effective_modules)?dest:'dashboard'});
  }catch(e){if(this.current(op.epoch))this.error(e,context);}
 }
 async login(email:string,password:string){
  if(!this.live||this.state.busy||this.state.phase!=='signed-out'||!this.state.context?.active)return;
  if(!navigator.onLine){this.offline();return;}
  const context=this.state.context,op=this.begin();this.set({...initial,phase:'authenticating',context,message:'Signing in…'});
  try{
   const fresh=await api.context(op.signal);if(!this.current(op.epoch))return;const next=this.bind(fresh);
   if(!next.active){this.clear('blocked','Tenant access is inactive. Contact your administrator.',next);return;}
   const result=await api.login(email,password,op.signal);if(!this.current(op.epoch))return;
   this.token=result.token;this.expires=Date.now()+result.expires_in*1000;this.scheduleExpiry();
   this.set({...initial,phase:'loading',context:next,message:'Verifying session…'});
   await this.refresh(true);
  }catch(e){if(this.current(op.epoch))this.error(e,context,true);}
 }
 async logout(){
  const token=this.token,context=this.state.context;
  this.clear('signed-out','Signed out locally. Revocation not yet confirmed.',context);
  const e=this.epoch;
  if(!token)return;
  try{await api.logout(token,new AbortController().signal);if(this.current(e)&&this.state.phase==='signed-out')this.set({...this.state,message:'Signed out. Server revocation confirmed.'});}
  catch{if(this.current(e)&&this.state.phase==='signed-out')this.set({...this.state,message:'Signed out locally. Server revocation could not be confirmed.'});}
 }
 async runOperation(id:string,values:FormValues,confirmed:boolean):Promise<RecordData>{
  const extra=this.advanced?advancedOperation(id):undefined;const op=resolveOperation(id,this.advanced);if(extra)prepareAdvanced(extra,values);else prepare(op,values);
  const before=this.state,token=this.token;
  if(!this.operational||!this.live||this.operationEpoch!==null||before.phase!=='ready'||before.busy||!token||!before.context||!before.actor||before.destination!==op.module||!before.context.effective_modules.includes(op.module)||!op.roles.includes(before.actor.role)||op.write&&!confirmed)throw Error('Operation not authorized.');
  if(!navigator.onLine){this.offline();throw Error('Offline. No request sent.');}
  if(Date.now()>=this.expires){this.clear('signed-out','Session expired. Sign in again.',before.context);throw Error('Session expired.');}
  const task=this.begin();this.operationEpoch=task.epoch;let dispatched=false;
  try{
   const context=this.bind(await api.context(task.signal));if(!this.current(task.epoch))throw Error('Session changed.');
   if(!context.active||!context.effective_modules.includes(op.module)){this.clear('blocked','Access changed. Check tenant access again.');throw Error('Access changed.');}
   const actor=await api.me(token,task.signal);if(!this.current(task.epoch))throw Error('Session changed.');
   if(actor.id!==before.actor.id||actor.role!==before.actor.role||!op.roles.includes(actor.role)||Date.now()>=this.expires){this.clear('blocked','Access changed. Sign in again.');throw Error('Access changed.');}
   if(extra?.preview){
    if(typeof values.__review!=='string'||!values.__review||values.__review.length>1048576)throw new InputError('Review the server preview before saving');
    const check=await executeOperation(extra.preview,previewValues(extra,values),token,task.signal);
    if(!this.current(task.epoch))throw Error('Session changed.');
    let evidence:string;try{evidence=reviewEvidence(extra,values,check);}catch{throw new InputError('Current preview is no longer eligible; review again');}
    if(evidence!==values.__review)throw new InputError('Preview changed; review again');
    const fresh=this.bind(await api.context(task.signal));if(!this.current(task.epoch))throw Error('Session changed.');
    const who=await api.me(token,task.signal);if(!this.current(task.epoch))throw Error('Session changed.');
    if(!fresh.active||!fresh.effective_modules.includes(op.module)||who.id!==actor.id||who.role!==actor.role||Date.now()>=this.expires){this.clear('blocked','Access changed. Check tenant access again.');throw Error('Access changed.');}
   }
   dispatched=true;
   const result=extra?await executeAdvanced(id,values,token,task.signal):await executeOperation(id,values,token,task.signal);
   if(!this.current(task.epoch)||Date.now()>=this.expires)throw Error('Session changed.');
   // Revalidate after response, so a license/role change during a read cannot display stale private data.
   const after=this.bind(await api.context(task.signal));if(!this.current(task.epoch))throw Error('Session changed.');
   const currentActor=await api.me(token,task.signal);if(!this.current(task.epoch))throw Error('Session changed.');
   if(!after.active||!after.effective_modules.includes(op.module)||currentActor.id!==actor.id||currentActor.role!==actor.role){this.clear('blocked','Access changed. Check tenant access again.');throw Error('Access changed.');}
   this.set({...this.state,context:after,actor:currentActor,updated:Date.now(),message:'Access verified.'});return result;
  }catch(e){
   const unknown=op.write&&dispatched?'Write outcome may be unknown. Verify the record before submitting again.':'Request unavailable. No private data retained.';
   if(this.current(task.epoch)){
    if(e instanceof ApiError&&[400,404,409,410,422].includes(e.status))throw Error(e.status===409?'Conflict. Reload and review the current record.':e.status===404||e.status===410?'Record unavailable or expired.':'Request rejected. Check the inputs.');
    if(e instanceof InputError)throw e;
    if(e instanceof ApiError&&(e.status===401||e.status===403))this.error(e,null);
    else this.clear('unavailable',unknown);
   }
   throw Error(unknown);
  }finally{if(this.operationEpoch===task.epoch)this.operationEpoch=null;}
 }
 navigate(destination:Destination){if(this.operationEpoch===null&&this.state.phase==='ready'&&!this.state.busy&&this.state.context&&allowedDestination(destination,this.state.context.active,this.state.context.effective_modules))void this.refresh(false,destination);}
}
