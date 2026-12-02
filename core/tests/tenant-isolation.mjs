import assert from 'node:assert/strict';
import {randomUUID} from 'node:crypto';
const E=process.env,P=E.LR_PLATFORM_URL,A=E.LR_TENANT_A_URL,B=E.LR_TENANT_B_URL;
let n=0;
function check(ok,label){assert.ok(ok,label);n++;console.log('PASS Tenant: '+label);}
const w=a=>({...a,confirmed:true,request_key:randomUUID()});
const utc=s=>new Date(s).toISOString().replace(/\.\d{3}Z$/,'Z');
async function req(base,path,body,token='',expected=200,origin=base){
 const response=await fetch(base+'/api/v1/'+path,{method:body===undefined?'GET':'POST',headers:{Origin:origin,...(body===undefined?{}:{'Content-Type':'application/json'}),...(token?{Authorization:'Bearer '+token}:{})},body:body===undefined?undefined:JSON.stringify(body),redirect:'error',signal:AbortSignal.timeout(15000)});
 const v=await response.json();const okay=Array.isArray(expected)?expected.includes(response.status):expected===null?response.status>=400&&response.status<500:response.status===expected;
 assert.ok(okay,path+' expected '+expected+' got '+response.status);assert.equal(response.headers.get('cache-control'),'no-store');return {status:response.status,data:v};
}
const login=async(base,email,pw,platform=false)=>(await req(base,(platform?'platform/':'')+'auth/login',{email,password:pw})).data.token;
const mode=process.argv[2];
if(mode==='setup'){
 const token=await login(P,'platform@example.invalid',E.LR_PLATFORM_PW,true),call=async(op,a={},s=200)=>(await req(P,'platform/'+op,a,token,s)).data;
 const plans=await call('plans/list'),enterprise=plans.items.find(p=>p.id==='enterprise').versions[0],catalog=await call('catalog');
 const small=await call('plans/version',w({plan_id:'enterprise',expected_version:enterprise.version,seats:2,price_cents:null,modules:catalog.modules}),201);
 const ids={};for(const [suffix,name,primary,accent,plan] of [['A','Synthetic Li Rocha','#081d70','#166534',enterprise],['B','Synthetic Evergreen','#174b37','#704214',small]]){
  const org=await call('organizations/create',w({slug:'lab-company-'+suffix.toLowerCase(),name,segment:'cleaning'}),201);
  await call('branding/revise',w({organization_id:org.organization_id,expected_version:0,name,tagline:'Independent laboratory',primary,accent,monogram:suffix==='A'?'LR':'EG'}),201);
  const license=await call('licenses/issue',w({organization_id:org.organization_id,plan_version_id:plan.id,kind:suffix==='A'?'term':'trial',starts_at:utc(Date.now()-60000),ends_at:utc(Date.now()+86400000)}),201);
  ids[suffix]={organization_id:org.organization_id,license_id:license.id,plan_version_id:plan.id};
 }
 console.log(JSON.stringify(ids));process.exit(0);
}
if(mode==='activate'){
 const t=await login(P,'platform@example.invalid',E.LR_PLATFORM_PW,true);
 for(const id of [E.LR_TENANT_A_ID,E.LR_TENANT_B_ID]){const v=await req(P,'platform/organizations/event',w({organization_id:id,expected_version:1,state:'active'}),t,201);check(v.data.active&&v.data.provision_state==='ready','verified organization activated');}
 process.exit(0);
}
if(mode==='unavailable'){await req(A,'tenant/context',undefined,'',503);await req(B,'tenant/context',undefined,'',503);check(true,'control database outage blocks both tenants');process.exit(0);}
assert.equal(mode,'test');
assert.notEqual(A,B);assert.notEqual(P,A);assert.notEqual(P,B);
const pt=await login(P,'platform@example.invalid',E.LR_PLATFORM_PW,true),aud=await login(P,'auditor@example.invalid',E.LR_PLATFORM_AUDITOR_PW,true);
const at=await login(A,'owner@example.invalid',E.LR_OWNER_PW),bt=await login(B,'owner@example.invalid',E.LR_TENANT_B_PW);
const staff=await login(A,'staff@example.invalid',E.LR_STAFF_PW),viewer=await login(A,'viewer@example.invalid',E.LR_VIEWER_PW);
const pcall=async(op,a={},s=200)=>(await req(P,'platform/'+op,a,pt,s)).data;
const ctxa=(await req(A,'tenant/context')).data,ctxb=(await req(B,'tenant/context')).data;
check(ctxa.organization_id===E.LR_TENANT_A_ID&&ctxb.organization_id===E.LR_TENANT_B_ID&&ctxa.branding.name!==ctxb.branding.name&&ctxa.seats===250&&ctxb.seats===2,'tenant binding, distinct brand and pinned version');
for(const [base,good,bad] of [[A,at,bt],[B,bt,at]]){await req(base,'me',undefined,good);await req(base,'me',undefined,bad,401);await req(base,'me',undefined,pt,401);await req(base,'me',undefined,aud,401);await req(base,'leads',undefined,bad,401);await req(base,'tenant/members/list',{},bad,401);await req(base,'tenant/members/list',{},good);await req(base,'platform/organizations/list',{},good,404);}
await req(P,'platform/me',{},at,401);await req(P,'platform/me',{},bt,401);await req(P,'leads',undefined,pt,404);await req(B,'me',undefined,staff,401);await req(B,'me',undefined,viewer,401);await req(A,'tenant/members/list',{},staff,403);await req(A,'tenant/members/list',{},viewer,403);
await req(A,'tenant/members/list',{},at,403,'https://external.invalid');await req(P,'platform/catalog',{},pt,403,'https://external.invalid');await req(A,'tenant/context',undefined,'',403,'https://external.invalid');
check(true,'cross-role, cross-platform and origin denials');
const sourceFamilies=[['admin/overview',undefined],['admin/home-dna/get',{id:1}],['admin/smart-quote/policy',{}],['admin/smart-booking/list',{after_id:0,limit:1}],['admin/logistics/context',{job_id:1,start_date:'2090-01-01',days:1}],['admin/service-areas/get',{}],['tracking/owner',{job_id:1}],['admin/customer-portal/requests',{client_id:1,after_id:0,limit:1}],['admin/professional-portal/events',{job_id:1,after_id:0,limit:1}],['admin/quality/metrics',{days:30}],['admin/finance/list',{}],['admin/governance/catalog',undefined],['admin/inventory/report',{}],['admin/academy/report',{}],['admin/airbnb/dashboard',{from:'2026-01-01',through:'2026-01-02'}],['admin/enterprise/account-list',{after_id:0,limit:1}],['admin/automation/catalog',{}],['admin/smart-ai/catalog',{}]];
for(const [path,body] of sourceFamilies){await req(A,path,body,bt,null);await req(B,path,body,at,null);check(true,'foreign token denied '+path);}
async function fixture(base,token,label){
 const l=(await req(base,'leads',{name:'SYNTHETIC '+label,email:'isolation-'+label.toLowerCase()+'@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},token,201)).data;
 await req(base,'admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},token);
 const c=(await req(base,'admin/leads/'+l.id+'/convert',{expected_status:'contacted'},token,201)).data.client_id;
 const ca=(await req(base,'admin/customer-portal/issue',{client_id:c},token,201)).data;
 const ct=(await req(base,'customer-portal/login',{credential:ca.credential})).data.token;
 await req(base,'customer-portal/submit',{kind:'property',target_id:null,label:'SYNTHETIC '+label+' PRIVATE',desired_date:null,request_key:randomUUID()},ct,201);
 const t=(await req(base,'admin/governance/team',{display_name:'Synthetic '+label+' Crew',work_role:'Contractor'},token,201)).data.id;
 const pa=(await req(base,'admin/professional-portal/issue',{team_id:t},token,201)).data;
 const pro=(await req(base,'professional-portal/login',{credential:pa.credential})).data.token;
 return {lead:l.id,client:c,ct,pro,credential:ca.credential,professionalCredential:pa.credential};
}
const [fa,fb]=await Promise.all([fixture(A,at,'ALPHA'),fixture(B,bt,'BETA')]);
check(fb.lead===1,'second database independent identity sequence');
const localA=(await req(A,'leads/1',undefined,at)).data,localB=(await req(B,'leads/1',undefined,bt)).data;check(localA.name!==localB.name,'same local numeric id resolves only local data');
for(const [base,local,foreign] of [[A,fa,fb],[B,fb,fa]]){const requests=(await req(base,'customer-portal/requests',{after_id:0,limit:25},local.ct)).data;check(requests.items.length===1,'local customer record');await req(base,'customer-portal/requests',{after_id:0,limit:25},foreign.ct,401);await req(base,'customer-portal/login',{credential:foreign.credential},'',401);await req(base,'professional-portal/schedule',{after_id:0,limit:25},local.pro);await req(base,'professional-portal/schedule',{after_id:0,limit:25},foreign.pro,401);await req(base,'professional-portal/login',{credential:foreign.professionalCredential},'',401);}
if(E.LR_TENANT_A_JOB&&E.LR_TENANT_B_JOB){
 const x=(await req(A,'tracking/issue',{job_id:Number(E.LR_TENANT_A_JOB),dest_lat:43,dest_lon:-71},at,201)).data,y=(await req(B,'tracking/issue',{job_id:Number(E.LR_TENANT_B_JOB),dest_lat:43,dest_lon:-71},bt,201)).data;
 await req(A,'tracking/customer',{},x.customer_token);await req(B,'tracking/customer',{},y.customer_token);await req(A,'tracking/customer',{},y.customer_token,404);await req(B,'tracking/customer',{},x.customer_token,404);await req(A,'tracking/cleaner',{event:'start',consent:true},y.cleaner_token,404);await req(B,'tracking/cleaner',{event:'start',consent:true},x.cleaner_token,404);check(true,'tracking capabilities isolated');
}
const aid=E.LR_TENANT_A_ID,bid=E.LR_TENANT_B_ID,al=E.LR_TENANT_A_LICENSE,bl=E.LR_TENANT_B_LICENSE;
const disable=await pcall('modules/event',w({organization_id:aid,module:'finance',expected_version:0,enabled:false}),201);
check(!disable.effective_modules.includes('finance')&&!disable.effective_modules.includes('automation')&&!disable.effective_modules.includes('smart-ai'),'dependency cascade');
await req(A,'admin/finance/report',{from:'2026-01-01',through:'2026-01-02'},at,403);await req(A,'admin/automation/catalog',{},at,403);await req(A,'admin/smart-ai/catalog',{},at,403);await req(B,'admin/automation/catalog',{},bt);await req(B,'admin/smart-ai/catalog',{},bt);
await pcall('modules/event',w({organization_id:aid,module:'finance',expected_version:1,enabled:true}),201);await req(A,'admin/smart-ai/catalog',{},at);
const old=(await pcall('licenses/get',{license_id:al}));await pcall('licenses/event',w({license_id:al,expected_version:old.version,state:'suspended'}),201);
await req(A,'leads',undefined,at,403);await req(A,'auth/login',{email:'owner@example.invalid',password:E.LR_OWNER_PW},'',403);await req(B,'leads',undefined,bt);await req(A,'customer-portal/requests',{after_id:0,limit:25},fa.ct,403);await pcall('licenses/event',w({license_id:al,expected_version:old.version+1,state:'active'}),201);await req(A,'leads',undefined,at);
const trial=await pcall('licenses/get',{license_id:bl});check(trial.kind==='trial','manual trial');
await pcall('licenses/issue',w({organization_id:bid,plan_version_id:trial.plan_version_id,kind:'term',starts_at:utc(Date.parse(trial.starts_at)+1000),ends_at:utc(Date.parse(trial.ends_at)+1000)}),409);
const renewal=await pcall('licenses/issue',w({organization_id:bid,plan_version_id:trial.plan_version_id,kind:'term',starts_at:utc(Date.parse(trial.ends_at)),ends_at:utc(Date.parse(trial.ends_at)+86400000)}),201);check(renewal.id!==trial.id&&(await pcall('organizations/get',{organization_id:bid})).license_id===bl,'future renewal does not alter current term');await pcall('licenses/list',{organization_id:bid});
await pcall('organizations/event',w({organization_id:bid,expected_version:2,state:'suspended'}),201);await req(B,'leads',undefined,bt,403);await req(A,'leads',undefined,at);await pcall('organizations/event',w({organization_id:bid,expected_version:3,state:'active'}),201);await req(B,'leads',undefined,bt);
const invite=async(email)=>(await req(B,'tenant/members/invite',w({email,role:'staff'}),bt,201)).data;
const i1=await invite('member-one@example.invalid'),i2=await invite('member-two@example.invalid');
await req(A,'tenant/members/redeem',w({invitation:i1.invitation,password:'Synthetic-password-1234'}),'',[401,403]);
const results=await Promise.all([i1,i2].map(i=>req(B,'tenant/members/redeem',w({invitation:i.invitation,password:'Synthetic-password-1234'}),'',[201,409])));
check(results.map(x=>x.status).sort().join(',')==='201,409','seat cap one accepted under competing requests');
const k=results.findIndex(x=>x.status===201),win=results[k].data.id,loser=[i1,i2][1-k];
await req(B,'tenant/members/redeem',w({invitation:[i1,i2][k].invitation,password:'Synthetic-password-1234'}),'',[401,403,409]);await req(B,'tenant/members/invite',w({email:'blocked@example.invalid',role:'viewer'}),bt,409);
const mt=await login(B,k===0?'member-one@example.invalid':'member-two@example.invalid','Synthetic-password-1234');await req(B,'tenant/members/list',{},mt,403);await req(B,'tenant/members/deactivate',w({id:win}),bt,201);await req(B,'me',undefined,mt,401);await req(B,'tenant/members/revoke-invite',w({id:loser.id}),bt,201);await req(B,'tenant/members/redeem',w({invitation:loser.invitation,password:'Synthetic-password-1234'}),'',[401,403]);await req(B,'tenant/members/deactivate',w({id:1}),bt,409);check(true,'invite revocation and owner protection');
const times=[];await Promise.all([A,B].map((base,i)=>Promise.all(Array.from({length:10},async()=>{for(let j=0;j<10;j++){const start=performance.now();await req(base,'me',undefined,i?bt:at);times.push(performance.now()-start);}}))));times.sort((a,b)=>a-b);const p95=times[Math.ceil(times.length*.95)-1];check(times.length===200&&p95<=2000,'200 concurrent lightweight authenticated reads p95='+p95.toFixed(1)+'ms');
for(const [base,token] of [[A,at],[B,bt]])await req(base,'auth/logout',{},token);
console.log(n+' tenant isolation assertions passed');
