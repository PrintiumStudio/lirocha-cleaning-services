import {test,expect,type Page,type APIRequestContext} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {advancedOperations,advancedOperation,allOperations,resolveOperation} from '../src/workspace/advanced/registry';
import {advancedDefaults,prepareAdvanced,localInstant,decodeAdvanced} from '../src/workspace/advanced/contracts';
import {navigation} from '../src/workspace/navigation';
import {operation,operations} from '../src/workspace/operations/registry';
import {decodeOperation,prepare,defaults} from '../src/workspace/operations/schemas';
import {specs,specFor,authRoutes,writeIds} from '../src/platform/registry';
import {decode,obj,rows,str,num,strings,type Data} from '../src/platform/contracts';
// 11F-specific profile regression: approved prior real-fixture assertions are reused against the new origins, plus dedicated unified UI cases.
 test.describe('Unified company catalog and advanced profile',()=>{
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
 // Run 47566034324: the tenant scheduler excludes overlaps globally, even for distinct teams.
 // Read its real schedule before allocating a disposable fixture, never retry an uncertain write.
 const occupied:{start:number;end:number}[]=[];
 for(let offset=0;offset<=1000;offset+=50){
  const batch=await get(request,UB,'admin/schedules?limit=50&offset='+offset,t);expect(Array.isArray(batch.items)).toBe(true);
  for(const item of batch.items){const start=Date.parse(item.starts_at),end=Date.parse(item.ends_at);expect(Number.isFinite(start)&&Number.isFinite(end)&&end>start).toBe(true);occupied.push({start,end});}
  if(batch.items.length<50)break;
  if(offset===1000)throw Error('Disposable schedule scan exceeded bound');
 }
 const now=Math.floor(Date.now()/60000)*60000;
 // Past candidates remain inside the professional event window (end + 24h); future candidates are separate from 11D fixtures.
 const candidates=offsetMinutes<0?Array.from({length:10},(_,i)=>now-(12+i)*3600000):Array.from({length:12},(_,i)=>now+offsetMinutes*60000+i*12*3600000);
 const slot=candidates.find(s=>occupied.every(x=>s+3600000<=x.start||s>=x.end));
 if(slot===undefined)throw Error('No unoccupied disposable inspection slot within bounded window');
 const start=new Date(slot),end=new Date(slot+3600000);
 const j=await job(request,t),p=await property(request,t,j.client),tid=await team(request,t);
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

test('11F company responsive themes and keyboard navigation',async({page})=>{await signIn(page);for(const width of [320,768,1024,1440]){await page.setViewportSize({width,height:900});for(const theme of ['light','dark']){if(await page.locator('html').getAttribute('data-theme')!==theme)await page.getByRole('button',{name:'Switch to '+theme+' theme'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme',theme);await expect(page.getByRole('region',{name:'Unified company administration'})).toBeVisible();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);}}await page.getByRole('button',{name:'Switch to light theme'}).focus();await page.keyboard.press('Tab');await expect(page.getByRole('button',{name:'Sign out'})).toBeFocused();await noStorage(page);});

test('11F company entry and verified overview',async({page})=>{await signIn(page);await expect(page.getByRole('heading',{name:'Unified Workspace',level:1})).toBeVisible();await expect(page.getByRole('region',{name:'Unified company administration'})).toBeVisible();await expect(page.getByText('Verified company access',{exact:true})).toBeVisible();await expect(page.getByText('Administrative seat limit',{exact:true})).toBeVisible();await noStorage(page);});
test('11F owner catalog includes actual authorized actions and confirmation labels',async({page})=>{await signIn(page);await page.getByLabel('Search unified actions').fill('Create service estimate');await expect(page.getByRole('button',{name:'CRM · Create service estimate · Confirm',exact:true})).toBeVisible();await page.getByRole('button',{name:'CRM · Create service estimate · Confirm',exact:true}).click();await expect(submit(page)).toBeDisabled();});
test('11F staff catalog is role filtered',async({page})=>{await signIn(page,A,'staff@example.invalid',E.LR_STAFF_PW!);await page.getByLabel('Search unified actions').fill('Update team member');await expect(page.getByText('0 matching actions',{exact:true})).toBeVisible();await page.getByLabel('Search unified actions').fill('Create service estimate');await expect(page.getByRole('button',{name:'CRM · Create service estimate · Confirm',exact:true})).toBeVisible();});
test('11F viewer catalog contains no write actions',async({page})=>{await signIn(page,A,'viewer@example.invalid',E.LR_VIEWER_PW!);await page.getByLabel('Action type').selectOption('write');await expect(page.getByText('0 matching actions',{exact:true})).toBeVisible();});
test('11F local catalog search does not send record requests',async({page})=>{await signIn(page);let count=0;page.on('request',r=>{if(new URL(r.url()).pathname.startsWith(root)&&!['GET','HEAD'].includes(r.method()))count++;});await page.getByLabel('Search unified actions').fill('no such synthetic action');await expect(page.getByText('0 matching actions',{exact:true})).toBeVisible();expect(count).toBe(0);});
test('11F customer and professional portal boundaries',async({page})=>{await signIn(page);for(const name of ['Customer Portal','Professional Portal']){await nav(page,name);await expect(page.getByLabel('Operation',{exact:true})).toHaveCount(0);}await noStorage(page);});

test('04 actual scheduling and page-limited schedule board',async({page,request})=>using(request,async t=>{const f=await job(request,t);await signIn(page);const s=schedule(f.job,'2090-02-17');await load(page,'crm.schedule',s);expect((await get(request,UB,'admin/jobs/'+f.job,t)).status).toBe('scheduled');await nav(page,'CRM');await page.getByRole('button',{name:'Load schedule'}).click();await expect(page.getByText('Schedule page loaded.',{exact:true})).toBeVisible();}));

test('07 create Home DNA with real room profile',async({page,request})=>using(request,async t=>{const l=await lead(request,t);await signIn(page);const v=await load(page,'home-dna.create',{client_id:String(l.client),'profile.label':'Synthetic UI property'},201);const p=await post(request,UB,'admin/home-dna/get',{id:v.id},t);expect(p.profile.label).toBe('Synthetic UI property');expect(p.revision).toBe(1);}));

test('09 quote reviewed before save with actual policy revision',async({page,request})=>using(request,async t=>{const f=await property(request,t);const policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;await signIn(page);await choose(page,'quote.save',{property_id:String(f.property),property_revision:'1',policy_version:String(policy.version)});await review(page);await page.getByLabel('Crew size *',{exact:true}).fill('2');await expect(confirm(page)).toBeDisabled();await page.getByLabel('Crew size *',{exact:true}).fill('1');await review(page);const q=await execute(page,'quote.save',201);const saved=await post(request,UB,'admin/smart-quote/get',{id:q.id},t);expect(saved.result.booking_authorized).toBe(false);expect(saved.property_id).toBe(f.property);}));

test('11 save reviewed eligible booking proposal, not booking authorization',async({page,request})=>using(request,async t=>{const f=await bookingFixture(request,t,'2090-03-18');await signIn(page);const v=await load(page,'booking.save',f.form,201);expect(v.status).toBe('proposed');const saved=await post(request,UB,'admin/smart-booking/get',{id:v.id},t);expect(saved.status).toBe('proposed');expect(saved.snapshot.booking_authorized).toBe(false);}));

test('15 assign job and verify directory record',async({page,request})=>using(request,async t=>{const j=await job(request,t),tid=await team(request,t);await signIn(page);const v=await load(page,'governance.assign',{job_id:String(j.job),team_id:String(tid)},201);expect(v.job_id).toBe(j.job);expect(v.team_id).toBe(tid);}));

test('21 actual tenant A/B record and token isolation',async({context,request})=>{
 const at=await token(request,UA),bt=await token(request,UB);try{const aid=await team(request,at,UA,'Synthetic A only'),bid=await team(request,bt,UB,'Synthetic B only');const pa=await context.newPage(),pb=await context.newPage();await signIn(pa,A);await signIn(pb,B);await pb.bringToFront();await load(pb,'governance.team-get',{id:String(bid)});await pa.bringToFront();const a=await load(pa,'governance.team-get',{id:String(aid)});expect(a.display_name).toBe('Synthetic A only');await expect(pa.locator('body')).not.toContainText('Synthetic B only');await get(request,B,'admin/governance/team/'+bid,at,401);await get(request,A,'admin/governance/team/'+aid,bt,401);await noStorage(pa);await noStorage(pb);}finally{await post(request,UA,'auth/logout',{},at);await post(request,UB,'auth/logout',{},bt);}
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

test('29 controlled malformed response and offline clear memory',async({page,context,request})=>using(request,async t=>{const tid=await team(request,t);await signIn(page);await load(page,'governance.team-get',{id:String(tid)});await context.setOffline(true);await expect(page.locator('.ws-message[role=status]')).toContainText('Offline');await expect(result(page)).toHaveCount(0);await context.setOffline(false);await signIn(page);await choose(page,'governance.team-get',{id:String(tid)});await page.route(B+root+'admin/governance/team/'+tid,route=>route.fulfill({status:200,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:'{"id":null,"active":true}'}));await page.getByRole('button',{name:'Load advanced data'}).click();await expect(page.locator('.ws-message[role=status]')).toContainText('No private data retained');await expect(result(page)).toHaveCount(0);await noStorage(page);}));

test('30 gateway allowlist, origin, quality event and no extra writes',async({request})=>using(request,async t=>{
 for(const path of ['admin/finance/settle','admin/inventory/move','admin/home-dna/access','admin/professional-portal/issue','platform/me','admin/quality/evidence'])expect((await request.post(B+root+path,{headers:{Origin:B,Authorization:'Bearer '+t},data:{}})).status()).toBe(404);
 await post(request,B,'admin/quality/event',ev(1,'publish'),t,403);
 expect((await request.post(B+root+'admin/inventory/supplier',{headers:{Origin:A,Authorization:'Bearer '+t},data:{}})).status()).toBe(403);
 expect((await request.get(B+root+'admin/audit?limit=1&offset=0&tenant=other',{headers:{Authorization:'Bearer '+t}})).status()).toBe(404);
}));

test('32 registry integrity, bounded transport, command search and measured lab baseline',async({page,request})=>using(request,async t=>{
 expect(advancedOperations).toHaveLength(20);expect(allOperations).toHaveLength(89);expect(allOperations.filter(o=>o.write)).toHaveLength(22);expect(new Set(allOperations.map(o=>o.id)).size).toBe(89);
 expect(()=>resolveOperation('inventory.supplier',false)).toThrow();const op=advancedOperation('home-dna.create')!;expect(()=>prepareAdvanced(op,{...advancedDefaults(op),client_id:'1','profile.label':'Synthetic',rooms:'[]'})).toThrow();
 const estimateOp=advancedOperation('crm.estimate-create')!;
 const estimateBody=prepareAdvanced(estimateOp,{...advancedDefaults(estimateOp),lead_id:'1'}).body;
 expect(estimateBody?.rooms).toEqual([{id:1,type:'bedroom',size:'M',heavy:false,position:0}]);
 const propertyBody=prepareAdvanced(op,{...advancedDefaults(op),client_id:'1','profile.label':'Synthetic'}).body;
 expect(propertyBody?.profile).toEqual({label:'Synthetic',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',heavy:false,sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false}],pets:[],restrictions:[],preferences:[]});expect(()=>decodeAdvanced(advancedOperation('crm.schedule')!,{id:1,status:'scheduled',schedule_id:0})).toThrow();
 await signIn(page);await page.getByLabel('Search unified actions').fill('Audit history');await page.getByRole('button',{name:'CRM · Audit history · Read / preview'}).click();await expect(page.getByRole('heading',{name:'Audit history',exact:true})).toBeVisible();
 const durations:number[]=[];for(let i=0;i<20;i++){const start=performance.now();await get(request,B,'admin/audit?limit=1&offset=0',t);durations.push(performance.now()-start);}durations.sort((a,b)=>a-b);const p=(n:number)=>Math.round(durations[Math.ceil(n*durations.length)-1]);console.log('11F disposable audit read baseline: n=20 p50_ms='+p(.5)+' p95_ms='+p(.95)+' p99_ms='+p(.99)+' error_rate=0');expect(p(.99)).toBeLessThan(14000);
 const html=await request.get(B);expect(html.headers()['cache-control']).toBe('no-store');expect(html.headers()['content-security-policy']).toContain("frame-ancestors 'none'");await noStorage(page);
}));


test('11F confirmed property to quote to booking handoff preserves identifiers and requires new intent',async({page,request})=>using(request,async t=>{
 const l=await lead(request,t);const policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;
 await signIn(page);const propertyRecord=await load(page,'home-dna.create',{client_id:String(l.client),'profile.label':'Synthetic 11F journey'},201);
 await page.getByRole('button',{name:'Prepare quote',exact:true}).click();
 await expect(page.getByRole('heading',{name:'Smart Quote',level:1,exact:true})).toBeVisible();
 await expect(page.getByLabel('Property ID *',{exact:true})).toHaveValue(String(propertyRecord.id));
 await expect(page.getByLabel('Property revision *',{exact:true})).toHaveValue(String(propertyRecord.revision));
 await page.getByLabel('Policy version *',{exact:true}).fill(String(policy.version));
 await review(page);const q=await execute(page,'quote.save',201);
 expect(q.result.booking_authorized).toBe(false);
 await page.getByRole('button',{name:'Prepare booking proposal',exact:true}).click();
 await expect(page.getByLabel('Quote ID *',{exact:true})).toHaveValue(String(q.id));
 await expect(submit(page)).toBeDisabled();
 expect((await post(request,UB,'admin/smart-quote/get',{id:q.id},t)).property_id).toBe(propertyRecord.id);
}));
test('11F active company license suspension blocks the prepared write and leaves B active',async({page,request})=>{
 const pt=await platform(request),license=E.LR_TENANT_A_LICENSE!;
 const state=()=>post(request,P,'platform/licenses/get',{license_id:license},pt);
 try{
  const before=await state();expect(before.state).toBe('active');
  await signIn(page,A);await choose(page,'inventory.product',{sku:'DENIED-'+suffix(),label:'Synthetic suspended company'});
  let attempts=0;page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname===root+'admin/inventory/product')attempts++;});
  await post(request,P,'platform/licenses/event',{license_id:license,expected_version:before.version,state:'suspended',confirmed:true,request_key:randomUUID()},pt,201);
  await confirm(page).check();await submit(page).click();
  await expect(page.locator('.ws-message[role=status]')).toContainText('Access changed');await expect(result(page)).toHaveCount(0);expect(attempts).toBe(0);
  expect((await get(request,UB,'tenant/context')).active).toBe(true);
 }finally{const now=await state();if(now.state==='suspended')await post(request,P,'platform/licenses/event',{license_id:license,expected_version:now.version,state:'active',confirmed:true,request_key:randomUUID()},pt,201);await post(request,P,'platform/auth/logout',{},pt);}
});

test('16 create real inspection from assigned scheduled service',async({page,request})=>using(request,async t=>{const f=await qualityFixture(request,t,7*24*60);await signIn(page);const v=await load(page,'quality.create',{job_id:String(f.job),property_id:String(f.property)},201);const i=await post(request,UB,'admin/quality/get',{inspection_id:v.id},t);expect(i.phase).toBe('open');expect(i.property_id).toBe(f.property);}));
test('22 staff and viewer RBAC, server denies prohibited writes',async({page,request})=>{
 for(const [email,pw,role] of [['staff@example.invalid',E.LR_STAFF_PW!,'staff'],['viewer@example.invalid',E.LR_VIEWER_PW!,'viewer']]){
 await signIn(page,A,email,pw);await nav(page,'CRM');await expect(page.getByRole('button',{name:'Create service estimate',exact:true})).toHaveCount(role==='staff'?1:0);
 await nav(page,'Governance');await expect(page.getByRole('button',{name:'Update team member',exact:true})).toHaveCount(0);
 const t=await token(request,UA,email,pw);try{await post(request,A,'admin/governance/team/1/update',{expected_active:true,active:true,display_name:'Denied',work_role:'Contractor'},t,403);if(role==='viewer')await post(request,A,'admin/jobs',{estimate_id:1},t,403);}finally{await post(request,UA,'auth/logout',{},t);}
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.getByRole('button',{name:'Sign in'})).toBeEnabled();}
});

test('28 ambiguous write no automatic replay, private view cleared',async({page})=>{await signIn(page);await choose(page,'inventory.supplier',{code:'SYN-'+suffix(),label:'Ambiguous fixture'});await confirm(page).check();let attempts=0;await page.route(B+root+'admin/inventory/supplier',route=>{attempts++;return route.abort();});await submit(page).click();await expect(page.locator('.ws-message[role=status]')).toContainText('Write outcome may be unknown');expect(attempts).toBe(1);await expect(result(page)).toHaveCount(0);});

test('11F CRM catalog to contact to conversion to property: explicit confirmation at every handoff',async({page,request})=>using(request,async t=>{
 await signIn(page);await page.getByLabel('Search unified actions').fill('Create lead');
 await page.getByRole('button',{name:'CRM · Create lead · Confirm',exact:true}).click();
 await page.getByLabel('Customer name',{exact:false}).fill('Synthetic CRM journey '+suffix());
 await page.getByLabel('Email',{exact:false}).fill('journey-'+randomUUID()+'@example.invalid');
 await page.getByLabel('Phone',{exact:false}).fill('5550100');
 async function confirmedLegacy(id:string,status:number){
  const op=operation(id);await expect(submit(page)).toBeDisabled();await confirm(page).check();
  const pending=page.waitForResponse(r=>r.request().method()===op.method&&new RegExp('^'+root+op.path.replace('{id}','[1-9][0-9]*')+'$').test(new URL(r.url()).pathname));
  await submit(page).click();const response=await pending;expect(response.status()).toBe(status);
  await expect(result(page)).toBeVisible();await expect(page.locator('.adv-message')).toHaveText('Operation confirmed by server.');return response.json();
 }
 const l=await confirmedLegacy('crm.create',201);
 await page.getByRole('button',{name:'Prepare lead contact',exact:true}).click();await expect(page.getByLabel('Lead ID *',{exact:true})).toHaveValue(String(l.id));
 const contacted=await confirmedLegacy('crm.transition',200);expect(contacted.status).toBe('contacted');
 await page.getByRole('button',{name:'Prepare client conversion',exact:true}).click();await expect(page.getByLabel('Lead ID *',{exact:true})).toHaveValue(String(l.id));
 const client=await confirmedLegacy('crm.convert',201);expect(client.status).toBe('converted');
 await page.getByRole('button',{name:'Prepare property profile',exact:true}).click();await expect(page.getByRole('heading',{name:'Home DNA',level:1,exact:true})).toBeVisible();
 await expect(page.getByLabel('Client ID *',{exact:true})).toHaveValue(String(client.client_id));await expect(submit(page)).toBeDisabled();
 await page.getByLabel('Property label *',{exact:true}).fill('Synthetic CRM property');
 const p=await execute(page,'home-dna.create',201);expect((await post(request,UB,'admin/home-dna/get',{id:p.id},t)).client_id).toBe(client.client_id);
}));
test('11F controlled role-downgrade response prevents prepared write before dispatch',async({page})=>{
 await signIn(page);await choose(page,'inventory.product',{sku:'DENIED-'+suffix(),label:'Synthetic changed role'});
 let writes=0,changed=0;page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname===root+'admin/inventory/product')writes++;});
 await page.route(B+root+'me',async route=>{const response=await route.fetch();expect(response.status()).toBe(200);const body=await response.json();expect(body.role).toBe('owner');changed++;await route.fulfill({response,json:{...body,role:'viewer'}});});
 await confirm(page).check();await submit(page).click();await expect(page.locator('.ws-message[role=status]')).toContainText('Access changed');
 expect(changed).toBeGreaterThan(0);expect(writes).toBe(0);await expect(result(page)).toHaveCount(0);await noStorage(page);
});

test('11F assess, verify professional claimed correction, finalize fresh isolated inspection',async({page,request})=>using(request,async t=>{const f=await qualityFixture(request,t,-5);await signIn(page);const i=await load(page,'quality.create',{job_id:String(f.job),property_id:String(f.property)},201);
 await page.getByRole('button',{name:'Prepare assessment',exact:true}).click();await expect(page.getByLabel('Inspection ID *',{exact:true})).toHaveValue(String(i.id));await expect(submit(page)).toBeDisabled();await page.getByLabel('Result',{exact:true}).selectOption('fail');await page.getByLabel('Reason',{exact:true}).selectOption('dust');await execute(page,'quality.event',201);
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


});
test.describe('Unified company existing operations profile',()=>{
const E=process.env,A=E.SYNMERON_WORKSPACE_A!,B=E.SYNMERON_WORKSPACE_B!,UA=E.LR_TENANT_A_URL!,UB=E.LR_TENANT_B_URL!,P=E.LR_PLATFORM_URL!,root='/api/v1/';
const owner='owner@example.invalid';
const pwA=E.LR_OWNER_PW!,pwB=E.LR_TENANT_B_PW!;
const write=(a:object)=>({...a,confirmed:true,request_key:randomUUID()});
const day='2090-01-10';
const today=()=>new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
async function post(request:APIRequestContext,base:string,path:string,data:unknown,token='',code=200){
 const r=await request.post(base+root+path,{headers:{Origin:base,...(token?{Authorization:'Bearer '+token}:{})},data});
 expect(r.status(),path).toBe(code);return r.json();
}
async function get(request:APIRequestContext,base:string,path:string,token='',code=200){
 const r=await request.get(base+root+path,{headers:{...(token?{Authorization:'Bearer '+token}:{})}});expect(r.status(),path).toBe(code);return r.json();
}
const token=async(request:APIRequestContext,base:string,email=owner,pw=base===UA?pwA:pwB)=>(await post(request,base,'auth/login',{email,password:pw})).token as string;
const platform=async(request:APIRequestContext)=>(await post(request,P,'platform/auth/login',{email:'platform@example.invalid',password:E.LR_PLATFORM_PW!})).token as string;
const result=(page:Page)=>page.locator('.op-result');
const signInButton=(page:Page)=>page.getByRole('button',{name:'Sign in',exact:true});
const verified=(page:Page)=>page.getByText('Verified session',{exact:true});
async function signIn(page:Page,base=B,email=owner,pw=base===A?pwA:pwB){
 await page.goto(base);await expect(signInButton(page)).toBeEnabled();
 await page.getByLabel('Email',{exact:false}).fill(email);await page.getByLabel('Password',{exact:false}).fill(pw);await signInButton(page).click();await expect(verified(page)).toBeVisible();
}
async function nav(page:Page,name:string){
 const menu=page.getByRole('button',{name:'Open navigation'});if(await menu.isVisible())await menu.click();
 await page.getByRole('navigation',{name:'Module navigation'}).getByRole('button',{name,exact:true}).click();
 await expect(page.getByRole('heading',{name,level:1,exact:true})).toBeVisible();await expect(verified(page)).toBeVisible();
}
async function choose(page:Page,id:string,values:Record<string,string>={}){
 const op=operation(id);await page.getByLabel('Operation',{exact:true}).selectOption(id);
 for(const [key,value] of Object.entries(values)){const field=op.fields.find(f=>f.key===key)!;const control=page.getByLabel(field.label,{exact:false});if(field.kind==='choice')await control.selectOption(value);else await control.fill(value);}
}
async function load(page:Page,id:string,values:Record<string,string>={},expected=200){
 await choose(page,id,values);const op=operation(id);
 if(op.write){await expect(page.getByRole('button',{name:'Confirm and submit'})).toBeDisabled();await page.getByLabel('I confirm this operation.').check();}
 const response=page.waitForResponse(r=>{const u=new URL(r.url());return r.request().method()===op.method&&new RegExp('^'+root+op.path.replace('{id}','[1-9][0-9]*')+'$').test(u.pathname);});
 await page.getByRole('button',{name:op.write?'Confirm and submit':'Load data',exact:true}).click();
 const res=await response;expect(res.status(),id).toBe(expected);
 if(expected<300){await expect(result(page)).toBeVisible();await expect(page.locator('.op-message')).toHaveText(op.write?'Operation confirmed by server.':'Data loaded.');return res.json();}
 await expect(result(page)).toHaveCount(0);await expect(page.locator('.op-message')).not.toHaveText('Verifying access and requesting data…');return null;
}
async function noStorage(page:Page){expect(await page.evaluate(async()=>[localStorage.length,sessionStorage.length,document.cookie,(await indexedDB.databases()).length,(await navigator.serviceWorker.getRegistrations()).length])).toEqual([0,0,'',0,0]);}
const profile={label:'Synthetic 11C property',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:[],preferences:[]};
async function leadFixture(request:APIRequestContext,base:string,t:string,name='Synthetic 11C fixture'){
 const lead=await post(request,base,'leads',{name,email:'case-'+randomUUID()+'@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},t,201);
 await post(request,base,'admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},t);
 const converted=await post(request,base,'admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},t,201);
 return {lead:lead.id,client:converted.client_id};
}
async function propertyFixture(request:APIRequestContext,t:string){
 const c=await leadFixture(request,UB,t);const p=await post(request,UB,'admin/home-dna/create',{client_id:c.client,request_key:randomUUID(),profile},t,201);return {...c,property:p.id};
}
async function quoteFixture(request:APIRequestContext,t:string){
 const f=await propertyFixture(request,t);
 let policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;
 if(!policy){const extras=Object.fromEntries(['oven','refrigerator','interior_windows','inside_cabinets','bed_linen','baseboards'].map(k=>[k,{price_cents:3500,person_minutes:30,materials_cents:100}]));
 await post(request,UB,'admin/smart-quote/save-policy',{expected_version:0,config:{hourly_cents:2200,burden_bps:2000,materials_cents:1500,mile_cents:100,overhead_cents:2000,contingency_bps:0,fee_bps:0,fee_fixed_cents:0,margin_bps:3000,minimum_cents:12000,discount_bps:{onetime:0,monthly:500,biweekly:1000,weekly:1500},extras}},t,201);
 policy=(await post(request,UB,'admin/smart-quote/policy',{},t)).policy;}
 const input={property_id:f.property,property_revision:1,policy_version:policy.version,service:'residential',frequency:'onetime',city:'Manchester',crew:1,travel_minutes:0,distance_hundredths:0,extras:{},proposed_cents:null};
 const q=await post(request,UB,'admin/smart-quote/save',{...input,request_key:randomUUID()},t,201);return {...f,quote:q.id,version:policy.version};
}
async function jobFixture(request:APIRequestContext,t:string){
 const c=await leadFixture(request,UB,t);
 const e=await post(request,UB,'admin/estimates',{lead_id:c.lead,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester'},t,201);
 await post(request,UB,'admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},t);
 await post(request,UB,'admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},t);
 return (await post(request,UB,'admin/jobs',{estimate_id:e.id},t,201)).id;
}

test('CRM: confirmed creation, transition, conversion and real readback',async({page,request})=>{
 await signIn(page);await nav(page,'CRM');
 const email='ui-'+randomUUID()+'@example.invalid';
 const created=await load(page,'crm.create',{name:'Synthetic 11F UI customer',email,phone:'5550100'},201);
 await load(page,'crm.transition',{id:String(created.id)});
 const converted=await load(page,'crm.convert',{id:String(created.id)},201);
 const detail=await load(page,'crm.lead',{id:String(created.id)});expect(detail.status).toBe('converted');expect(Number(detail.client_id)).toBe(Number(converted.client_id));
 const t=await token(request,UB);try{expect((await get(request,UB,'admin/clients/'+converted.client_id,t)).name).toBe('Synthetic 11F UI customer');}finally{await post(request,UB,'auth/logout',{},t);}
 await load(page,'crm.leads');await page.getByLabel('Filter loaded records').fill('no such 11F name');await expect(page.getByRole('heading',{name:'No matching records'})).toBeVisible();
 await load(page,'crm.clients',{limit:'1'});await expect(page.getByRole('button',{name:'Next page'})).toBeVisible();await page.getByRole('button',{name:'Next page'}).click();await expect(result(page)).toBeVisible();
});

test('Finance: internal USD reports and records',async({page})=>{
 await signIn(page);await nav(page,'Finance');const v=await load(page,'finance.report');expect(v.currency).toBe('USD');expect(v.accounting_certified).toBe(false);await load(page,'finance.list');
});

test('Inventory: actual stock report and paged records',async({page})=>{
 await signIn(page);await nav(page,'Inventory');const v=await load(page,'inventory.report');expect(typeof v.low_stock_count).toBe('number');await load(page,'inventory.list');
});

test('Academy: real training report, empty enrollment and course states',async({page})=>{
 await signIn(page);await nav(page,'Academy');const v=await load(page,'academy.report');expect(Array.isArray(v.enrollments)).toBeTruthy();expect(v.employment_decisions_authorized).toBe(false);
 // AcademyProgress::row throws AcademyConflict for missing owner-scoped enrollment; API maps it to 409.
 await load(page,'academy.get',{enrollment_id:'9007199254740000'},409);
 await expect(page.locator('.op-message')).toHaveText('Conflict. Reload and review the current record.');await expect(result(page)).toHaveCount(0);
});

test('Airbnb: real calendar, rentals, stays and turnovers',async({page})=>{
 await signIn(page);await nav(page,'Airbnb');const v=await load(page,'airbnb.dashboard');expect(v.external_sync).toBe(false);await load(page,'airbnb.profile-list');await load(page,'airbnb.stay-list');await load(page,'airbnb.turnover-list');
});

test('Smart AI: real catalog and activity, respects paused engine',async({page})=>{
 await signIn(page);await nav(page,'Smart AI');const v=await load(page,'smart-ai.catalog');expect(v.intents).toHaveLength(17);expect(v.generative_model).toBe(false);await load(page,'smart-ai.run-list');await load(page,'smart-ai.dashboard');const preview=await load(page,'smart-ai.preview',{},v.policy.enabled?200:409);if(preview)expect(preview.dry_run).toBe(true);
});


test('11F enterprise read-only journey uses the real account, site, contract and ticket endpoints',async({page})=>{
 await signIn(page);await nav(page,'Enterprise');
 for(const id of ['enterprise.dashboard','enterprise.account-list','enterprise.site-list','enterprise.contract-list','enterprise.ticket-list']){
  const op=operation(id);expect(Boolean(op.write)).toBe(false);const data=await load(page,id);for(const key of op.required)expect(data).toHaveProperty(key);
 }
 await noStorage(page);
});

});
test.describe('Unified platform profile',()=>{
const E=process.env,P=E.SYNMERON_PLATFORM!,U=E.LR_PLATFORM_URL!,A=E.LR_TENANT_A_URL!,B=E.LR_TENANT_B_URL!,aid=E.LR_TENANT_A_ID!,bid=E.LR_TENANT_B_ID!,al=E.LR_TENANT_A_LICENSE!,root='/api/v1/';
const suffix=()=>randomUUID().replaceAll('-','').slice(0,12);
const utc=(v:number)=>new Date(v).toISOString().replace(/\.\d{3}Z$/,'Z');
const w=(b:Data)=>({...b,confirmed:true,request_key:randomUUID()});
async function api(request:APIRequestContext,op:string,b:Data={},t='',status=200,base=P){const r=await request.post(base+root+'platform/'+op,{headers:{Origin:base,...(t?{Authorization:'Bearer '+t}:{})},data:b});expect(r.status(),op).toBe(status);return status<300?decode(op,await r.json()):{};}
async function auth(request:APIRequestContext,aud=false){return str((await api(request,'auth/login',{email:aud?'auditor@example.invalid':'platform@example.invalid',password:aud?E.LR_PLATFORM_AUDITOR_PW:E.LR_PLATFORM_PW})).token);}
async function using<T>(request:APIRequestContext,fn:(t:string)=>Promise<T>,aud=false){const t=await auth(request,aud);let v:T;try{v=await fn(t);}catch(e){try{await api(request,'auth/logout',{},t);}catch{console.warn('Fixture logout not confirmed after primary failure');}throw e;}await api(request,'auth/logout',{},t);return v;}
async function login(page:Page,aud=false){await page.goto(P);await page.getByLabel('Email',{exact:true}).fill(aud?'auditor@example.invalid':'platform@example.invalid');await page.getByLabel('Password',{exact:true}).fill(aud?E.LR_PLATFORM_AUDITOR_PW!:E.LR_PLATFORM_PW!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.getByText('Verified session · '+(aud?'auditor':'admin'),{exact:true})).toBeVisible();}
async function choose(page:Page,id:string,values:Record<string,string>={}){const s=specFor(id)!;await page.getByRole('navigation',{name:'Platform navigation'}).getByRole('button',{name:s.section,exact:true}).click();await page.getByRole('button',{name:s.label,exact:true}).click();for(const [key,val] of Object.entries(values)){const f=s.fields.find(x=>x.key===key)!;const x=page.getByLabel(f.label,{exact:true});if(f.kind==='choice'||f.kind==='boolean'||key==='module'){await expect(x).toHaveAccessibleName(f.label);await x.selectOption(val);}else await x.fill(val);}}
const submit=(page:Page)=>page.getByRole('button',{name:'Confirm administrative operation',exact:true});
const status=(page:Page)=>page.getByRole('status');
async function review(page:Page,id:string,values:Record<string,string>){await choose(page,id,values);if(id==='modules/event')await page.getByLabel('I verified this revision from an authorized prior event.').check();await expect(submit(page)).toBeDisabled();await page.getByRole('button',{name:'Review current record'}).click();await expect(page.getByTestId('review')).toBeVisible();await page.getByLabel('I confirm this administrative operation.').check();if(values.state==='archived'||values.state==='revoked'){await expect(submit(page)).toBeDisabled();const word=values.state==='archived'?'ARCHIVE':'REVOKE';await page.getByLabel('Type '+word+' to confirm permanent change').fill(word);}}
async function execute(page:Page,id:string,write=false){const pending=page.waitForResponse(r=>new URL(r.url()).pathname===root+'platform/'+id&&r.request().method()==='POST');await (write?submit(page):page.getByRole('button',{name:'Load data',exact:true})).click();const res=await pending;expect(res.status(),id).toBe(write?201:200);await expect(status(page)).toHaveText(write?'Operation confirmed by server and audit.':'Data loaded.');await expect(page.getByTestId('result')).toBeVisible();return decode(id,await res.json());}
async function read(page:Page,id:string,values:Record<string,string>={}){await choose(page,id,values);return execute(page,id);}
async function write(page:Page,id:string,values:Record<string,string>){await review(page,id,values);return execute(page,id,true);}
async function fixtureOrg(request:APIRequestContext,t:string){return api(request,'organizations/create',w({slug:'lab-'+suffix(),name:'Synthetic Company',segment:'cleaning'}),t,201);}
async function fixturePlan(request:APIRequestContext,t:string){return api(request,'plans/create',w({plan_id:'lab-'+suffix(),name:'Synthetic Plan',seats:5,price_cents:null,modules:['crm','home-dna','quote']}),t,201);}
async function tenant(request:APIRequestContext,base:string,path:string,token='',code=200){const r=await request.get(base+root+path,{headers:token?{Authorization:'Bearer '+token}:{}});expect(r.status()).toBe(code);return code===200?obj(await r.json()):{};}
async function tenantToken(request:APIRequestContext,base:string){const r=await request.post(base+root+'auth/login',{headers:{Origin:base},data:{email:'owner@example.invalid',password:base===A?E.LR_OWNER_PW:E.LR_TENANT_B_PW}});expect(r.status()).toBe(200);return str(obj(await r.json()).token);}
async function tenantLogout(request:APIRequestContext,base:string,t:string){const r=await request.post(base+root+'auth/logout',{headers:{Origin:base,Authorization:'Bearer '+t},data:{}});expect(r.status()).toBe(200);}

test('11F unified platform catalog explicit dashboard read',async({page})=>{await login(page);await expect(page.getByRole('region',{name:'Unified platform administration'})).toBeVisible();await page.getByLabel('Search platform actions').fill('Load dashboard');await page.getByRole('button',{name:'Dashboard · Load dashboard · Read',exact:true}).click();const x=await execute(page,'dashboard');expect(num(x.organizations)).toBeGreaterThanOrEqual(2);});
test('11F auditor catalog and responsive control plane',async({page})=>{await login(page,true);await page.getByLabel('Search platform actions').fill('Register company');await expect(page.getByText('0 matching platform actions',{exact:true})).toBeVisible();for(const width of [320,768,1024,1440]){await page.setViewportSize({width,height:900});for(const theme of ['light','dark']){if(await page.locator('html').getAttribute('data-theme')!==theme)await page.getByRole('button',{name:'Switch theme'}).click();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);}}await page.getByRole('button',{name:'Switch theme'}).focus();await page.keyboard.press('Tab');await expect(page.getByRole('button',{name:'Sign out'})).toBeFocused();});

test('01 dashboard real counts',async({page})=>{await login(page);const x=await read(page,'dashboard');expect(num(x.organizations)).toBeGreaterThanOrEqual(2);expect(x.commercial_billing_enabled).toBe(false);});

test('02 catalog four plans six industries',async({page})=>{await login(page);const x=await read(page,'catalog');expect(strings(x.modules)).toHaveLength(18);expect(rows(x.plans)).toHaveLength(4);expect(rows(x.segments).filter(s=>s.operational)).toEqual([{id:'cleaning',operational:true}]);});

test('07 pinned plan details',async({page,request})=>{await using(request,async t=>{const l=await api(request,'licenses/get',{license_id:al},t);await login(page);const x=await read(page,'plans/get',{plan_version_id:String(l.plan_version_id)});expect(x.id).toBe(l.plan_version_id);expect(x.seats).toBe(250);});});

test('13 register metadata only',async({page})=>{await login(page);const x=await write(page,'organizations/create',{slug:'lab-'+suffix(),name:'Synthetic UI Company',segment:'cleaning'});expect(x.state).toBe('pending');expect(x.active).toBe(false);});

test('16 immutable plan version',async({page,request})=>{await using(request,async t=>{const p=await fixturePlan(request,t);await login(page);const x=await write(page,'plans/version',{plan_id:str(p.plan_id),expected_version:'1',seats:'6',price_cents:''});expect(x.version).toBe(2);expect((await api(request,'plans/get',{plan_version_id:p.id},t)).seats).toBe(5);});});

test('18 suspend and restore license',async({page,request})=>{await using(request,async t=>{const x=await api(request,'licenses/get',{license_id:al},t);try{await login(page);const y=await write(page,'licenses/event',{license_id:al,expected_version:String(x.version),state:'suspended'});expect(y.state).toBe('suspended');expect((await tenant(request,A,'tenant/context')).active).toBe(false);}finally{const y=await api(request,'licenses/get',{license_id:al},t);if(y.state==='suspended')await api(request,'licenses/event',w({license_id:al,expected_version:y.version,state:'active'}),t,201);}});});

test('19 revise brand with isolated preview',async({page,request})=>{await using(request,async t=>{const prior=obj((await api(request,'branding/get',{organization_id:aid},t)).branding);const other=await tenant(request,B,'tenant/context');try{await login(page);const x=await write(page,'branding/revise',{organization_id:aid,expected_version:String(prior.version),name:'Synthetic White Label',tagline:'Test only',primary:'#081d70',accent:'#166534',monogram:'SW'});expect(obj(x.branding).name).toBe('Synthetic White Label');expect(await tenant(request,B,'tenant/context')).toEqual(other);}finally{const now=obj((await api(request,'branding/get',{organization_id:aid},t)).branding);if(now.version!==prior.version)await api(request,'branding/revise',w({organization_id:aid,expected_version:now.version,name:prior.name,tagline:prior.tagline,primary:prior.primary,accent:prior.accent,monogram:prior.monogram}),t,201);}});});

test('20 verified module revision and dependency effect',async({page,request})=>{await using(request,async t=>{const o=await fixtureOrg(request,t),p=await fixturePlan(request,t),id=str(o.organization_id);await api(request,'licenses/issue',w({organization_id:id,plan_version_id:p.id,kind:'trial',starts_at:utc(Date.now()-60000),ends_at:utc(Date.now()+86400000)}),t,201);await login(page);await choose(page,'modules/event',{organization_id:id,module:'crm',expected_version:'0',enabled:'false'});await page.getByRole('button',{name:'Review current record'}).click();await expect(status(page)).toContainText('acknowledgement');const x=await write(page,'modules/event',{organization_id:id,module:'crm',expected_version:'0',enabled:'false'});expect(x.version).toBe(1);expect(strings((await api(request,'modules/get',{organization_id:id},t)).disabled_modules)).toContain('crm');await api(request,'modules/event',w({organization_id:id,module:'crm',expected_version:1,enabled:true}),t,201);});});

test('21 auditor read only UI and API',async({page,request})=>{await login(page,true);await read(page,'dashboard');await page.getByRole('navigation').getByRole('button',{name:'Companies'}).click();await expect(page.getByRole('button',{name:'Register company'})).toHaveCount(0);await using(request,async t=>{await api(request,'organizations/create',w({slug:'lab-'+suffix(),name:'Denied Company',segment:'cleaning'}),t,403);},true);});

test('22 token separation across both tenants',async({request})=>{await using(request,async pt=>{for(const base of [A,B]){const tt=await tenantToken(request,base);try{await api(request,'me',{},tt,401);await tenant(request,base,'me',pt,401);await tenant(request,base,'me',tt);}finally{await tenantLogout(request,base,tt);}}});});

test('23 gateway origin method path body and query denial',async({request})=>{await using(request,async t=>{const url=P+root+'platform/dashboard',h={Origin:P,Authorization:'Bearer '+t};expect((await request.get(url,{headers:h})).status()).toBe(405);expect((await request.post(url+'?x=1',{headers:h,data:{}})).status()).toBe(404);expect((await request.post(url,{headers:{...h,Origin:A},data:{}})).status()).toBe(403);expect((await request.post(P+root+'tenant/context',{headers:h,data:{}})).status()).toBe(404);expect((await request.post(url,{headers:{...h,'Content-Type':'text/plain'},data:'{}'})).status()).toBe(415);expect((await request.post(url,{headers:h,data:{x:'a'.repeat(17000)}})).status()).toBe(413);});});

test('24 logout and reload clear session storage',async({page})=>{await login(page);await page.getByRole('button',{name:'Sign out'}).click();await expect(page.getByRole('button',{name:'Sign in'})).toBeVisible();await page.reload();await expect(page.getByRole('button',{name:'Sign in'})).toBeVisible();expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);});

test('33 terminal typed confirmation and irreversible guards',async({page,request})=>{await using(request,async t=>{const o=await fixtureOrg(request,t),p=await fixturePlan(request,t);const l=await api(request,'licenses/issue',w({organization_id:o.organization_id,plan_version_id:p.id,kind:'trial',starts_at:utc(Date.now()-60000),ends_at:utc(Date.now()+86400000)}),t,201);await login(page);await write(page,'licenses/event',{license_id:str(l.id),expected_version:'1',state:'revoked'});await api(request,'licenses/event',w({license_id:l.id,expected_version:2,state:'active'}),t,409);await write(page,'organizations/event',{organization_id:str(o.organization_id),expected_version:'1',state:'archived'});await api(request,'organizations/event',w({organization_id:o.organization_id,expected_version:2,state:'active'}),t,409);});});

test('35 bounded audit and measured read latency',async({request})=>{await using(request,async t=>{const timings:number[]=[];for(let i=0;i<20;i++){const start=performance.now();const x=await api(request,'audit/list',{after_id:0,limit:50},t);expect(rows(x.items,50).length).toBeLessThanOrEqual(50);timings.push(performance.now()-start);}timings.sort((a,b)=>a-b);const q=(p:number)=>Math.round(timings[Math.ceil(p*timings.length)-1]);console.log('11F platform audit read baseline: n=20 p50_ms='+q(.5)+' p95_ms='+q(.95)+' p99_ms='+q(.99)+' error_rate=0');expect(q(.99)).toBeLessThan(14000);});});

test('25 revoked session is rejected',async({page,request})=>{const response=page.waitForResponse(r=>new URL(r.url()).pathname===root+'platform/auth/login');await login(page);const t=str(obj(await (await response).json()).token);await api(request,'auth/logout',{},t);await page.getByRole('button',{name:'Load data'}).click();await expect(page.getByRole('button',{name:'Sign in'})).toBeVisible();});
test('26 offline clears identity',async({page,context})=>{await login(page);await context.setOffline(true);await expect(page.getByRole('button',{name:'Sign in'})).toBeVisible();await context.setOffline(false);await expect(page.getByRole('button',{name:'Sign in'})).toBeVisible();});
test('27 malformed response rejected',async({page})=>{await login(page);await page.route('**/api/v1/platform/dashboard',r=>r.fulfill({status:200,contentType:'application/json',headers:{'Cache-Control':'no-store'},body:'{"organizations":"bad","commercial_billing_enabled":false}'}));await page.getByRole('button',{name:'Load data'}).click();await expect(status(page)).toContainText('Invalid');await expect(page.getByTestId('result')).toHaveCount(0);});
test('28 duplicate click single dispatch and server idempotency',async({page,request})=>{await login(page);const slug='lab-'+suffix();await review(page,'organizations/create',{slug,name:'Synthetic Duplicate',segment:'cleaning'});let count=0;page.on('request',r=>{if(new URL(r.url()).pathname===root+'platform/organizations/create')count++;});const pending=page.waitForResponse(r=>new URL(r.url()).pathname===root+'platform/organizations/create');await submit(page).evaluate(el=>{(el as HTMLButtonElement).click();(el as HTMLButtonElement).click();});const res=await pending;expect(res.status()).toBe(201);await expect(status(page)).toContainText('confirmed by server and audit');expect(count).toBe(1);await using(request,async t=>{const b=w({slug:'lab-'+suffix(),name:'Synthetic Replay',segment:'cleaning'});const x=await api(request,'organizations/create',b,t,201);const y=await api(request,'organizations/create',b,t,200);expect(y.organization_id).toBe(x.organization_id);await api(request,'organizations/create',{...b,name:'Different intent'},t,409);});});
test('29 stale review conflict no write',async({page,request})=>{await using(request,async t=>{const p=await fixturePlan(request,t);await login(page);await review(page,'plans/version',{plan_id:str(p.plan_id),expected_version:'1',seats:'6'});await api(request,'plans/version',w({plan_id:p.plan_id,expected_version:1,seats:7,price_cents:null,modules:['crm','home-dna','quote']}),t,201);await submit(page).click();await expect(status(page)).toContainText('Conflict');await expect(page.getByTestId('result')).toHaveCount(0);});});
test('30 dependency closure and unlicensed module denial',async({request})=>{await using(request,async t=>{const c=await api(request,'catalog',{},t);expect(strings(obj(c.dependencies).quote)).toContain('home-dna');const o=await fixtureOrg(request,t),p=await fixturePlan(request,t);await api(request,'licenses/issue',w({organization_id:o.organization_id,plan_version_id:p.id,kind:'trial',starts_at:utc(Date.now()-60000),ends_at:utc(Date.now()+86400000)}),t,201);await api(request,'modules/event',w({organization_id:o.organization_id,module:'smart-ai',expected_version:0,enabled:true}),t,409);await api(request,'plans/version',w({plan_id:p.plan_id,expected_version:1,seats:5,price_cents:null,modules:['crm','home-dna','quote','smart-ai']}),t,400);});});

test('11F platform unknown write is never automatically replayed',async({page})=>{
 await login(page);const slug='lab-'+suffix();await review(page,'organizations/create',{slug,name:'Synthetic uncertain company',segment:'cleaning'});
 let attempts=0;await page.route('**/api/v1/platform/organizations/create',async route=>{attempts++;await route.abort();});
 await submit(page).click();await expect(status(page)).toContainText('Outcome uncertain');await expect(page.getByRole('heading',{name:'Uncertain outcome'})).toBeVisible();
 await expect(submit(page)).toBeDisabled();expect(attempts).toBe(1);await expect(page.getByTestId('result')).toHaveCount(0);
 await page.getByRole('button',{name:'Read affected record'}).click();
 await expect(page.getByRole('button',{name:'I reviewed the affected record'})).toBeVisible();expect(attempts).toBe(1);
});

});
