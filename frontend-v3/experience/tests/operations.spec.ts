import {test,expect,type Page,type APIRequestContext} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {operation,operations} from '../src/workspace/operations/registry';
import {decodeOperation,prepare,defaults} from '../src/workspace/operations/schemas';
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
 const created=await load(page,'crm.create',{name:'Synthetic 11C UI customer',email,phone:'5550100'},201);
 await load(page,'crm.transition',{id:String(created.id)});
 const converted=await load(page,'crm.convert',{id:String(created.id)},201);
 const detail=await load(page,'crm.lead',{id:String(created.id)});expect(detail.status).toBe('converted');expect(Number(detail.client_id)).toBe(Number(converted.client_id));
 const t=await token(request,UB);try{expect((await get(request,UB,'admin/clients/'+converted.client_id,t)).name).toBe('Synthetic 11C UI customer');}finally{await post(request,UB,'auth/logout',{},t);}
 await load(page,'crm.leads');await page.getByLabel('Filter loaded records').fill('no such 11C name');await expect(page.getByRole('heading',{name:'No matching records'})).toBeVisible();
 await load(page,'crm.clients',{limit:'1'});await expect(page.getByRole('button',{name:'Next page'})).toBeVisible();await page.getByRole('button',{name:'Next page'}).click();await expect(result(page)).toBeVisible();
});
test('Home DNA: real client-scoped property, rooms and revision history',async({page,request})=>{
 const t=await token(request,UB);try{const f=await propertyFixture(request,t);await signIn(page);await nav(page,'Home DNA');
 const list=await load(page,'home-dna.list',{client_id:String(f.client)});expect(list.items.some((x:{id:number})=>Number(x.id)===Number(f.property))).toBeTruthy();
 const d=await load(page,'home-dna.get',{id:String(f.property)});expect(d.profile.label).toBe(profile.label);await load(page,'home-dna.history',{id:String(f.property)});await load(page,'home-dna.get',{id:'9007199254740000'},404);
 }finally{await post(request,UB,'auth/logout',{},t);}
});
test('Smart Quote: real policy, dry-run calculation, saved proposal',async({page,request})=>{
 const t=await token(request,UB);try{const f=await quoteFixture(request,t);await signIn(page);await nav(page,'Smart Quote');await load(page,'quote.policy');
 const q=await load(page,'quote.calculate',{property_id:String(f.property),property_revision:'1',policy_version:String(f.version)});
 expect(q.result.booking_authorized).toBe(false);expect(q.result.currency).toBe('USD');await load(page,'quote.list',{property_id:String(f.property)});await load(page,'quote.get',{id:String(f.quote)});
 }finally{await post(request,UB,'auth/logout',{},t);}
});
test('Smart Booking: real capacity, preview and proposals',async({page,request})=>{
 const t=await token(request,UB);try{const f=await quoteFixture(request,t);const team=await post(request,UB,'admin/governance/team',{display_name:'Synthetic booking 11C',work_role:'Contractor'},t,201);
 const area=(await post(request,UB,'admin/service-areas/get',{},t)).policy;
 await signIn(page);await nav(page,'Smart Booking');await load(page,'booking.capacity',{team_id:String(team.id)});await load(page,'booking.list');
 const v=await load(page,'booking.preview',{quote_id:String(f.quote),start_date:day,team_ids:String(team.id),locality_key:area.base_key,area_revision:String(area.revision),'route.destination_lat':String(area.base_lat),'route.destination_lon':String(area.base_lon)});
 expect(v.booking_authorized).toBe(false);expect(v.traffic_live).toBe(false);
 }finally{await post(request,UB,'auth/logout',{},t);}
});
test('Logistics: actual pending job context and manual route preview',async({page,request})=>{
 const t=await token(request,UB);try{const job=await jobFixture(request,t);await signIn(page);await nav(page,'Smart Logistics');
 const ctx=await load(page,'logistics.context',{job_id:String(job),start_date:day});expect(ctx.candidate.job_id).toBe(job);
 const legs=ctx.required_legs.map((v:{from:string|number;to:string|number})=>[v.from,v.to,15,30].join(',')).join(';');
 const v=await load(page,'logistics.recommend',{job_id:String(job),start_date:day,context_revision:ctx.context_revision,'planning.legs':legs,'planning.locality_key':ctx.coverage_policy.base_key,'planning.destination_lat':String(ctx.coverage_policy.base_lat),'planning.destination_lon':String(ctx.coverage_policy.base_lon)});
 expect(v.schedule_modified).toBe(false);expect(v.mode).toBe('manual_travel_inputs');
 }finally{await post(request,UB,'auth/logout',{},t);}
});
test('Coverage: state catalog, locality search, actual policy and evaluation',async({page})=>{
 await signIn(page);await nav(page,'Service Coverage');const states=await load(page,'coverage.states');expect(states.items.length).toBe(51);const area=(await load(page,'coverage.get')).policy;
 const local=await load(page,'coverage.search');expect(local.items.some((v:{key:string})=>v.key===area.base_key)).toBeTruthy();
 const v=await load(page,'coverage.evaluate',{locality_key:area.base_key,destination_lat:String(area.base_lat),destination_lon:String(area.base_lon),out_minutes:'10',in_minutes:'10'});expect(v.booking_authorized).toBe(false);
});
test('Live Tracking: real existing session, never issue or export capabilities',async({page})=>{
 await signIn(page);await nav(page,'Live Tracking');const v=await load(page,'tracking.owner',{job_id:E.LR_TENANT_B_JOB!});expect(v.job_id).toBe(Number(E.LR_TENANT_B_JOB));
 await expect(page.getByLabel('Operation')).toHaveValue('tracking.owner');await expect(page.getByRole('option')).toHaveCount(1);
});
test('Quality: real inspection list and measured metrics',async({page})=>{
 await signIn(page);await nav(page,'Quality');await load(page,'quality.list');const v=await load(page,'quality.metrics');expect(typeof v.inspections).toBe('number');expect(v.disciplinary_authorized).toBe(false);
});
test('Finance: internal USD reports and records',async({page})=>{
 await signIn(page);await nav(page,'Finance');const v=await load(page,'finance.report');expect(v.currency).toBe('USD');expect(v.accounting_certified).toBe(false);await load(page,'finance.list');
});
test('Governance: owner confirmed team creation and directory, assignments and billing',async({page,request})=>{
 await signIn(page);await nav(page,'Governance');const v=await load(page,'governance.team-create',{display_name:'Synthetic 11C team',work_role:'Contractor'},201);
 const t=await token(request,UB);try{expect((await get(request,UB,'admin/governance/team/'+v.id,t)).display_name).toBe('Synthetic 11C team');}finally{await post(request,UB,'auth/logout',{},t);}
 await load(page,'governance.team');await load(page,'governance.assignments');await load(page,'governance.billing-summary');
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
test('Enterprise: performance and all four authorized lists',async({page})=>{
 await signIn(page);await nav(page,'Enterprise');const v=await load(page,'enterprise.dashboard');expect(v.external_notifications).toBe(false);await load(page,'enterprise.account-list');await load(page,'enterprise.site-list');await load(page,'enterprise.contract-list');await load(page,'enterprise.ticket-list');
});
test('Automation: 20 skills, rules, history and actual dry-run',async({page})=>{
 await signIn(page);await nav(page,'Automation');const v=await load(page,'automation.catalog');expect(v.skills).toHaveLength(20);expect(v.scheduler_enabled).toBe(false);await load(page,'automation.rule-list');await load(page,'automation.run-list');const preview=await load(page,'automation.preview');expect(preview.dry_run).toBe(true);
});
test('Smart AI: real catalog and activity, respects paused engine',async({page})=>{
 await signIn(page);await nav(page,'Smart AI');const v=await load(page,'smart-ai.catalog');expect(v.intents).toHaveLength(17);expect(v.generative_model).toBe(false);await load(page,'smart-ai.run-list');await load(page,'smart-ai.dashboard');const preview=await load(page,'smart-ai.preview',{},v.policy.enabled?200:409);if(preview)expect(preview.dry_run).toBe(true);
});
test('two tenants same browser, independent record evidence and logout',async({context,request})=>{
 const at=await token(request,UA),bt=await token(request,UB);
 try{const a=await leadFixture(request,UA,at,'Synthetic 11C ALPHA only'),b=await leadFixture(request,UB,bt,'Synthetic 11C BETA only');
 const pa=await context.newPage(),pb=await context.newPage();await signIn(pa,A);await signIn(pb,B);await nav(pa,'CRM');await nav(pb,'CRM');const va=await load(pa,'crm.lead',{id:String(a.lead)});const vb=await load(pb,'crm.lead',{id:String(b.lead)});expect(va.name).toBe('Synthetic 11C ALPHA only');expect(vb.name).toBe('Synthetic 11C BETA only');
 await expect(pa.locator('body')).not.toContainText('Synthetic 11C BETA only');await expect(pb.locator('body')).not.toContainText('Synthetic 11C ALPHA only');
 await pa.getByRole('button',{name:'Sign out'}).click();await expect(result(pa)).toHaveCount(0);await pb.bringToFront();await expect(verified(pb)).toBeVisible();await noStorage(pa);await noStorage(pb);
 }finally{await post(request,UA,'auth/logout',{},at);await post(request,UB,'auth/logout',{},bt);}
});
test('RBAC staff and viewer: no forbidden writes, owner-only views hidden',async({page,request})=>{
 for(const [email,pw,role] of [['staff@example.invalid',E.LR_STAFF_PW!,'staff'],['viewer@example.invalid',E.LR_VIEWER_PW!,'viewer']]){
 await signIn(page,A,email,pw);await nav(page,'CRM');await load(page,'crm.leads');
 if(role==='viewer')await expect(page.getByRole('option',{name:'Create lead',exact:true})).toHaveCount(0);else await expect(page.getByRole('option',{name:'Create lead',exact:true})).toHaveCount(1);
 await nav(page,'Finance');await expect(page.getByText('Not authorized',{exact:true})).toBeVisible();await expect(page.getByLabel('Operation')).toHaveCount(0);
 const t=await token(request,UA,email,pw);try{await post(request,A,'admin/finance/report',{from:today(),through:today()},t,403);}finally{await post(request,UA,'auth/logout',{},t);}
 await page.getByRole('button',{name:'Sign out'}).click();await expect(signInButton(page)).toBeEnabled();
 }
});
test('license dependency revocation clears module view, then restore',async({page,request})=>{
 const pt=await platform(request),org=E.LR_TENANT_A_ID!;await signIn(page,A);await nav(page,'Inventory');await load(page,'inventory.report');let changed=false;
 try{await post(request,P,'platform/modules/event',write({organization_id:org,module:'finance',expected_version:2,enabled:false}),pt,201);changed=true;
 await page.getByRole('button',{name:'Refresh access'}).click();await expect(verified(page)).toBeVisible();await expect(result(page)).toHaveCount(0);await expect(page.getByRole('navigation',{name:'Module navigation'}).getByRole('button',{name:'Inventory',exact:true})).toHaveCount(0);
 }finally{if(changed)await post(request,P,'platform/modules/event',write({organization_id:org,module:'finance',expected_version:3,enabled:true}),pt,201);await post(request,P,'platform/auth/logout',{},pt);}
});
test('revoked token and delayed response cannot restore private data after sign-out',async({page,request})=>{
 const outgoing=page.waitForRequest(r=>r.url()===B+root+'admin/overview');await signIn(page);const captured=(await (await outgoing).allHeaders()).authorization.slice(7);await nav(page,'CRM');await load(page,'crm.leads');
 let release!:()=>void,seen!:()=>void;const gate=new Promise<void>(r=>{release=r;}),waiting=new Promise<void>(r=>{seen=r;});
 await page.route(B+root+'leads?*',async route=>{try{const response=await route.fetch();seen();await gate;await route.fulfill({response});}catch{seen();}});
 try{await page.getByRole('button',{name:'Load data'}).click();await waiting;await page.getByRole('button',{name:'Sign out'}).click();release();await expect(signInButton(page)).toBeVisible();await expect(result(page)).toHaveCount(0);await expect(page.getByRole('status')).toContainText('Server revocation confirmed');await get(request,UB,'me',captured,401);}
 finally{release();await page.unrouteAll({behavior:'wait'});}
});
test('offline, malformed response and ambiguous write outcome fail closed',async({page,context})=>{
 await signIn(page);await nav(page,'CRM');await load(page,'crm.leads');await context.setOffline(true);await expect(result(page)).toHaveCount(0);await expect(page.locator('.ws-message[role="status"]')).toContainText('Offline');await context.setOffline(false);await expect(signInButton(page)).toBeEnabled();await signIn(page);await nav(page,'CRM');
 await page.route(B+root+'leads?*',route=>route.fulfill({status:200,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:'{"items":42}'}));await page.getByRole('button',{name:'Load data'}).click();await expect(page.locator('.ws-message[role="status"]')).toContainText('No private data retained');await expect(result(page)).toHaveCount(0);await page.unrouteAll();
 await signIn(page);await nav(page,'CRM');await choose(page,'crm.create',{name:'Synthetic ambiguous case',email:'ambiguous@example.invalid',phone:'5550100'});await page.getByLabel('I confirm this operation.').check();
 let attempts=0;await page.route(B+root+'leads',route=>{attempts++;return route.abort();});await page.getByRole('button',{name:'Confirm and submit'}).click();await expect(page.locator('.ws-message[role="status"]')).toContainText('Write outcome may be unknown');expect(attempts).toBe(1);await expect(result(page)).toHaveCount(0);
});
test('gateway strict method/path/origin/query deny and foreign tokens',async({request})=>{
 const at=await token(request,UA),bt=await token(request,UB);
 try{await get(request,A,'leads?limit=1&offset=0',at);await get(request,B,'leads?limit=1&offset=0',at,401);
 for(const path of ['leads?tenant=other','leads?limit=51&offset=0','leads?limit=1&offset=0&offset=1','admin%2fclients','platform/me','admin/governance/team/1/update'])expect((await request.get(A+root+path,{headers:{Authorization:'Bearer '+at}})).status()).toBe(404);
 expect((await request.post(A+root+'admin/finance/settle',{headers:{Origin:A,Authorization:'Bearer '+at},data:{}})).status()).toBe(404);
 expect((await request.post(A+root+'admin/finance/report',{headers:{Origin:B,Authorization:'Bearer '+at},data:{}})).status()).toBe(403);
 expect((await request.get(A+root+'admin/finance/report',{headers:{Authorization:'Bearer '+at}})).status()).toBe(405);
 }finally{await post(request,UA,'auth/logout',{},at);await post(request,UB,'auth/logout',{},bt);}
});
test('responsive four widths and both themes, keyboard and bounded records',async({page})=>{
 await signIn(page);await nav(page,'CRM');await load(page,'crm.leads',{limit:'5'});for(const w of [1280,768,390,320]){
 await page.setViewportSize({width:w,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
 await page.getByRole('button',{name:'Switch to light theme'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','light');await page.getByRole('button',{name:'Switch to dark theme'}).click();
 if(w<=860){await page.getByRole('button',{name:'Open navigation'}).click();await expect(page.getByRole('navigation',{name:'Module navigation'})).toBeVisible();await page.keyboard.press('Escape');await expect(page.getByRole('button',{name:'Open navigation'})).toBeFocused();}
 }await noStorage(page);
});
test('registry completeness, typed request/response rejection, separate build profile',async({page,request})=>{
 expect(new Set(operations.map(x=>x.module)).size).toBe(16);expect(new Set(operations.map(x=>x.id)).size).toBe(69);expect(operations.filter(x=>x.write).map(x=>x.id)).toEqual(['crm.create','crm.transition','crm.convert','governance.team-create']);
 expect(()=>prepare(operation('crm.lead'),{id:'1/../../platform'})).toThrow();expect(()=>decodeOperation(operation('crm.leads'),{items:42})).toThrow();expect(()=>prepare(operation('quality.metrics'),{...defaults(operation('quality.metrics')),days:'999'})).toThrow();
 const response=await request.get(B);expect(response.headers()['cache-control']).toBe('no-store');expect(response.headers()['content-security-policy']).toContain("frame-ancestors 'none'");
 await signIn(page);await nav(page,'Customer Portal');await expect(page.getByText('Reserved for 11D',{exact:true})).toBeVisible();await expect(page.getByLabel('Operation')).toHaveCount(0);
 await nav(page,'Professional Portal');await expect(page.getByText('Reserved for 11D',{exact:true})).toBeVisible();await noStorage(page);
});
