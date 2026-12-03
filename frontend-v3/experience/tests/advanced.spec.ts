import {test,expect,type Page,type APIRequestContext} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {advancedOperations,advancedOperation,allOperations,resolveOperation} from '../src/workspace/advanced/registry';
import {advancedDefaults,prepareAdvanced,localInstant,decodeAdvanced} from '../src/workspace/advanced/contracts';
import {navigation} from '../src/workspace/navigation';
const E=process.env,A=E.SYNMERON_WORKSPACE_A!,B=E.SYNMERON_WORKSPACE_B!,UA=E.LR_TENANT_A_URL!,UB=E.LR_TENANT_B_URL!,P=E.LR_PLATFORM_URL!,root='/api/v1/';
const owner='owner@example.invalid',pwA=E.LR_OWNER_PW!,pwB=E.LR_TENANT_B_PW!;
const suffix=()=>randomUUID().replaceAll('-','').slice(0,12).toUpperCase();
async function post(request:APIRequestContext,base:string,path:string,data:unknown,token='',code=200){
 const r=await request.post(base+root+path,{headers:{Origin:base,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),path).toBe(code);return r.json();
}
async function get(request:APIRequestContext,base:string,path:string,token='',code=200){
 const r=await request.get(base+root+path,{headers:{...(token?{Authorization:'Bearer '+token}:{})}});expect(r.status(),path).toBe(code);return r.json();
}
const token=async(request:APIRequestContext,base:string,email=owner,pw=base===UA?pwA:pwB)=>(await post(request,base,'auth/login',{email,password:pw})).token as string;
const platform=async(request:APIRequestContext)=>(await post(request,P,'platform/auth/login',{email:'platform@example.invalid',password:E.LR_PLATFORM_PW!})).token as string;
async function using<T>(request:APIRequestContext,fn:(t:string)=>Promise<T>,base=UB){const t=await token(request,base);let value:T;try{value=await fn(t);}catch(primary){try{await post(request,base,'auth/logout',{},t);}catch{console.warn('Fixture logout could not be confirmed after a failed scenario.');}throw primary;}await post(request,base,'auth/logout',{},t);return value;}
const verified=(page:Page)=>page.getByText('Verified session',{exact:true});
const result=(page:Page)=>page.locator('.adv-result').filter({has:page.getByRole('heading',{name:'Advanced API result',exact:true})});
const confirm=(page:Page)=>page.getByLabel('I confirm this administrative operation.');
const submit=(page:Page)=>page.getByRole('button',{name:'Confirm administrative operation',exact:true});
async function signIn(page:Page,base=B,email=owner,pw=base===A?pwA:pwB){
 await page.goto(base);await expect(page.getByRole('button',{name:'Sign in',exact:true})).toBeEnabled();await page.getByLabel('Email',{exact:false}).fill(email);await page.getByLabel('Password',{exact:false}).fill(pw);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(verified(page)).toBeVisible();
}
async function nav(page:Page,name:string){const menu=page.getByRole('button',{name:'Open navigation'});if(await menu.isVisible())await menu.click();await page.getByRole('navigation',{name:'Module navigation'}).getByRole('button',{name,exact:true}).click();await expect(page.getByRole('heading',{name,level:1,exact:true})).toBeVisible();await expect(verified(page)).toBeVisible();}
async function choose(page:Page,id:string,values:Record<string,string>={}){
 const op=advancedOperation(id)!;const module=navigation.find(n=>n.id===op.module)!.name;await nav(page,module);await page.getByRole('button',{name:op.label,exact:true}).click();
 for(const [key,value] of Object.entries(values)){const f=op.fields.find(f=>f.key===key)!;const name=f.label+(f.kind!=='choice'&&!f.nullable&&!f.optional?' *':'');const control=page.getByLabel(name,{exact:true});if(f.kind==='choice')await control.selectOption(value);else await control.fill(value);}
}
function waitResponse(page:Page,id:string){const op=advancedOperation(id)!;return page.waitForResponse(r=>r.request().method()===op.method&&new RegExp('^'+root+op.path.replace('{id}','[1-9][0-9]*')+'$').test(new URL(r.url()).pathname));}
async function review(page:Page){await expect(submit(page)).toBeDisabled();await page.getByRole('button',{name:'Review server preview'}).click();await expect(page.getByTestId('review-evidence')).toBeVisible();}
async function execute(page:Page,id:string,status=200){
 const op=advancedOperation(id)!;if(op.write){await expect(submit(page)).toBeDisabled();await confirm(page).check();}
 const pending=waitResponse(page,id);await (op.write?submit(page):page.getByRole('button',{name:'Load advanced data'})).click();const response=await pending;expect(response.status(),id).toBe(status);
 if(status<300){await expect(result(page)).toBeVisible();await expect(page.locator('.adv-message')).toHaveText(op.write?'Operation confirmed by server.':'Data loaded.');return response.json();}
 await expect(result(page)).toHaveCount(0);await expect(page.locator('.adv-message')).toContainText(status===409?'Conflict':'Request rejected');return null;
}
async function load(page:Page,id:string,values:Record<string,string>={},status=200){await choose(page,id,values);if(advancedOperation(id)?.preview)await review(page);return execute(page,id,status);}
async function noStorage(page:Page){expect(await page.evaluate(async()=>[localStorage.length,sessionStorage.length,document.cookie,(await indexedDB.databases()).length,(await navigator.serviceWorker.getRegistrations()).length])).toEqual([0,0,'',0,0]);}
const profile={label:'Synthetic 11D property',sqft:1200,rooms:[{key:7,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:[],preferences:[]};
const room={id:1,type:'bedroom',size:'M',heavy:false,position:0};
async function lead(request:APIRequestContext,t:string,base=UB,name='Synthetic 11D customer'){
 const l=await post(request,base,'leads',{name,email:'case-'+randomUUID()+'@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},t,201);
 await post(request,base,'admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},t);
 const c=await post(request,base,'admin/leads/'+l.id+'/convert',{expected_status:'contacted'},t,201);return {lead:l.id,client:c.client_id};
}
async function estimate(request:APIRequestContext,t:string,accepted=false,base=UB){
 const l=await lead(request,t,base);const e=await post(request,base,'admin/estimates',{lead_id:l.lead,version:1,rooms:[room],service:'residential',frequency:'onetime',city:'Manchester'},t,201);
 if(accepted){await post(request,base,'admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},t);await post(request,base,'admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},t);}
 return {...l,estimate:e.id};
}
async function job(request:APIRequestContext,t:string,base=UB){const e=await estimate(request,t,true,base);const j=await post(request,base,'admin/jobs',{estimate_id:e.estimate},t,201);return {...e,job:j.id};}
async function team(request:APIRequestContext,t:string,base=UB,name='Synthetic 11D team'){return (await post(request,base,'admin/governance/team',{display_name:name,work_role:'Contractor'},t,201)).id as number;}
async function property(request:APIRequestContext,t:string,client?:number){const l=client===undefined?await lead(request,t):{client};const p=await post(request,UB,'admin/home-dna/create',{client_id:l.client,request_key:randomUUID(),profile},t,201);return {...l,property:p.id};}
const capacity={crew:1,weekdays:[1,2,3,4,5,6,7],work_start:480,work_end:1020,break_start:720,break_end:750,buffer_minutes:15};
async function bookingFixture(request:APIRequestContext,t:string,day:string){
 const f=await property(request,t);const policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;
 expect(policy).toBeTruthy();const input={property_id:f.property,property_revision:1,policy_version:policy.version,service:'residential',frequency:'onetime',city:'Manchester',crew:1,travel_minutes:60,distance_hundredths:4000,extras:{},proposed_cents:null};
 const q=await post(request,UB,'admin/smart-quote/save',{...input,request_key:randomUUID()},t,201);expect(q.result.decision).toBe('eligible_for_review');
 const tid=await team(request,t);await post(request,UB,'admin/smart-booking/save-capacity',{team_id:tid,expected_revision:0,config:capacity},t,201);
 const area=(await post(request,UB,'admin/service-areas/get',{},t)).policy;
 const route={mode:'manual',destination_lat:area.base_lat,destination_lon:area.base_lon,out_minutes:10,in_minutes:10,out_tenths:10,in_tenths:10};
 const payload={quote_id:q.id,start_date:day,start_minute:540,count:1,team_ids:[tid],state:'NH',locality_key:area.base_key,area_revision:area.revision,route,replace_id:null,capacity_revision:1};
 const form={quote_id:String(q.id),start_date:day,team_ids:String(tid),locality_key:String(area.base_key),area_revision:String(area.revision),'route.destination_lat':String(area.base_lat),'route.destination_lon':String(area.base_lon),'route.out_minutes':'10','route.in_minutes':'10','route.out_tenths':'10','route.in_tenths':'10',capacity_revision:'1'};
 const {capacity_revision,...previewInput}=payload;
 const preview=await post(request,UB,'admin/smart-booking/preview',previewInput,t);
 expect(preview.booking_authorized).toBe(false);expect(preview.options).toHaveLength(1);expect(preview.options[0].team_id).toBe(tid);expect(preview.options[0].capacity_revision).toBe(capacity_revision);
 return {payload,form};
}
const schedule=(id:number,day:string)=>({id:String(id),starts_at:day+'T09:00:00-05:00',ends_at:day+'T10:00:00-05:00'});
function nyTime(date:Date){const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(date);const p=(k:string)=>parts.find(x=>x.type===k)!.value;return p('year')+'-'+p('month')+'-'+p('day')+'T'+p('hour')+':'+p('minute')+':'+p('second')+p('timeZoneName').replace('GMT','');}
async function qualityFixture(request:APIRequestContext,t:string,offsetMinutes:number){
 const j=await job(request,t),p=await property(request,t,j.client),tid=await team(request,t);const start=new Date(Date.now()+offsetMinutes*60000),end=new Date(start.getTime()+3600000);
 await post(request,UB,'admin/jobs/'+j.job+'/schedule',{expected_status:'pending',starts_at:nyTime(start),ends_at:nyTime(end),timezone:'America/New_York'},t);
 await post(request,UB,'admin/governance/assignments',{job_id:j.job,team_id:tid,expected_team_id:null},t,201);return {job:j.job,property:p.property,team:tid};
}
// Reuse the explicit disposable tenant-B tracking fixture, not an arbitrary service.
async function currentQualityFixture(request:APIRequestContext,t:string){
 const jid=Number(E.LR_TENANT_B_JOB);expect(Number.isSafeInteger(jid)&&jid>0).toBe(true);
 const j=await get(request,UB,'admin/jobs/'+jid,t);expect(Number(j.id)).toBe(jid);expect(j.status).toBe('scheduled');
 const c=await get(request,UB,'admin/clients/'+j.client_id,t);expect(c.name).toBe('Synthetic tracking tenant');
 expect(j.schedule).toBeTruthy();const start=Date.parse(j.schedule.starts_at),end=Date.parse(j.schedule.ends_at),now=Date.now();
 expect(Number.isFinite(start)&&Number.isFinite(end)&&start<=now+3600000&&end>=now-86400000).toBe(true);
 const matches:{job_id:number|string;team_id:number|string}[]=[];
 for(let offset=0;offset<=1000;offset+=50){
  const page=await get(request,UB,'admin/governance/assignments?limit=50&offset='+offset,t);
  expect(Array.isArray(page.items)).toBe(true);
  matches.push(...page.items.filter((x:{job_id:number|string})=>Number(x.job_id)===jid));
  if(page.items.length<50)break;
  if(offset===1000)throw Error('Disposable fixture assignment scan exceeded bound');
 }
 expect(matches).toHaveLength(1);const tid=Number(matches[0].team_id);expect(Number.isSafeInteger(tid)&&tid>0).toBe(true);
 const member=await get(request,UB,'admin/governance/team/'+tid,t);expect(member.display_name).toBe('Synthetic tracking crew');expect(member.active).toBe(true);
 const prop=await property(request,t,Number(j.client_id));
 return {job:jid,property:prop.property,team:tid};
}
const ev=(id:number,kind:string,item:string|null=null,result:string|null=null,reason:string|null=null)=>({inspection_id:id,request_key:randomUUID(),kind,item_key:item,result,reason,stars:null});
test('01 CRM estimate creation with structured room editor and actual price readback',async({page,request})=>using(request,async t=>{
 const l=await lead(request,t);await signIn(page);await choose(page,'crm.estimate-create',{lead_id:String(l.lead)});await page.getByRole('button',{name:'Add room'}).click();await page.getByLabel('Room 2 type').selectOption('bath');
 const v=await execute(page,'crm.estimate-create',201);const saved=await get(request,UB,'admin/estimates/'+v.id,t);expect(saved.rooms).toHaveLength(2);expect(saved.total_cents).toBe(v.total_cents);
 await page.getByRole('button',{name:'Review estimate status'}).click();await expect(page.getByLabel('Estimate ID')).toHaveValue(String(v.id));await expect(submit(page)).toBeDisabled();
}));
test('02 estimate transition uses current state and real server response',async({page,request})=>using(request,async t=>{const f=await estimate(request,t);await signIn(page);await load(page,'crm.estimate-transition',{id:String(f.estimate)});expect((await get(request,UB,'admin/estimates/'+f.estimate,t)).status).toBe('requested');}));
test('03 create service job only from accepted estimate',async({page,request})=>using(request,async t=>{const f=await estimate(request,t,true);await signIn(page);const v=await load(page,'crm.job-create',{estimate_id:String(f.estimate)},201);expect((await get(request,UB,'admin/jobs/'+v.id,t)).estimate_id).toBe(f.estimate);}));
test('04 actual scheduling and page-limited schedule board',async({page,request})=>using(request,async t=>{const f=await job(request,t);await signIn(page);const s=schedule(f.job,'2090-02-10');await load(page,'crm.schedule',s);expect((await get(request,UB,'admin/jobs/'+f.job,t)).status).toBe('scheduled');await nav(page,'CRM');await page.getByRole('button',{name:'Load schedule'}).click();await expect(page.getByText('Schedule page loaded.',{exact:true})).toBeVisible();}));
test('05 job transition and readback',async({page,request})=>using(request,async t=>{const f=await job(request,t);await signIn(page);await load(page,'crm.job-transition',{id:String(f.job),status:'cancelled'});expect((await get(request,UB,'admin/jobs/'+f.job,t)).status).toBe('cancelled');}));
test('06 audit history owner only and real paged records',async({page,request})=>using(request,async t=>{await signIn(page);const v=await load(page,'crm.audit');const actual=await get(request,UB,'admin/audit?limit=25&offset=0',t);expect(v.items).toEqual(actual.items);await page.getByLabel('Filter loaded records').fill('unmatched-11d');await expect(page.getByText('No matching records.')).toBeVisible();}));
test('07 create Home DNA with real room profile',async({page,request})=>using(request,async t=>{const l=await lead(request,t);await signIn(page);const v=await load(page,'home-dna.create',{client_id:String(l.client),'profile.label':'Synthetic UI property'},201);const p=await post(request,UB,'admin/home-dna/get',{id:v.id},t);expect(p.profile.label).toBe('Synthetic UI property');expect(p.revision).toBe(1);}));
test('08 revise Home DNA retaining room identity and current revision',async({page,request})=>using(request,async t=>{const f=await property(request,t);await signIn(page);await choose(page,'home-dna.revise',{id:String(f.property)});await page.getByRole('button',{name:'Load current property'}).click();await expect(page.getByLabel('Property label')).toHaveValue(profile.label);await page.getByLabel('Property label').fill('Revised synthetic property');await execute(page,'home-dna.revise');const p=await post(request,UB,'admin/home-dna/get',{id:f.property},t);expect(p.revision).toBe(2);expect(p.profile.rooms[0].key).toBe(7);}));
test('09 quote reviewed before save with actual policy revision',async({page,request})=>using(request,async t=>{const f=await property(request,t);const policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;await signIn(page);await choose(page,'quote.save',{property_id:String(f.property),property_revision:'1',policy_version:String(policy.version)});await review(page);await page.getByLabel('Crew size *',{exact:true}).fill('2');await expect(confirm(page)).toBeDisabled();await page.getByLabel('Crew size *',{exact:true}).fill('1');await review(page);const q=await execute(page,'quote.save',201);const saved=await post(request,UB,'admin/smart-quote/get',{id:q.id},t);expect(saved.result.booking_authorized).toBe(false);expect(saved.property_id).toBe(f.property);}));
test('10 save versioned team capacity',async({page,request})=>using(request,async t=>{const tid=await team(request,t);await signIn(page);const v=await load(page,'booking.capacity-save',{team_id:String(tid)},201);expect(v.revision).toBe(1);expect((await post(request,UB,'admin/smart-booking/capacity',{team_id:tid},t)).capacity.revision).toBe(1);}));
test('11 save reviewed eligible booking proposal, not booking authorization',async({page,request})=>using(request,async t=>{const f=await bookingFixture(request,t,'2090-03-11');await signIn(page);const v=await load(page,'booking.save',f.form,201);expect(v.status).toBe('proposed');const saved=await post(request,UB,'admin/smart-booking/get',{id:v.id},t);expect(saved.status).toBe('proposed');expect(saved.snapshot.booking_authorized).toBe(false);}));
test('12 cancel existing proposal with explicit confirmation',async({page,request})=>using(request,async t=>{const f=await bookingFixture(request,t,'2090-03-12');const v=await post(request,UB,'admin/smart-booking/save',{...f.payload,request_key:randomUUID()},t,201);await signIn(page);await load(page,'booking.cancel',{id:String(v.id)});expect((await post(request,UB,'admin/smart-booking/get',{id:v.id},t)).status).toBe('cancelled');}));
test('13 read real team member details',async({page,request})=>using(request,async t=>{const tid=await team(request,t);await signIn(page);const v=await load(page,'governance.team-get',{id:String(tid)});expect(v.display_name).toBe('Synthetic 11D team');expect(v.active).toBe(true);}));
test('14 update team with expected active state',async({page,request})=>using(request,async t=>{const tid=await team(request,t);await signIn(page);await load(page,'governance.team-update',{id:String(tid),display_name:'Synthetic updated team',active:'false'});const v=await get(request,UB,'admin/governance/team/'+tid,t);expect(v.active).toBe(false);expect(v.display_name).toBe('Synthetic updated team');}));
test('15 assign job and verify directory record',async({page,request})=>using(request,async t=>{const j=await job(request,t),tid=await team(request,t);await signIn(page);const v=await load(page,'governance.assign',{job_id:String(j.job),team_id:String(tid)},201);expect(v.job_id).toBe(j.job);expect(v.team_id).toBe(tid);}));
test('16 create real inspection from assigned scheduled service',async({page,request})=>using(request,async t=>{const f=await qualityFixture(request,t,5*24*60);await signIn(page);const v=await load(page,'quality.create',{job_id:String(f.job),property_id:String(f.property)},201);const i=await post(request,UB,'admin/quality/get',{inspection_id:v.id},t);expect(i.phase).toBe('open');expect(i.property_id).toBe(f.property);}));
test('17 assess, verify professional claimed correction, finalize real inspection',async({page,request})=>using(request,async t=>{const f=await currentQualityFixture(request,t);const i=await post(request,UB,'admin/quality/create',{job_id:f.job,property_id:f.property,request_key:randomUUID()},t,201);
 await signIn(page);await load(page,'quality.event',{inspection_id:String(i.id),result:'fail',reason:'dust'},201);
 // Disposable fixture uses already homologated professional API directly; never exposed by advanced UI.
 const account=await post(request,UB,'admin/professional-portal/issue',{team_id:f.team},t,201);
 const pro=(await post(request,UB,'professional-portal/login',{credential:account.credential})).token;
 try{const assessed=await post(request,UB,'admin/quality/get',{inspection_id:i.id},t);expect(assessed.items.find((x:{key:string})=>x.key==='safety').correction.status).toBe('open');
 await post(request,UB,'professional-portal/quality/event',ev(i.id,'claim','safety'),pro,201);
 const claimed=await post(request,UB,'admin/quality/get',{inspection_id:i.id},t);expect(claimed.items.find((x:{key:string})=>x.key==='safety').correction.status).toBe('claimed');
 await load(page,'quality.event',{inspection_id:String(i.id),kind:'verify'},201);
 const detail=await post(request,UB,'admin/quality/get',{inspection_id:i.id},t);
 expect(detail.items.find((x:{key:string})=>x.key==='safety').correction.status).toBe('resolved');
 for(const item of detail.items.filter((x:{key:string})=>x.key!=='safety'))await post(request,UB,'admin/quality/event',ev(i.id,'assess',item.key,'pass'),t,201);
 await load(page,'quality.event',{inspection_id:String(i.id),kind:'finalize'},201);
 expect((await post(request,UB,'admin/quality/get',{inspection_id:i.id},t)).phase).toBe('finalized');
 }finally{await post(request,UB,'professional-portal/logout',{},pro);await post(request,UB,'admin/professional-portal/revoke',{account_id:account.account_id},t);}
}));
test('18 register inventory product master data only',async({page,request})=>using(request,async t=>{await signIn(page);const sku='SKU-'+suffix();const v=await load(page,'inventory.product',{sku,label:'Synthetic product'},201);expect(v.id).toBeGreaterThan(0);}));
test('19 register central storage location',async({page})=>{await signIn(page);const v=await load(page,'inventory.location',{label:'Synthetic location '+suffix()},201);expect(v.id).toBeGreaterThan(0);});
test('20 register supplier',async({page})=>{await signIn(page);const v=await load(page,'inventory.supplier',{code:'SYN-'+suffix(),label:'Synthetic supplier'},201);expect(v.id).toBeGreaterThan(0);});
test('21 actual tenant A/B record and token isolation',async({context,request})=>{
 const at=await token(request,UA),bt=await token(request,UB);try{const aid=await team(request,at,UA,'Synthetic A only'),bid=await team(request,bt,UB,'Synthetic B only');const pa=await context.newPage(),pb=await context.newPage();await signIn(pa,A);await signIn(pb,B);await pb.bringToFront();await load(pb,'governance.team-get',{id:String(bid)});await pa.bringToFront();const a=await load(pa,'governance.team-get',{id:String(aid)});expect(a.display_name).toBe('Synthetic A only');await expect(pa.locator('body')).not.toContainText('Synthetic B only');await get(request,B,'admin/governance/team/'+bid,at,401);await get(request,A,'admin/governance/team/'+aid,bt,401);await noStorage(pa);await noStorage(pb);}finally{await post(request,UA,'auth/logout',{},at);await post(request,UB,'auth/logout',{},bt);}
});
test('22 staff and viewer RBAC, server denies prohibited writes',async({page,request})=>{
 for(const [email,pw,role] of [['staff@example.invalid',E.LR_STAFF_PW!,'staff'],['viewer@example.invalid',E.LR_VIEWER_PW!,'viewer']]){
 await signIn(page,A,email,pw);await nav(page,'CRM');await expect(page.getByRole('button',{name:'Create service estimate',exact:true})).toHaveCount(role==='staff'?1:0);
 await nav(page,'Governance');await expect(page.getByRole('button',{name:'Update team member',exact:true})).toHaveCount(0);
 const t=await token(request,UA,email,pw);try{await post(request,A,'admin/governance/team/1/update',{expected_active:true,active:true,display_name:'Denied',work_role:'Contractor'},t,403);if(role==='viewer')await post(request,A,'admin/jobs',{estimate_id:1},t,403);}finally{await post(request,UA,'auth/logout',{},t);}
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.getByRole('button',{name:'Sign in'})).toBeEnabled();}
});
test('23 revoked module hides actions, restores policy in disposable lab',async({page,request})=>{
 const pt=await platform(request);const org=E.LR_TENANT_A_ID!;let changed=false;await signIn(page,A);await choose(page,'inventory.product',{sku:'DENIED-'+suffix(),label:'Denied fixture'});
 try{await post(request,P,'platform/modules/event',{organization_id:org,module:'inventory',expected_version:0,enabled:false,confirmed:true,request_key:randomUUID()},pt,201);changed=true;await confirm(page).check();await submit(page).click();await expect(page.locator('.ws-message[role=status]')).toContainText('Access changed');await expect(result(page)).toHaveCount(0);}
 finally{if(changed)await post(request,P,'platform/modules/event',{organization_id:org,module:'inventory',expected_version:1,enabled:true,confirmed:true,request_key:randomUUID()},pt,201);await post(request,P,'platform/auth/logout',{},pt);}
});
test('24 revoked session clears advanced data before dispatch',async({page,request})=>{
 const outgoing=page.waitForRequest(r=>r.url()===B+root+'admin/overview');await signIn(page);const captured=(await (await outgoing).allHeaders()).authorization.slice(7);await choose(page,'inventory.supplier',{code:'SYN-'+suffix(),label:'Revoked fixture'});await post(request,UB,'auth/logout',{},captured);
 await confirm(page).check();await submit(page).click();await expect(page.locator('.ws-message[role=status]')).toContainText('Session expired or revoked');await expect(result(page)).toHaveCount(0);
});
test('25 duplicate clicks cause one actual dispatch',async({page})=>{
 await signIn(page);await choose(page,'inventory.supplier',{code:'SYN-'+suffix(),label:'Single dispatch'});await confirm(page).check();let count=0;page.on('request',r=>{if(r.url()===B+root+'admin/inventory/supplier'&&r.method()==='POST')count++;});
 const response=waitResponse(page,'inventory.supplier');await submit(page).evaluate(b=>{(b as HTMLButtonElement).click();(b as HTMLButtonElement).click();});expect((await response).status()).toBe(201);await expect(result(page)).toBeVisible();expect(count).toBe(1);
});
test('26 stale state and property revision conflict, no replay',async({page,request})=>using(request,async t=>{const f=await estimate(request,t);await post(request,UB,'admin/estimates/'+f.estimate+'/transition',{expected_status:'draft',status:'requested'},t);await signIn(page);await load(page,'crm.estimate-transition',{id:String(f.estimate)},409);const p=await property(request,t);await choose(page,'home-dna.revise',{id:String(p.property)});await page.getByRole('button',{name:'Load current property'}).click();await expect(page.getByLabel('Property label')).toHaveValue(profile.label);await page.getByLabel('Property label').fill('Stale edit');await post(request,UB,'admin/home-dna/revise',{id:p.property,expected_revision:1,profile},t);await execute(page,'home-dna.revise',409);expect((await post(request,UB,'admin/home-dna/get',{id:p.property},t)).revision).toBe(2);}));
test('27 DST invalid offset and actual overlap rejection',async({page,request})=>using(request,async t=>{expect(()=>localInstant('2090-03-12T02:30:00-05:00')).toThrow();const a=await job(request,t),b=await job(request,t);const s=schedule(a.job,'2090-02-20');await post(request,UB,'admin/jobs/'+a.job+'/schedule',{expected_status:'pending',starts_at:s.starts_at,ends_at:s.ends_at,timezone:'America/New_York'},t);await signIn(page);await load(page,'crm.schedule',schedule(b.job,'2090-02-20'),409);}));
test('28 ambiguous write no automatic replay, private view cleared',async({page})=>{await signIn(page);await choose(page,'inventory.supplier',{code:'SYN-'+suffix(),label:'Ambiguous fixture'});await confirm(page).check();let attempts=0;await page.route(B+root+'admin/inventory/supplier',route=>{attempts++;return route.abort();});await submit(page).click();await expect(page.locator('.ws-message[role=status]')).toContainText('Write outcome may be unknown');expect(attempts).toBe(1);await expect(result(page)).toHaveCount(0);});
test('29 controlled malformed response and offline clear memory',async({page,context,request})=>using(request,async t=>{const tid=await team(request,t);await signIn(page);await load(page,'governance.team-get',{id:String(tid)});await context.setOffline(true);await expect(page.locator('.ws-message[role=status]')).toContainText('Offline');await expect(result(page)).toHaveCount(0);await context.setOffline(false);await signIn(page);await choose(page,'governance.team-get',{id:String(tid)});await page.route(B+root+'admin/governance/team/'+tid,route=>route.fulfill({status:200,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:'{"id":null,"active":true}'}));await page.getByRole('button',{name:'Load advanced data'}).click();await expect(page.locator('.ws-message[role=status]')).toContainText('No private data retained');await expect(result(page)).toHaveCount(0);await noStorage(page);}));
test('30 gateway allowlist, origin, quality event and no extra writes',async({request})=>using(request,async t=>{
 for(const path of ['admin/finance/settle','admin/inventory/move','admin/home-dna/access','admin/professional-portal/issue','platform/me','admin/quality/evidence'])expect((await request.post(B+root+path,{headers:{Origin:B,Authorization:'Bearer '+t},data:{}})).status()).toBe(404);
 await post(request,B,'admin/quality/event',ev(1,'publish'),t,403);
 expect((await request.post(B+root+'admin/inventory/supplier',{headers:{Origin:A,Authorization:'Bearer '+t},data:{}})).status()).toBe(403);
 expect((await request.get(B+root+'admin/audit?limit=1&offset=0&tenant=other',{headers:{Authorization:'Bearer '+t}})).status()).toBe(404);
}));
test('31 responsive four widths, keyboard and two themes',async({page})=>{
 await signIn(page);await choose(page,'home-dna.create',{client_id:'1','profile.label':'Synthetic responsive'});
 for(const w of [1280,768,390,320]){await page.setViewportSize({width:w,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
 await page.getByRole('button',{name:'Switch to light theme'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','light');await page.getByRole('button',{name:'Switch to dark theme'}).click();
 if(w<=860){await page.getByRole('button',{name:'Open navigation'}).click();await page.keyboard.press('Escape');await expect(page.getByRole('button',{name:'Open navigation'})).toBeFocused();}}
 await noStorage(page);
});
test('32 registry integrity, bounded transport, command search and measured lab baseline',async({page,request})=>using(request,async t=>{
 expect(advancedOperations).toHaveLength(20);expect(allOperations).toHaveLength(89);expect(allOperations.filter(o=>o.write)).toHaveLength(22);expect(new Set(allOperations.map(o=>o.id)).size).toBe(89);
 expect(()=>resolveOperation('inventory.supplier',false)).toThrow();const op=advancedOperation('home-dna.create')!;expect(()=>prepareAdvanced(op,{...advancedDefaults(op),client_id:'1','profile.label':'Synthetic',rooms:'[]'})).toThrow();
 const estimateOp=advancedOperation('crm.estimate-create')!;
 const estimateBody=prepareAdvanced(estimateOp,{...advancedDefaults(estimateOp),lead_id:'1'}).body;
 expect(estimateBody?.rooms).toEqual([{id:1,type:'bedroom',size:'M',heavy:false,position:0}]);
 const propertyBody=prepareAdvanced(op,{...advancedDefaults(op),client_id:'1','profile.label':'Synthetic'}).body;
 expect(propertyBody?.profile).toEqual({label:'Synthetic',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',heavy:false,sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false}],pets:[],restrictions:[],preferences:[]});expect(()=>decodeAdvanced(advancedOperation('crm.schedule')!,{id:1,status:'scheduled',schedule_id:0})).toThrow();
 await signIn(page);await page.getByLabel('Search authorized actions').fill('Audit history');await page.getByRole('button',{name:'CRM · Audit history'}).click();await expect(page.getByRole('heading',{name:'Audit history',exact:true})).toBeVisible();
 const durations:number[]=[];for(let i=0;i<20;i++){const start=performance.now();await get(request,B,'admin/audit?limit=1&offset=0',t);durations.push(performance.now()-start);}durations.sort((a,b)=>a-b);const p=(n:number)=>Math.round(durations[Math.ceil(n*durations.length)-1]);console.log('11D disposable audit read baseline: n=20 p50_ms='+p(.5)+' p95_ms='+p(.95)+' p99_ms='+p(.99)+' error_rate=0');expect(p(.99)).toBeLessThan(14000);
 const html=await request.get(B);expect(html.headers()['cache-control']).toBe('no-store');expect(html.headers()['content-security-policy']).toContain("frame-ancestors 'none'");await noStorage(page);
}));
