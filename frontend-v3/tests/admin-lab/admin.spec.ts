import {test,expect} from '@playwright/test';
const passwords={owner:process.env.LR_OWNER_PW,staff:process.env.LR_STAFF_PW,viewer:process.env.LR_VIEWER_PW};
async function login(page:import('@playwright/test').Page,role:keyof typeof passwords){
 const password=passwords[role];if(!password)throw Error('Synthetic lab password missing');
 await page.goto('/');await page.locator('#email').fill(role+'@example.invalid');await page.locator('#password').fill(password);
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page.locator('#workspace')).toBeVisible();await expect(page.locator('#role')).toHaveText(role);
 await expect(page.locator('#status')).toHaveText('Lead list updated.');
}
test('private gateway rejects anonymous, wrong origin, arbitrary paths and methods',async({request,baseURL})=>{
 const r=await request.get('/');expect(r.status()).toBe(200);expect(r.headers()['cache-control']).toBe('no-store');
 expect(r.headers()['content-security-policy']).toContain("frame-ancestors 'none'");
 expect((await request.get('/api/v1/leads')).status()).toBe(401);
 expect((await request.get('/api/v1/me')).status()).toBe(401);
 expect((await request.get('/api/health')).status()).toBe(404);
 expect((await request.get('/router.php')).status()).toBe(404);
 expect((await request.get('/estimator-config.json')).status()).toBe(404);
 expect((await request.get('/api/v1/leads',{headers:{Host:'external.invalid'}})).status()).toBe(403);
 expect((await request.post('/api/v1/auth/login',{headers:{Origin:'https://external.invalid'},data:{}})).status()).toBe(403);
 expect((await request.post('/api/v1/auth/login',{data:{}})).status()).toBe(403);
 expect((await request.delete('/api/v1/leads/1',{headers:{Origin:baseURL!}})).status()).toBe(405);
 expect((await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!,'Content-Type':'application/json'},data:'x'.repeat(16385)})).status()).toBe(413);
 expect((await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!,'Content-Type':'text/plain'},data:'x'})).status()).toBe(415);
});
test('owner creates lead, reads detail, calculates and reads pricing through actual Core',async({page})=>{
 await login(page,'owner');
 await page.getByRole('button',{name:'Leads',exact:true}).click();await expect(page.locator('#status')).toHaveText('Lead list updated.');
 const f=page.locator('#create');await expect(f).toBeVisible();
 await f.locator('[name=name]').fill('<img src=x onerror=alert(1)>');
 await f.locator('[name=email]').fill('admin-lead@example.invalid');await f.locator('[name=phone]').fill('6035550100');
 await f.locator('[name=city]').selectOption('Manchester');await f.locator('[name=service]').selectOption('Residential Cleaning');
 await f.locator('[name=message]').fill('Synthetic lead only');
 await f.getByRole('button',{name:'Create lead'}).click();await expect(page.locator('#status')).toHaveText('Lead created.');
 await expect(page.locator('#lead-list')).toContainText('<img src=x onerror=alert(1)>');await expect(page.locator('#lead-list img')).toHaveCount(0);
 await page.locator('#lead-list button').first().click();await expect(page.locator('#detail')).toContainText('admin-lead@example.invalid');
 await page.getByRole('button',{name:'Estimate calculator'}).click();
 await page.getByRole('button',{name:'Calculate',exact:true}).click();await expect(page.locator('#estimate-output')).toHaveText('Estimated price: $120 · Estimated time: 0h 25m');
 await page.getByRole('button',{name:'Published pricing'}).click();await page.locator('#lookup [name=id]').fill('1');
 await page.getByRole('button',{name:'Look up version'}).click();await expect(page.locator('#pricing-output')).toContainText('"MIN_PRICE": 120');
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#login-panel')).toBeVisible();
 await expect(page.locator('#lead-list')).toBeEmpty();await expect(page.locator('#pricing-output')).toBeEmpty();
});
test('viewer reads leads but server denies direct write, staff can create, logout revokes token',async({page,request,baseURL})=>{
 await login(page,'viewer');await page.getByRole('button',{name:'Leads',exact:true}).click();await expect(page.locator('#create')).toBeHidden();
 const r=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'viewer@example.invalid',password:passwords.viewer}});
 expect(r.status()).toBe(200);const token=(await r.json()).token;
 const auth={Origin:baseURL!,Authorization:'Bearer '+token};
 expect((await request.post('/api/v1/leads',{headers:auth,data:{name:'Denied',email:'denied@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'}})).status()).toBe(403);
 expect((await request.post('/api/v1/auth/logout',{headers:auth,data:{}})).status()).toBe(200);
 expect((await request.get('/api/v1/me',{headers:auth})).status()).toBe(401);
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#login-panel')).toBeVisible();
 await login(page,'staff');await page.getByRole('button',{name:'Leads',exact:true}).click();await expect(page.locator('#status')).toHaveText('Lead list updated.');
 const f=page.locator('#create');await expect(f).toBeVisible();
 await f.locator('[name=name]').fill('Staff synthetic');await f.locator('[name=email]').fill('staff-lead@example.invalid');await f.locator('[name=phone]').fill('5550100');
 await f.getByRole('button',{name:'Create lead'}).click();await expect(page.locator('#status')).toHaveText('Lead created.');
 await page.reload();await expect(page.locator('#login-panel')).toBeVisible();await expect(page.locator('#workspace')).toBeHidden();
});

test('CRM lifecycle, persisted estimates, job scheduling and role boundaries through real Core',async({page,request,baseURL})=>{
 await login(page,'staff');
 await page.getByRole('button',{name:'Leads',exact:true}).click();await expect(page.locator('#status')).toHaveText('Lead list updated.');
 const form=page.locator('#create');await form.locator('[name=name]').fill('Operations synthetic customer');await form.locator('[name=email]').fill('operations@example.invalid');await form.locator('[name=phone]').fill('5550101');
 await form.locator('[name=city]').selectOption('Manchester');await form.locator('[name=service]').selectOption('Residential Cleaning');
 const create=page.waitForResponse(r=>r.url().endsWith('/api/v1/leads')&&r.request().method()==='POST');
 await form.getByRole('button',{name:'Create lead'}).click();const lead=(await (await create).json()).id;await expect(page.locator('#status')).toHaveText('Lead created.');
 await page.getByRole('button',{name:'CRM & operations'}).click();await expect(page.locator('#status')).toHaveText('Operations updated.');
 const action=async(cmd:string,id:number,dates?:[string,string])=>{
  await page.locator('#ops-command').selectOption(cmd);await page.locator('#ops-id').fill(String(id));
  if(dates){await page.locator('#ops-start').fill(dates[0]);await page.locator('#ops-end').fill(dates[1]);}
  const pending=page.waitForResponse(r=>r.url().includes('/api/v1/admin/')&&r.request().method()==='POST');
  await page.getByRole('button',{name:'Apply record action'}).click();const response=await pending;expect(response.ok()).toBe(true);
  const body=await response.json();await expect(page.locator('#status')).toHaveText('Record action completed. ID '+body.id);return body;
 };
 await action('contact',lead);const client=(await action('convert',lead)).client_id;
 await expect(page.locator('#ops-list')).toContainText('Operations synthetic customer');
 await page.getByRole('button',{name:'Estimate calculator'}).click();
 await page.getByRole('button',{name:'Calculate',exact:true}).click();await expect(page.locator('#estimate-output')).toContainText('$120');
 await page.locator('#estimate-lead').fill(String(lead));
 const saving=page.waitForResponse(r=>r.url().endsWith('/api/v1/admin/estimates')&&r.request().method()==='POST');
 await page.getByRole('button',{name:'Save estimate',exact:true}).click();const saved=await saving;expect(saved.status()).toBe(201);const eid=(await saved.json()).id;
 await expect(page.locator('#status')).toHaveText('Estimate saved. ID '+eid);
 await page.getByRole('button',{name:'CRM & operations'}).click();await expect(page.locator('#status')).toHaveText('Operations updated.');
 await action('request',eid);await action('accept',eid);const job=(await action('job',eid)).id;
 await action('schedule',job,['2027-01-10T09:00:00-05:00','2027-01-10T10:00:00-05:00']);
 await page.locator('#ops-kind').selectOption('jobs');await expect(page.locator('#status')).toHaveText('Operations updated.');
 await page.getByRole('button',{name:'View jobs '+job,exact:true}).click();await expect(page.locator('#ops-detail')).toContainText('scheduled');
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#login-panel')).toBeVisible();
 await expect(page.locator('#ops-list')).toBeEmpty();await expect(page.locator('#ops-detail')).toBeEmpty();
 await login(page,'viewer');await page.getByRole('button',{name:'CRM & operations'}).click();await expect(page.locator('#status')).toHaveText('Operations updated.');
 await expect(page.locator('#ops-action')).toBeHidden();await expect(page.locator('#ops-kind option[value=audit]')).toHaveAttribute('hidden','');
 await page.getByRole('button',{name:'View clients '+client,exact:true}).click();await expect(page.locator('#ops-detail')).toContainText('Operations synthetic customer');
 await page.locator('#ops-kind').selectOption('estimates');await expect(page.locator('#status')).toHaveText('Operations updated.');
 await page.getByRole('button',{name:'View estimates '+eid,exact:true}).click();await expect(page.locator('#ops-detail')).toContainText('12000');
 const loginResponse=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'viewer@example.invalid',password:passwords.viewer}});
 expect(loginResponse.status()).toBe(200);const auth={Origin:baseURL!,Authorization:'Bearer '+(await loginResponse.json()).token};
 expect((await request.post('/api/v1/admin/jobs/'+job+'/transition',{headers:auth,data:{expected_status:'scheduled',status:'active'}})).status()).toBe(403);
 expect((await request.get('/api/v1/admin/audit',{headers:auth})).status()).toBe(403);
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#login-panel')).toBeVisible();
 await login(page,'owner');await page.getByRole('button',{name:'CRM & operations'}).click();await expect(page.locator('#status')).toHaveText('Operations updated.');
 await page.locator('#ops-kind').selectOption('audit');await expect(page.locator('#status')).toHaveText('Operations updated.');
 await expect(page.locator('#ops-list')).toContainText('login');await expect(page.locator('#ops-list')).not.toContainText('operations@example.invalid');
});

test('private governance workflows through actual Core and persistent PostgreSQL',async({page,request,baseURL})=>{
 await login(page,'owner');
 const authResp=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'owner@example.invalid',password:passwords.owner}});
 expect(authResp.status()).toBe(200);const auth={Origin:baseURL!,Authorization:'Bearer '+(await authResp.json()).token};
 // Reuse the synthetic accepted estimate and scheduled job created by the prior real workflow.
 const jobs=await request.get('/api/v1/admin/jobs',{headers:auth});expect(jobs.ok()).toBe(true);
 const job=(await jobs.json()).items.find((j:{status:string})=>j.status==='scheduled');expect(job).toBeTruthy();
 const estimate=await request.get('/api/v1/admin/estimates/'+job.estimate_id,{headers:auth});expect(estimate.ok()).toBe(true);
 const er=await estimate.json();expect(er.status).toBe('accepted');const cid=er.client_id;
 await page.getByRole('button',{name:'Finance & governance'}).click();await expect(page.locator('#status')).toHaveText('Governance updated.');
 const select=async(kind:string)=>{await page.locator('#gov-kind').selectOption(kind);await expect(page.locator('#status')).toHaveText('Governance updated.');};
 const act=async(cmd:string,fields:Record<string,string>,expected=201)=>{
  await page.locator('#gov-command').selectOption(cmd);
  for(const [key,value] of Object.entries(fields)){const field=page.locator('#gov-field-'+key);if(await field.evaluate(el=>el.tagName==='SELECT'))await field.selectOption(value);else await field.fill(value);}
  await page.locator('#gov-confirm').check();
  const pending=page.waitForResponse(r=>r.url().includes('/api/v1/admin/governance/')&&r.request().method()==='POST');
  await page.getByRole('button',{name:'Apply governance action'}).click();const response=await pending;expect(response.status()).toBe(expected);
  const body=await response.json();await expect(page.locator('#status')).toHaveText('Governance action completed. ID '+body.id);return body;
 };
 await select('billing');
 const bill=await act('bill',{estimate_id:String(job.estimate_id)});expect(bill.total_cents).toBe(12000);
 await act('record',{id:String(bill.id),reason:'Synthetic record confirmation'},200);
 await select('billing-summary');await expect(page.locator('#gov-detail')).toContainText('12000');
 await act('void-recorded',{id:String(bill.id),reason:'Synthetic void confirmation'},200);
 await select('team');const member=await act('team-create',{display_name:'Synthetic crew',work_role:'Cleaner'});
 await select('assignments');await act('assign',{job_id:String(job.id),team_id:String(member.id),expected_team_id:''});
 await expect(page.locator('#gov-list')).toContainText('Job '+job.id);
 await select('content');const draft=await act('content-create',{slot:'about',title:'Synthetic preview',body:'Private draft, not published.'});
 await page.getByRole('button',{name:'View content '+draft.id,exact:true}).click();await expect(page.locator('#gov-detail')).toContainText('Private draft, not published.');
 await act('discard',{id:String(draft.id)},200);
 await select('consents');await act('consent',{client_id:String(cid),channel:'email',decision:'opt_in',reason:'Synthetic explicit consent'});
 await select('notifications');const notice=await act('notice',{client_id:String(cid),channel:'email',body:'Synthetic reminder draft.'});
 await act('consent',{client_id:String(cid),channel:'email',decision:'withdraw',reason:'Synthetic withdrawal'});
 await page.getByRole('button',{name:'View notifications '+notice.id,exact:true}).click();await expect(page.locator('#gov-detail')).toContainText('cancelled');
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#gov-detail')).toBeEmpty();await expect(page.locator('#gov-list')).toBeEmpty();
 await login(page,'staff');await page.getByRole('button',{name:'Finance & governance'}).click();await expect(page.locator('#status')).toHaveText('Governance updated.');
 await expect(page.locator('#gov-kind option[value=billing]')).toHaveAttribute('hidden','');
 await expect(page.locator('#gov-command option[value=content-create]')).toHaveCount(0);
 await select('notifications');await page.getByRole('button',{name:'View notifications '+notice.id,exact:true}).click();await expect(page.locator('#gov-detail')).toContainText('cancelled');
 await page.getByRole('button',{name:'Sign out'}).click();
 await login(page,'viewer');await page.getByRole('button',{name:'Finance & governance'}).click();await expect(page.locator('#status')).toHaveText('Governance updated.');
 await expect(page.locator('#gov-action')).toBeHidden();await expect(page.locator('#gov-kind option[value=consents]')).toHaveAttribute('hidden','');
 const viewer=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'viewer@example.invalid',password:passwords.viewer}});
 expect(viewer.status()).toBe(200);const va={Origin:baseURL!,Authorization:'Bearer '+(await viewer.json()).token};
 for(const path of ['billing','billing-summary','content','notifications','consents'])expect((await request.get('/api/v1/admin/governance/'+path,{headers:va})).status()).toBe(403);
 expect((await request.post('/api/v1/admin/governance/assignments',{headers:va,data:{job_id:job.id,team_id:member.id,expected_team_id:null}})).status()).toBe(403);
 await select('catalog');await expect(page.locator('#gov-detail')).toContainText('120');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
});

test('smart logistics private preview, role restrictions and no schedule mutation',async({page,request,baseURL})=>{
 const path='/api/v1/admin/logistics/';
 expect((await request.post(path+'context',{headers:{Origin:baseURL!},data:{}})).status()).toBe(401);
 await login(page,'owner');
 const loginResp=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'owner@example.invalid',password:passwords.owner}});
 expect(loginResp.status()).toBe(200);const auth={Origin:baseURL!,Authorization:'Bearer '+(await loginResp.json()).token};
 const post=async(path:string,data:object,code=200)=>{const r=await request.post('/api'+path,{headers:auth,data});expect(r.status()).toBe(code);return r.json();};
 const lead=await post('/v1/leads',{name:'Synthetic route client',email:'route-browser@example.invalid',phone:'5550100',city:'Nashua',service:'Residential Cleaning'},201);
 await post('/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'});
 await post('/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},201);
 const e=await post('/v1/admin/estimates',{lead_id:lead.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Nashua',estimated_price:120},201);
 await post('/v1/admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'});
 await post('/v1/admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'});
 const j=await post('/v1/admin/jobs',{estimate_id:e.id},201);
 await page.getByRole('button',{name:'Smart logistics'}).click();
 await page.locator('#log-job').fill(String(j.id));await page.locator('#log-date').fill('2091-01-10');await page.locator('#log-days').fill('3');
 await page.getByRole('button',{name:'Load schedule context'}).click();await expect(page.locator('#status')).toHaveText('Schedule context loaded.');
 await expect(page.locator('#log-context')).toContainText('25 labor minutes');
 await page.locator('#log-state').selectOption('NH');await page.locator('#log-cost').fill('70');
 for(const field of await page.locator('#log-legs input[id$="-minutes"]').all())await field.fill('30');
 for(const field of await page.locator('#log-legs input[id$="-miles"]').all())await field.fill('15');
 await page.getByRole('button',{name:'Recommend routes'}).click();await expect(page.locator('#status')).toHaveText('Route preview complete. No schedule changed.');
 await expect(page.locator('#log-result .log-option')).toHaveCount(3);
 await expect(page.locator('#log-result')).toContainText('Recommendations — not booked');
 const job=await request.get('/api/v1/admin/jobs/'+j.id,{headers:auth});expect(job.status()).toBe(200);expect((await job.json()).status).toBe('pending');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#log-result')).toBeEmpty();
 await login(page,'viewer');await expect(page.getByRole('button',{name:'Smart logistics',includeHidden:true})).toBeHidden();
 const vr=await request.post('/api/v1/auth/login',{headers:{Origin:baseURL!},data:{email:'viewer@example.invalid',password:passwords.viewer}});
 expect(vr.status()).toBe(200);const va={Origin:baseURL!,Authorization:'Bearer '+(await vr.json()).token};
 expect((await request.post(path+'context',{headers:va,data:{job_id:j.id,start_date:'2091-01-10',days:3}})).status()).toBe(403);
 expect((await request.post(path+'recommend',{headers:va,data:{}})).status()).toBe(403);
 expect((await request.post(path+'context',{headers:{...auth,Origin:'https://external.invalid'},data:{}})).status()).toBe(403);
});

test('service area settings: actual private gateway, manual locality and persisted limits',async({page,request,baseURL})=>{
 const origin=baseURL!;const root='/api/v1/admin/service-areas/';
 expect((await request.post(root+'states',{headers:{Origin:origin},data:{}})).status()).toBe(401);
 const auth=async(role:keyof typeof passwords)=>{const r=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:role+'@example.invalid',password:passwords[role]}});expect(r.status()).toBe(200);return {Origin:origin,Authorization:'Bearer '+(await r.json()).token};};
 const viewer=await auth('viewer'),staff=await auth('staff'),owner=await auth('owner');
 expect((await request.post(root+'states',{headers:viewer,data:{}})).status()).toBe(403);
 expect((await request.post(root+'manual',{headers:staff,data:{state:'NH',name:'Denied'}})).status()).toBe(403);
 await page.goto('/service-areas');await page.locator('#email').fill('owner@example.invalid');await page.locator('#password').fill(passwords.owner!);await page.getByRole('button',{name:'Sign in'}).click();
 await expect(page.locator('#workspace')).toBeVisible();
 await expect(page.locator('#state option')).toHaveCount(51);
 await page.locator('#state').selectOption('NH');await page.locator('#prefix').fill('Synthetic Coverage Town');
 await page.getByRole('button',{name:'Register typed locality (manual, unverified)'}).click();
 await expect(page.locator('#status')).toContainText('Manual locality registered');
 await page.getByRole('button',{name:'Use selected locality as base'}).click();
 await expect(page.locator('#base-state')).toHaveValue('NH');
 await page.locator('#base-lat').fill('43');await page.locator('#base-lon').fill('-71');
 await page.locator('#states').selectOption(['NH','MA']);await page.locator('#miles').fill('40');await page.locator('#minutes').fill('60');
 await page.getByRole('button',{name:'Save company policy'}).click();
 await expect(page.locator('#status')).toHaveText('Company policy saved in private lab.');
 const p=await request.post(root+'get',{headers:owner,data:{}});expect(p.status()).toBe(200);const policy=(await p.json()).policy;expect(policy.max_miles).toBe(40);expect(policy.states).toEqual(expect.arrayContaining(['NH','MA']));
 const input={state:'NH',locality_key:policy.base_key,team_id:null,destination_lat:null,destination_lon:null,road_out_miles:40,road_in_miles:40,out_minutes:60,in_minutes:60};
 const evaluate=async(data:object)=>{const r=await request.post(root+'evaluate',{headers:staff,data});expect(r.status()).toBe(200);return r.json();};
 expect((await evaluate(input)).decision).toBe('within_supplied_inputs_only');
 expect((await evaluate({...input,road_in_miles:null})).decision).toBe('manual_review_road_distance');
 expect((await evaluate({...input,road_in_miles:41})).decision).toBe('outside_miles');
 expect((await request.post(root+'get',{headers:{...owner,Origin:'https://external.invalid'},data:{}})).status()).toBe(403);
 for(const width of [320,390,768,1280]){
  await page.setViewportSize({width,height:900});
  const overflow=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,offenders:Array.from(document.querySelectorAll('body *')).filter(e=>{const r=e.getBoundingClientRect();return r.width>0&&(r.right>innerWidth+1||r.left<-1);}).map(e=>e.tagName+(e.id?'#'+e.id:'')).slice(0,12)}));
  expect(overflow.scroll,JSON.stringify(overflow)).toBeLessThanOrEqual(width+1);
  const key=await page.locator('#key').evaluate(e=>({scroll:e.scrollWidth,client:e.clientWidth}));
  expect(key.scroll,'Full locality key must wrap at '+width).toBeLessThanOrEqual(key.client+1);
  await expect(page.locator('#manual')).toBeVisible();await expect(page.locator('#policy button')).toBeVisible();
 }
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#workspace')).toBeHidden();
 await expect(page.locator('#base-key')).toBeEmpty();await expect(page.locator('#base-lat')).toBeEmpty();
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
});

test('live tracking: real gateway, assigned contractor, consent, arrival and revocation',async({page,request,baseURL})=>{
 const origin=baseURL!;
 const login=async(role:keyof typeof passwords)=>{const r=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:role+'@example.invalid',password:passwords[role]}});expect(r.status()).toBe(200);return (await r.json()).token as string;};
 const owner=await login('owner'),viewer=await login('viewer');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post('/api/v1/'+path,{headers:{Origin:origin,Authorization:'Bearer '+token},data});expect(r.status()).toBe(code);return r.json();};
 const lead=await post('leads',{name:'Synthetic tracking client',email:'track-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
 await post('admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},owner);
 await post('admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},owner,201);
 const e=await post('admin/estimates',{lead_id:lead.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
 await post('admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},owner);
 await post('admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
 const j=await post('admin/jobs',{estimate_id:e.id},owner,201);
 const team=await post('admin/governance/team',{display_name:'Synthetic tracking contractor',work_role:'Contractor'},owner,201);
 await post('admin/governance/assignments',{job_id:j.id,team_id:team.id,expected_team_id:null},owner,201);
 const zoned=(time:number)=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(new Date(time)).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute+':'+p.second+p.timeZoneName.replace('GMT','');};
 await post('admin/jobs/'+j.id+'/schedule',{expected_status:'pending',starts_at:zoned(Date.now()-600000),ends_at:zoned(Date.now()+7200000),timezone:'America/New_York'},owner);
 const coverageBefore=await post('admin/service-areas/get',{},owner);expect(coverageBefore.policy.max_miles).toBe(40);
 // Public Manchester city-center test coordinate; not a real customer's location.
 const lat=42.9956,lon=-71.4548;
 const issue={job_id:j.id,dest_lat:lat,dest_lon:lon};
 await post('tracking/issue',issue,viewer,403);
 const keys=await post('tracking/issue',issue,owner,201);
 expect(keys.cleaner_token).not.toBe(keys.customer_token);
 for(const token of [keys.cleaner_token,keys.customer_token]){const denied=await request.post('/api/v1/admin/service-areas/get',{headers:{Origin:origin,Authorization:'Bearer '+token},data:{}});expect(denied.status()).toBe(401);}
 const external:string[]=[];page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});
 let blocked=0;const blockMap=async(route:any)=>{blocked++;await route.abort();};
 await page.route('**/tracking-map/**',blockMap);
 await page.goto('/tracking');await page.locator('#token').fill(keys.customer_token);await page.getByRole('button',{name:'Open tracking'}).click();
 await expect(page.locator('#status')).toHaveText('Scheduled');
 await expect(page.locator('#position')).toBeEmpty();await expect(page.locator('#eta')).toBeEmpty();
 await post('tracking/cleaner',{event:'start',consent:false},keys.cleaner_token,409);
 await post('tracking/cleaner',{event:'start',consent:true},keys.cleaner_token);
 const far={lat:42.7654,lon:-71.4676,accuracy_m:10,observed_at:Math.floor(Date.now()/1000)-2};
 const sent=await post('tracking/cleaner',{event:'position',...far},keys.cleaner_token);expect(sent.eta_minutes).toBeNull();
 const cv=await post('tracking/customer',{},keys.customer_token);
 expect(cv.eta_minutes).toBeGreaterThan(0);expect(cv.eta_minutes).toBeLessThan(60);expect(cv.eta_road_miles).toBeGreaterThan(10);expect(cv.eta_road_miles).toBeLessThan(40);
 expect(cv.eta_source).toBe('local_osrm_car_profile');expect(cv.eta_traffic_live).toBe(false);
 expect(cv.eta_valid_for_seconds).toBeGreaterThan(0);expect(cv.eta_valid_for_seconds).toBeLessThanOrEqual(10);
 expect(Math.abs(Date.parse(cv.eta_arrival_at)-Date.now()-cv.eta_minutes*60000)).toBeLessThan(5000);
 const ov=await post('tracking/owner',{job_id:j.id},owner);expect(ov.eta_minutes).toBe(cv.eta_minutes);
 await expect(page.locator('#eta')).toContainText('Estimated arrival:',{timeout:12000});
 await expect(page.locator('#eta')).toContainText('no live traffic');
 // Network loss while a previous estimate exists: UI must expire it, not preserve it.
 const hold=async(route:any)=>{await route.abort();};
 await page.route('**/api/v1/tracking/customer',hold);
 await expect(page.locator('#eta')).toBeEmpty({timeout:12000});
 await page.unroute('**/api/v1/tracking/customer',hold);
 const fix={lat,lon,accuracy_m:10,observed_at:Math.floor(Date.now()/1000)};
 await post('tracking/cleaner',{event:'position',...fix},keys.cleaner_token);
 await expect(page.locator('#status')).toHaveText('Approaching',{timeout:12000});
 await expect(page.locator('#position')).toContainText('42.99560');
 await expect.poll(()=>blocked).toBeGreaterThan(0);
 await expect(page.locator('#map')).toBeHidden();
 await page.unroute('**/tracking-map/**',blockMap);
 await expect(page.locator('#map')).toBeVisible({timeout:15000});
 await expect(page.locator('#map-note')).toContainText('US Census Bureau TIGER/Line 2026');
 await expect(page.locator('#map-note')).toContainText('no street labels or route overlay');
 const roadPixels=await page.locator('#map').evaluate((e:HTMLCanvasElement)=>{const a=e.getContext('2d')!.getImageData(0,0,512,320).data;let count=0;for(let i=0;i<a.length;i+=4){const x=(i/4)%512,y=Math.floor(i/4/512);if(Math.hypot(x-256,y-160)>60&&a[i]===a[i+1]&&a[i+1]===a[i+2]&&a[i]>=80&&a[i]<200)count++;}return count;});
 expect(roadPixels).toBeGreaterThan(50);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await expect(page.locator('#map')).toBeVisible({timeout:12000});
 await post('tracking/cleaner',{event:'arrive',...fix},keys.cleaner_token);
 await expect(page.locator('#status')).toHaveText('Arrived near your home',{timeout:12000});
 await expect(page.locator('#position')).toBeEmpty();await expect(page.locator('#map')).toBeHidden();await expect(page.locator('#eta')).toBeEmpty();
 expect(await page.locator('#map').evaluate((e:HTMLCanvasElement)=>e.getContext('2d')!.getImageData(256,160,1,1).data[3])).toBe(0);
 await post('tracking/cleaner',{event:'begin'},keys.cleaner_token);
 await post('tracking/cleaner',{event:'complete'},keys.cleaner_token);
 await expect(page.locator('#status')).toHaveText('Service completed',{timeout:12000});
 await post('tracking/revoke',{job_id:j.id},owner);
 await expect(page.locator('#status')).toContainText('Tracking unavailable',{timeout:12000});
 await page.getByRole('button',{name:'Stop viewing'}).click();
 await expect(page.locator('#token')).toBeEmpty();await expect(page.locator('#position')).toBeEmpty();await expect(page.locator('#eta')).toBeEmpty();
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
 expect((await request.get('/tracking-map/14/1/1.png')).status()).toBe(404);
 await expect(page.locator('#map')).toBeHidden();expect(external).toEqual([]);
 const tile=(lat:number,lon:number)=>{const n=2**14;return '/tracking-map/14/'+Math.floor((lon+180)/360*n)+'/'+Math.floor((1-Math.asinh(Math.tan(lat*Math.PI/180))/Math.PI)/2*n)+'.png';};
 for(const path of [tile(lat,lon),tile(42.3601,-71.0589)]){const r=await request.get(path);expect(r.status()).toBe(200);expect(r.headers()['content-type']).toContain('image/png');expect(r.headers()['x-map-attribution']).toContain('TIGER/Line 2026');expect(r.headers()['cache-control']).toBe('no-store');const bytes=await r.body();expect(bytes.subarray(0,8).toString('hex')).toBe('89504e470d0a1a0a');expect(bytes.readUInt32BE(16)).toBe(256);expect(bytes.readUInt32BE(20)).toBe(256);}
 const path=tile(lat,lon);expect((await request.get(path+'?gps=forbidden')).status()).toBe(405);expect((await request.post(path)).status()).toBe(405);expect((await request.get(path,{headers:{Origin:'https://external.invalid'}})).status()).toBe(403);expect((await request.get(path,{headers:{'Sec-Fetch-Site':'cross-site'}})).status()).toBe(403);expect((await request.get('/tracking-map/14/16384/1.png')).status()).toBe(404);expect((await request.get('/manifest.json')).status()).toBe(404);
 expect(await post('admin/service-areas/get',{},owner)).toEqual(coverageBefore);
 expect((await request.get('/tracking.css')).status()).toBe(200);
 expect((await request.get('/service-areas')).status()).toBe(200);
});


test('local road routing: actual OSRM, coverage, protected server matrix and private preview',async({page,request,baseURL})=>{
 const origin=baseURL!,root='/api/v1/admin/logistics/',areas='/api/v1/admin/service-areas/';
 const auth=async(role:keyof typeof passwords)=>{const r=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:role+'@example.invalid',password:passwords[role]}});expect(r.status()).toBe(200);return {Origin:origin,Authorization:'Bearer '+(await r.json()).token};};
 const owner=await auth('owner'),viewer=await auth('viewer');
 const post=async(path:string,data:object,code=200,headers=owner)=>{const r=await request.post(path,{headers,data});expect(r.status()).toBe(code);return r.json();};
 const old=(await post(areas+'get',{})).policy;
 expect(old).not.toBeNull();
 const policy={base_state:'NH',base_key:old.base_key,base_lat:42.9956,base_lon:-71.4548,states:['NH','MA'],included:[],excluded:[],mode:'road',max_miles:40,max_minutes:60,expected_revision:old.revision};
 await post(areas+'save',policy);
 const lead=await post('/api/v1/leads',{name:'Synthetic routing client',email:'osrm-browser@example.invalid',phone:'5550100',city:'Nashua',service:'Residential Cleaning'},201);
 await post('/api/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'});
 await post('/api/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},201);
 const estimate=await post('/api/v1/admin/estimates',{lead_id:lead.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Nashua',estimated_price:120},201);
 await post('/api/v1/admin/estimates/'+estimate.id+'/transition',{expected_status:'draft',status:'requested'});
 await post('/api/v1/admin/estimates/'+estimate.id+'/transition',{expected_status:'requested',status:'accepted'});
 const j=await post('/api/v1/admin/jobs',{estimate_id:estimate.id},201);
 const payload={job_id:j.id,start_date:'2092-01-10',days:3};
 const c=await post(root+'context',payload);expect(c.road_routing_available).toBe(true);
 const planning={state:'NH',work_start:480,work_end:1020,lunch_start:720,lunch_end:750,buffer_minutes:10,cost_cents_per_mile:70,locality_key:null,road_points:[{job_id:j.id,lat:42.7654,lon:-71.4676}]};
 const input={...payload,context_revision:c.context_revision,planning};
 const result=await post(root+'recommend',input);
 expect(result.mode).toBe('local_osrm_estimate');expect(result.traffic_live).toBe(false);expect(result.booking_authorized).toBe(false);expect(result.schedule_modified).toBe(false);
 expect(result.legs).toHaveLength(2);expect(result.service_area).toBe('within_supplied_inputs_only');expect(result.recommendations).toHaveLength(3);
 for(const l of result.legs){expect(l.minutes).toBeGreaterThan(0);expect(l.tenths_mile).toBeGreaterThan(100);expect(l.tenths_mile).toBeLessThan(400);}
 await post(root+'recommend',{...input,planning:{...planning,legs:[]}},400);
 await post(root+'recommend',{...input,planning:{...planning,road_points:[]}},400);
 await post(root+'recommend',{...input,planning:{...planning,road_points:[{job_id:j.id,lat:42.4,lon:-70.0}]}},503);
 await post(root+'recommend',{...input,context_revision:'stale'},409);
 await post(root+'recommend',input,403,viewer);
 expect((await request.get('/table/v1/driving/-71,43;-70,43')).status()).toBe(404);
 await login(page,'owner');await page.getByRole('button',{name:'Smart logistics'}).click();
 await page.locator('#log-job').fill(String(j.id));await page.locator('#log-date').fill(payload.start_date);await page.locator('#log-days').fill('3');
 await page.getByRole('button',{name:'Load schedule context'}).click();await expect(page.locator('#status')).toHaveText('Schedule context loaded.');
 await page.locator('#log-state').selectOption('NH');await page.locator('#log-cost').fill('70');
 await page.locator('#log-travel-source').selectOption('road');await expect(page.locator('#log-legs')).toBeHidden();
 await page.locator('#log-road-'+j.id+'-lat').fill('42.7654');await page.locator('#log-road-'+j.id+'-lon').fill('-71.4676');
 await page.getByRole('button',{name:'Recommend routes'}).click();await expect(page.locator('#status')).toHaveText('Route preview complete. No schedule changed.');
 await expect(page.locator('#log-result')).toContainText('OpenStreetMap / OSRM car-profile estimate; no live traffic');await expect(page.locator('#log-result .log-option')).toHaveCount(3);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 const job=await request.get('/api/v1/admin/jobs/'+j.id,{headers:owner});expect(job.status()).toBe(200);expect((await job.json()).status).toBe('pending');
 await page.getByRole('button',{name:'Sign out'}).click();await expect(page.locator('#log-road-points')).toBeEmpty();await expect(page.locator('#log-result')).toBeEmpty();
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
});

test('customer portal: private identity, isolation, pending registration, revocation and responsive UI',async({page,request,baseURL})=>{
 const origin=baseURL!,root='/api/v1/customer-portal/',admin='/api/v1/admin/customer-portal/';
 const lr=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:'owner@example.invalid',password:passwords.owner}});expect(lr.status()).toBe(200);
 const owner=(await lr.json()).token;
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status()).toBe(code);return r.json();};
 const clients:number[]=[];
 for(const name of ['Portal browser A','Portal browser B']){
  const l=await post('/api/v1/leads',{name,email:'portal-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
  await post('/api/v1/admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},owner);
  const c=await post('/api/v1/admin/leads/'+l.id+'/convert',{expected_status:'contacted'},owner,201);clients.push(c.client_id);
 }
 const profile={label:'Synthetic portal property',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:[],preferences:[]};
 const {randomUUID}=await import('node:crypto');
 for(const client_id of clients)await post('/api/v1/admin/home-dna/create',{client_id,request_key:randomUUID(),profile:{...profile,label:client_id===clients[0]?'Portal browser home A':'Portal browser home B'}},owner,201);
 const a=await post(admin+'issue',{client_id:clients[0]},owner,201),b=await post(admin+'issue',{client_id:clients[1]},owner,201);
 const bt=(await post(root+'login',{credential:b.credential},'')).token;
 await post(root+'me',{},owner,401);await post('/api/v1/admin/home-dna/list',{client_id:clients[0],after_id:0,limit:25},bt,401);
 expect((await request.post(root+'login',{headers:{Origin:'https://external.invalid'},data:{credential:a.credential}})).status()).toBe(403);
 const external:string[]=[];const errors:string[]=[];page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});page.on('pageerror',e=>errors.push(e.message));
 await page.goto('/customer-portal');await page.getByLabel('Private access credential').fill(a.credential);await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page.locator('#status')).toHaveText('Dashboard updated.');
 await expect(page.locator('#properties')).toContainText('Portal browser home A');await expect(page.locator('#properties')).not.toContainText('Portal browser home B');
 await expect(page.locator('#credential')).toHaveValue('');
 await page.getByLabel('New property nickname (no address or access code)').fill('Second home');
 await page.getByRole('button',{name:'Request property registration'}).click();
 await expect(page.locator('#status')).toHaveText('Request saved for review. No booking confirmed.');
 await expect(page.locator('#requests')).toContainText('Second home');await expect(page.locator('#requests')).toContainText('Pending review');
 expect((await post(root+'requests',{after_id:0,limit:25},bt)).items).toEqual([]);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
 await post(admin+'revoke',{account_id:a.account_id},owner);
 await page.getByRole('button',{name:'Refresh dashboard'}).click();await expect(page.locator('#login')).toBeVisible();await expect(page.locator('#properties')).toBeEmpty();await expect(page.locator('#requests')).toBeEmpty();
 expect(external).toEqual([]);expect(errors).toEqual([]);
});

test('professional portal: assigned schedule, offline persistence and replay, PWA shell, private data and revocation',async({page,context,request,baseURL})=>{
 const origin=baseURL!,root='/api/v1/professional-portal/',admin='/api/v1/admin/professional-portal/';
 const lr=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:'owner@example.invalid',password:passwords.owner}});expect(lr.status()).toBe(200);const owner=(await lr.json()).token;
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status()).toBe(code);return r.json();};
 const teams:number[]=[],jobs:number[]=[];
 const zoned=(time:number)=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(new Date(time)).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute+':'+p.second+p.timeZoneName.replace('GMT','');};
 for(let i=0;i<2;i++){
  const l=await post('/api/v1/leads',{name:'Professional browser '+i,email:'professional-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
  await post('/api/v1/admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},owner);await post('/api/v1/admin/leads/'+l.id+'/convert',{expected_status:'contacted'},owner,201);
  const e=await post('/api/v1/admin/estimates',{lead_id:l.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
  await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},owner);await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
  const j=await post('/api/v1/admin/jobs',{estimate_id:e.id},owner,201);jobs.push(j.id);
  const t=await post('/api/v1/admin/governance/team',{display_name:'Professional browser '+i,work_role:'Contractor'},owner,201);teams.push(t.id);
  await post('/api/v1/admin/governance/assignments',{job_id:j.id,team_id:t.id,expected_team_id:null},owner,201);
  const start=Date.now()+(4+i*2)*3600000;
  await post('/api/v1/admin/jobs/'+j.id+'/schedule',{expected_status:'pending',starts_at:zoned(start),ends_at:zoned(start+3600000),timezone:'America/New_York'},owner);
 }
 const a=await post(admin+'issue',{team_id:teams[0]},owner,201),b=await post(admin+'issue',{team_id:teams[1]},owner,201);
 const bt=(await post(root+'login',{credential:b.credential},'')).token;
 expect((await post(root+'schedule',{after_id:0,limit:25},bt)).items.map((x:any)=>x.id)).toEqual([jobs[1]]);
 await post(root+'me',{},owner,401);await post('/api/v1/customer-portal/me',{},bt,401);
 expect((await request.post(root+'login',{headers:{Origin:'https://external.invalid'},data:{credential:a.credential}})).status()).toBe(403);
 const external:string[]=[],errors:string[]=[];page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});page.on('pageerror',e=>errors.push(e.message));
 await page.goto('/professional-portal');await page.getByLabel('Professional access credential').fill(a.credential);await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page.locator('#status')).toHaveText('Schedule updated.');
 await expect(page.getByRole('button',{name:'Open service #'+jobs[0],exact:true})).toBeVisible();await expect(page.getByRole('button',{name:'Open service #'+jobs[1],exact:true})).toHaveCount(0);
 await expect.poll(()=>page.evaluate(()=>!!navigator.serviceWorker.controller)).toBe(true);
 const cache=await page.evaluate(async()=>{const c=await caches.open('lirocha-professional-shell-v1');return (await c.keys()).map(x=>new URL(x.url).pathname).sort();});
 expect(cache).toEqual(['/professional-offline.js','/professional-portal','/professional-portal.js','/professional.webmanifest','/style.css']);
 const mf=await request.get('/professional.webmanifest');expect(mf.status()).toBe(200);expect((await mf.json()).scope).toBe('/professional-portal');expect((await request.get('/professional-icon.svg')).status()).toBe(200);
 await page.getByRole('button',{name:'Open service #'+jobs[0],exact:true}).click();
 await expect(page.getByRole('button',{name:'Check my location'})).toBeDisabled();
 const date=new Date(Date.now()+2*86400000).toISOString().slice(0,10);
 await context.setOffline(true);await expect(page.locator('#connection')).toContainText('Offline');
 await page.getByLabel('From date').fill(date);await page.getByLabel('Through date').fill(date);await page.getByRole('button',{name:'Record availability'}).click();
 await expect(page.locator('#queue')).toHaveText('1 pending event');await expect(page.locator('#status')).toContainText('synchronization pending');
 const rows=await page.evaluate(async()=>{const db=await new Promise<IDBDatabase>((resolve,reject)=>{const r=indexedDB.open('lirocha-professional-queue-v1',1);r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);});try{return await new Promise<any[]>((resolve,reject)=>{const q=db.transaction('events').objectStore('events').getAll();q.onsuccess=()=>resolve(q.result);q.onerror=()=>reject(q.error);});}finally{db.close();}});
 expect(rows).toHaveLength(1);expect(Object.keys(rows[0].event).sort()).toEqual(['assignment_version','available_from','available_until','code','job_id','kind','observed_at','request_key']);expect(JSON.stringify(rows)).not.toContain(a.credential);
 expect((await post(admin+'events',{team_id:teams[0],after_id:0,limit:25},owner)).items).toEqual([]);
 // Offline reload serves only the static shell; never restores credentials or private dashboard.
 await page.reload();await expect(page.getByLabel('Professional access credential')).toBeVisible();await expect(page.locator('#workspace')).toBeHidden();await expect(page.locator('#jobs')).toBeEmpty();
 await context.setOffline(false);await page.getByLabel('Professional access credential').fill(a.credential);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#queue')).toHaveText('1 pending event');
 await page.getByRole('button',{name:'Sync pending events'}).click();await expect(page.locator('#queue')).toHaveText('0 pending events');await expect(page.locator('#status')).toContainText('synchronized');
 const events=(await post(admin+'events',{team_id:teams[0],after_id:0,limit:25},owner)).items;expect(events).toHaveLength(1);expect(events[0].kind).toBe('availability');
 await page.getByRole('button',{name:'Sync pending events'}).click();await expect(page.locator('#status')).toContainText('synchronized');expect((await post(admin+'events',{team_id:teams[0],after_id:0,limit:25},owner)).items).toHaveLength(1);
 expect((await post(admin+'events',{team_id:teams[1],after_id:0,limit:25},owner)).items).toEqual([]);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
 await post(admin+'revoke',{account_id:a.account_id},owner);await page.getByRole('button',{name:'Refresh schedule'}).click();await expect(page.locator('#login')).toBeVisible();await expect(page.locator('#jobs')).toBeEmpty();
 expect(external).toEqual([]);expect(errors).toEqual([]);
});

test('quality intelligence: supervisor checklist, professional correction, customer consent and published rating',async({page,context,request,baseURL})=>{
 page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
 const checkpoint=(name:string)=>console.log('[quality browser] '+name);
 const origin=baseURL!,ad='/api/v1/admin/quality/',pr='/api/v1/professional-portal/quality/',cu='/api/v1/customer-portal/quality/';
 const lr=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:'owner@example.invalid',password:passwords.owner}});expect(lr.status()).toBe(200);const owner=(await lr.json()).token;
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const {randomUUID}=await import('node:crypto');
 const l=await post('/api/v1/leads',{name:'Synthetic quality browser',email:'quality-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
 await post('/api/v1/admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},owner);const c=await post('/api/v1/admin/leads/'+l.id+'/convert',{expected_status:'contacted'},owner,201);
 const e=await post('/api/v1/admin/estimates',{lead_id:l.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
 await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},owner);await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
 const j=await post('/api/v1/admin/jobs',{estimate_id:e.id},owner,201);
 const t=await post('/api/v1/admin/governance/team',{display_name:'Synthetic quality professional',work_role:'Contractor'},owner,201);
 await post('/api/v1/admin/governance/assignments',{job_id:j.id,team_id:t.id,expected_team_id:null},owner,201);
 const zoned=(time:number)=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(new Date(time)).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute+':'+p.second+p.timeZoneName.replace('GMT','');};
 await post('/api/v1/admin/jobs/'+j.id+'/schedule',{expected_status:'pending',starts_at:zoned(Date.now()-4*3600000),ends_at:zoned(Date.now()-3*3600000),timezone:'America/New_York'},owner);
 const profile={label:'Synthetic quality property',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:['no_bleach'],preferences:[]};
 checkpoint('synthetic service and assignment prepared');
 const h=await post('/api/v1/admin/home-dna/create',{client_id:c.client_id,request_key:randomUUID(),profile},owner,201);
 const a=await post('/api/v1/admin/professional-portal/issue',{team_id:t.id},owner,201),b=await post('/api/v1/admin/customer-portal/issue',{client_id:c.client_id},owner,201);
 const errors:string[]=[],external:string[]=[];const watch=(p:typeof page)=>{p.on('pageerror',x=>errors.push(x.message));p.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});};watch(page);
 checkpoint('owner login');
 await page.goto('/quality');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Inspections loaded.');
 await page.getByLabel('Service ID').fill(String(j.id));await page.getByLabel('Property ID').fill(String(h.id));await page.getByRole('button',{name:'Create inspection',exact:true}).click();await expect(page.locator('#status')).toHaveText('Inspection created.');
 const inspection=(await post(ad+'list',{after_id:0,limit:25},owner)).items.find((i:any)=>i.job_id===j.id);expect(inspection).toBeTruthy();const id=inspection.id;
 checkpoint('owner inspection created');
 const cp=await context.newPage(),pp=await context.newPage();for(const p of [cp,pp]){p.setDefaultTimeout(10000);p.setDefaultNavigationTimeout(15000);watch(p);}
 // The portals rebuild the list only after the authenticated response is parsed.
 // A previous button can remain visible during refresh. Wait for its replacement.
 const openQuality=async(p:typeof page,role:'customer'|'professional')=>{
  const button=p.getByRole('button',{name:'Open quality inspection #'+id,exact:true});
  const old=await button.count()?await button.elementHandle():null;
  const listResponse=p.waitForResponse(r=>r.url().endsWith('/'+role+'-portal/quality/list')&&r.request().method()==='POST',{timeout:10000});
  await p.getByRole('button',{name:'Load quality inspections',exact:true}).click();
  const response=await listResponse;expect(response.status(),'quality '+role+' list').toBe(200);
  expect((await response.json()).items.some((item:any)=>item.id===id),'inspection returned by authenticated list').toBe(true);
  if(old){try{await p.waitForFunction(el=>!el.isConnected,old,{timeout:10000});}finally{await old.dispose();}}
  await expect(button).toBeVisible();await expect(p.locator('#quality-detail')).toBeEmpty();
  const getResponse=p.waitForResponse(r=>r.url().endsWith('/'+role+'-portal/quality/get')&&r.request().method()==='POST',{timeout:10000});
  await button.click();const detailResponse=await getResponse;expect(detailResponse.status(),'quality '+role+' detail').toBe(200);
  await expect(p.locator('#quality-detail')).not.toBeEmpty();
  return detailResponse.json();
 };
 try{
  checkpoint('customer login and consent');
  await cp.goto('/customer-portal');await cp.getByLabel('Private access credential').fill(b.credential);await cp.getByRole('button',{name:'Sign in',exact:true}).click();await expect(cp.locator('#status')).toHaveText('Dashboard updated.');
  await openQuality(cp,'customer');await expect(cp.locator('#quality-detail')).toContainText('Results have not been published.');
  await cp.getByRole('button',{name:'Allow synthetic evidence'}).click();await expect(cp.locator('#quality-detail')).toContainText('Synthetic evidence consent active.');
  checkpoint('professional login and self-check');
  await pp.goto('/professional-portal');await pp.getByLabel('Professional access credential').fill(a.credential);await pp.getByRole('button',{name:'Sign in',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Schedule updated.');
  await openQuality(pp,'professional');
  await pp.getByRole('button',{name:'Complete safety',exact:true}).click();await expect(pp.locator('#quality-detail')).toContainText('done');
  checkpoint('professional evidence submission');
  const evidenceResponse=pp.waitForResponse(r=>r.url().endsWith('/professional-portal/quality/event')&&r.request().method()==='POST',{timeout:10000});await pp.getByRole('button',{name:'Record synthetic evidence safety',exact:true}).click();expect((await evidenceResponse).status()).toBe(201);await expect(pp.locator('#status')).toHaveText('Quality record saved.');
  checkpoint('owner evidence retrieval');
  await page.getByRole('button',{name:'Refresh inspections'}).click();await expect(page.locator('#status')).toHaveText('Inspections loaded.');await expect(page.locator('#summary')).toContainText('Evidence consent active');
  const evidenceButton=page.getByRole('button',{name:/^View synthetic evidence /});await expect(evidenceButton).toHaveCount(1);await evidenceButton.click();await expect(page.locator('#preview img')).toBeVisible();expect(await page.locator('#preview img').evaluate((im:HTMLImageElement)=>im.complete&&im.naturalWidth===96)).toBe(true);
  checkpoint('owner failed assessment');
  await page.getByLabel('Reason for safety',{exact:true}).selectOption('safety');await page.getByRole('button',{name:'Fail safety',exact:true}).click();await expect(page.locator('#tasks')).toContainText('Correction: open');
  checkpoint('professional correction');
  await openQuality(pp,'professional');await pp.getByRole('button',{name:'Claim correction safety',exact:true}).click();await expect(pp.locator('#quality-detail')).toContainText('Correction: claimed');
  checkpoint('owner verification');
  await page.getByRole('button',{name:'Refresh inspections'}).click();await expect(page.locator('#status')).toHaveText('Inspections loaded.');await page.getByRole('button',{name:'Verify corrected safety',exact:true}).click();await expect(page.locator('#tasks')).toContainText('Correction: resolved');
  const details=await post(ad+'get',{inspection_id:id},owner);
  checkpoint('owner remaining checklist assessments');
  for(const task of details.items)if(task.key!=='safety'){const button=page.getByRole('button',{name:'Pass '+task.key,exact:true});const response=page.waitForResponse(r=>r.url().endsWith('/admin/quality/event')&&r.request().method()==='POST',{timeout:10000});await button.click();expect((await response).status()).toBe(201);await expect(button).toHaveCount(0);await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');await expect(page.locator('#status')).toHaveText('Quality record saved.');}
  checkpoint('finalization and publication');
  await expect(page.getByRole('button',{name:'Finalize inspection'})).toBeEnabled();const finalResponse=page.waitForResponse(r=>r.url().endsWith('/admin/quality/event')&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:'Finalize inspection'}).click();expect((await finalResponse).status(),'finalization POST').toBe(201);await expect(page.locator('#summary')).toContainText('Score 100');await expect(page.locator('#status')).toHaveText('Quality record saved.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
  await post('/api/v1/admin/jobs/'+j.id+'/transition',{expected_status:'scheduled',status:'active'},owner);await post('/api/v1/admin/jobs/'+j.id+'/transition',{expected_status:'active',status:'completed'},owner);
  const publishResponse=page.waitForResponse(r=>r.url().endsWith('/admin/quality/event')&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:'Publish customer result'}).click();expect((await publishResponse).status(),'publication POST').toBe(201);await expect(page.locator('#status')).toHaveText('Quality record saved.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
  checkpoint('customer feedback and consent withdrawal');
  await openQuality(cp,'customer');await expect(cp.locator('#quality-detail')).toContainText('Quality score: 100/100');
  await cp.getByLabel('Service rating',{exact:true}).selectOption('5');await cp.getByRole('button',{name:'Submit service rating'}).click();await expect(cp.locator('#quality-detail')).toContainText('Your rating: 5/5');
  await cp.getByRole('button',{name:'Withdraw synthetic evidence consent'}).click();await expect(cp.locator('#quality-detail')).toContainText('No evidence consent.');
  await page.getByRole('button',{name:'Refresh inspections'}).click();await expect(page.locator('#status')).toHaveText('Inspections loaded.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');await expect(page.locator('#preview')).toBeEmpty();await expect(page.locator('#evidence')).toBeEmpty();
  checkpoint('dashboard and responsive validation');
  await page.getByRole('button',{name:'Load quality indicators'}).click();await expect(page.locator('#indicators')).toContainText('Customer satisfaction: 5');
  for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
  checkpoint('revocation checks');
  await post('/api/v1/admin/customer-portal/revoke',{account_id:b.account_id},owner);await cp.getByRole('button',{name:'Load quality inspections'}).click();await expect(cp.locator('#login')).toBeVisible();await expect(cp.locator('#quality-detail')).toBeEmpty();
  await post('/api/v1/admin/professional-portal/revoke',{account_id:a.account_id},owner);await pp.getByRole('button',{name:'Load quality inspections'}).click();await expect(pp.locator('#login')).toBeVisible();await expect(pp.locator('#quality-detail')).toBeEmpty();
  expect(external).toEqual([]);expect(errors).toEqual([]);
 }catch(e){console.log('[quality browser] safe status owner='+await page.locator('#status').textContent({timeout:1000}).catch(()=>'<unavailable>')+' customer='+await cp.locator('#status').textContent({timeout:1000}).catch(()=>'<unavailable>')+' professional='+await pp.locator('#status').textContent({timeout:1000}).catch(()=>'<unavailable>'));throw e;}finally{await cp.close();await pp.close();}
});

test('finance intelligence: synthetic invoice, receipt, bill, reversal, reconciliation and export',async({page,request,baseURL})=>{
 page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
 const origin=baseURL!,ad='/api/v1/admin/finance/';
 const login=async(role:keyof typeof passwords)=>{const r=await request.post('/api/v1/auth/login',{headers:{Origin:origin},data:{email:role+'@example.invalid',password:passwords[role]}});expect(r.status()).toBe(200);return (await r.json()).token;};
 const owner=await login('owner'),staff=await login('staff');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const {randomUUID}=await import('node:crypto');
 const checkpoint=(s:string)=>console.log('[finance browser] '+s);
 const l=await post('/api/v1/leads',{name:'Synthetic finance browser',email:'finance-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
 await post('/api/v1/admin/leads/'+l.id+'/transition',{expected_status:'new',status:'contacted'},owner);const c=await post('/api/v1/admin/leads/'+l.id+'/convert',{expected_status:'contacted'},owner,201);
 const e=await post('/api/v1/admin/estimates',{lead_id:l.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
 await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},owner);await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
 const j=await post('/api/v1/admin/jobs',{estimate_id:e.id},owner,201);
 const t=await post('/api/v1/admin/governance/team',{display_name:'Synthetic finance professional',work_role:'Contractor'},owner,201);
 await post('/api/v1/admin/governance/assignments',{job_id:j.id,team_id:t.id,expected_team_id:null},owner,201);
 const zoned=(time:number)=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(new Date(time)).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute+':'+p.second+p.timeZoneName.replace('GMT','');};
 checkpoint('find unoccupied historical schedule slot');
 const occupied:{start:number,end:number}[]=[];let complete=false;
 for(let offset=0;offset<=5000;offset+=50){
  const res=await request.get('/api/v1/admin/schedules?limit=50&offset='+offset,{headers:{Authorization:'Bearer '+owner}});
  expect(res.status(),'read existing schedule page').toBe(200);const rows=(await res.json()).items;
  for(const row of rows){const start=Date.parse(row.starts_at),end=Date.parse(row.ends_at);expect(Number.isFinite(start)&&Number.isFinite(end)&&start<end).toBe(true);occupied.push({start,end});}
  if(rows.length<50){complete=true;break;}
 }
 expect(complete,'bounded complete fixture schedule scan').toBe(true);
 const hour=3600000;let slot=Math.floor((Date.now()-7*24*hour)/hour)*hour;let found=false;
 for(let i=0;i<720;i++,slot-=hour){if(!occupied.some(x=>x.start<slot+hour&&x.end>slot)){found=true;break;}}
 expect(found,'isolated non-overlapping historical slot').toBe(true);
 await post('/api/v1/admin/jobs/'+j.id+'/schedule',{expected_status:'pending',starts_at:zoned(slot),ends_at:zoned(slot+hour),timezone:'America/New_York'},owner);
 checkpoint('completed-service fixture scheduled without overlap');
 await post('/api/v1/admin/jobs/'+j.id+'/transition',{expected_status:'scheduled',status:'active'},owner);await post('/api/v1/admin/jobs/'+j.id+'/transition',{expected_status:'active',status:'completed'},owner);
 const h=await post('/api/v1/admin/home-dna/create',{client_id:c.client_id,request_key:randomUUID(),profile:{label:'Synthetic finance property',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:['no_bleach'],preferences:[]}},owner,201);
 const errors:string[]=[],external:string[]=[];page.on('pageerror',x=>errors.push(x.message));page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});
 const response=async(action:string,button:string)=>{const promise=page.waitForResponse(r=>r.url().endsWith('/admin/finance/'+action)&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:button,exact:true}).click();const result=await promise;expect(result.status()).toBe(201);await expect(page.locator('#status')).toHaveText('Synthetic record saved.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');return result.json();};
 checkpoint('owner dashboard');
 await page.goto('/finance');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Finance dashboard loaded.');
 const day=await page.locator('#through').inputValue();const period={from:day,through:day};
 await post(ad+'report',period,staff,403);
 const before=await post(ad+'report',period,owner);
 await page.locator('#from').fill(day);
 await page.locator('#job').fill(String(j.id));await page.locator('#property').fill(String(h.id));await page.locator('#amount').fill((e.total_cents/100).toFixed(2));
 checkpoint('issue invoice');
 const invoice=await response('issue','Issue synthetic document');expect(invoice.payment_authorized).toBe(false);
 await page.getByRole('button',{name:'Open document #'+invoice.document_id,exact:true}).click();await expect(page.locator('#status')).toHaveText('Document loaded.');await expect(page.locator('#detail')).toContainText('Outstanding');
 const receiptAmount=Math.min(1000,e.total_cents);await page.locator('#settle-amount').fill((receiptAmount/100).toFixed(2));await page.locator('#settle-ref').fill('SYN-BROWSER-RECEIPT');const receipt=await response('settle','Record cash movement');
 checkpoint('reconciliation');
 await page.locator('#match-id').fill(String(receipt.entry_id));await page.locator('#match-ref').fill('SYN-BROWSER-STATEMENT');await page.locator('#match-amount').fill((receiptAmount/100).toFixed(2));await response('reconcile','Match statement');
 checkpoint('bill and payment');
 await page.locator('#kind').selectOption('bill');await page.locator('#category').selectOption('materials');await page.locator('#amount').fill('12.34');const bill=await response('issue','Issue synthetic document');
 await page.locator('#settle-id').fill(String(bill.document_id));await page.locator('#settle-amount').fill('12.34');await page.locator('#settle-ref').fill('SYN-BROWSER-BILL');const payment=await response('settle','Record cash movement');
 checkpoint('refund');
 await page.locator('#reverse-id').fill(String(receipt.entry_id));await page.locator('#reverse-ref').fill('SYN-BROWSER-REFUND');await page.locator('#confirm').check();await response('reverse','Record reversal');
 const after=await post(ad+'report',period,owner);
 expect(after.pnl.revenue_cents-before.pnl.revenue_cents).toBe(e.total_cents);expect(after.pnl.expenses_cents-before.pnl.expenses_cents).toBe(1234);expect(after.balance.cash_cents-before.balance.cash_cents).toBe(-1234);
 expect(after.balance.receivable_cents-before.balance.receivable_cents).toBe(e.total_cents);expect(after.balance.payable_cents-before.balance.payable_cents).toBe(0);
 expect(after.profitability.job.some((x:any)=>x.id===j.id&&x.expenses_cents===1234)).toBe(true);expect(after.reconciliation.matched_count-before.reconciliation.matched_count).toBe(1);
 await page.locator('#list-kind').selectOption('entries');await page.getByRole('button',{name:'Load records',exact:true}).click();await expect(page.locator('#records')).toContainText('Entry #'+payment.entry_id);await expect(page.locator('#status')).toHaveText('Records loaded.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 checkpoint('balanced CSV export');
 const dl=page.waitForEvent('download',{timeout:10000});await page.getByRole('button',{name:'Export ledger CSV',exact:true}).click();const download=await dl;expect(download.suggestedFilename()).toBe('synthetic-finance-ledger.csv');const file=await download.path();expect(file).toBeTruthy();const fs=await import('node:fs/promises');const csv=await fs.readFile(file!,'utf8');let debits=0,credits=0;for(const line of csv.trim().split('\n').slice(1)){const row=line.split(',');debits+=Number(row[5]);credits+=Number(row[6]);expect(row[7]).toBe('USD');}expect(debits).toBe(credits);expect(debits).toBeGreaterThan(0);await expect(page.locator('#status')).toHaveText('Synthetic CSV exported.');
 checkpoint('responsive and access control');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#login')).toBeVisible();await expect(page.locator('#summary')).toBeEmpty();
 await page.getByLabel('Owner email').fill('staff@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.staff!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Owner access required.');await expect(page.locator('#workspace')).toBeHidden();expect(errors).toEqual([]);expect(external).toEqual([]);
});

test('inventory intelligence: synthetic purchases, professional review, stock conservation and CSV',async({page,context,request,baseURL})=>{
 page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
 const origin=baseURL!,ad='/api/v1/admin/inventory/';const {randomUUID}=await import('node:crypto');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner},'')).token;
 const staff=(await post('/api/v1/auth/login',{email:'staff@example.invalid',password:passwords.staff},'')).token;
 const checkpoint=(s:string)=>console.log('[inventory browser] '+s);
 const lead=await post('/api/v1/leads',{name:'Synthetic inventory browser',email:'inventory-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
 await post('/api/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},owner);await post('/api/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},owner,201);
 const e=await post('/api/v1/admin/estimates',{lead_id:lead.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
 await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'draft',status:'requested'},owner);await post('/api/v1/admin/estimates/'+e.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
 const j=await post('/api/v1/admin/jobs',{estimate_id:e.id},owner,201);
 const t=await post('/api/v1/admin/governance/team',{display_name:'Synthetic inventory browser professional',work_role:'Contractor'},owner,201);
 await post('/api/v1/admin/governance/assignments',{job_id:j.id,team_id:t.id,expected_team_id:null},owner,201);
 const zoned=(time:number)=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23',timeZoneName:'longOffset'}).formatToParts(new Date(time)).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute+':'+p.second+p.timeZoneName.replace('GMT','');};
 const occupied:{start:number,end:number}[]=[];let complete=false;
 for(let offset=0;offset<=5000;offset+=50){const res=await request.get('/api/v1/admin/schedules?limit=50&offset='+offset,{headers:{Authorization:'Bearer '+owner}});expect(res.status()).toBe(200);const rows=(await res.json()).items;for(const row of rows)occupied.push({start:Date.parse(row.starts_at),end:Date.parse(row.ends_at)});if(rows.length<50){complete=true;break;}}
 expect(complete).toBe(true);const now=Date.now(),minute=60000;let slot:number|null=null;
 for(let i=-40;i<=40;i+=5){const start=Math.floor(now/minute)*minute+i*minute;if(!occupied.some(x=>x.start<start+5*minute&&x.end>start)){slot=start;break;}}
 expect(slot,'non-overlapping currently authorized service').not.toBeNull();
 await post('/api/v1/admin/jobs/'+j.id+'/schedule',{expected_status:'pending',starts_at:zoned(slot!),ends_at:zoned(slot!+5*minute),timezone:'America/New_York'},owner);
 const acct=await post('/api/v1/admin/professional-portal/issue',{team_id:t.id},owner,201);
 const errors:string[]=[],external:string[]=[];const watch=(p:typeof page)=>{p.on('pageerror',x=>errors.push(x.message));p.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});};watch(page);
 const save=async(action:string,button:string)=>{const response=page.waitForResponse(r=>r.url().endsWith('/admin/inventory/'+action)&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:button,exact:true}).click();const result=await response;expect(result.status(),'inventory '+action).toBe(201);const v=await result.json();await expect(page.locator('#status')).toHaveText('Synthetic inventory record #'+v.id+' saved.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');return v.id;};
 const field=(form:string,name:string)=>page.locator('#'+form+' [name='+name+']');
 const fill=async(form:string,values:Record<string,string|number>)=>{for(const [name,value] of Object.entries(values))await field(form,name).fill(String(value));};
 checkpoint('owner dashboard');
 await page.goto('/inventory');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Inventory dashboard loaded.');
 const before=await post(ad+'report',{},owner);await post(ad+'report',{},staff,403);
 const day=await field('order-form','expected_on').inputValue();const period={from:day,through:day};const financeBefore=await post('/api/v1/admin/finance/report',period,owner);
 checkpoint('product and locations');
 await fill('product-form',{sku:'SYN-BROWSER-CLOTH',label:'Synthetic browser cloth',min_qty:10,max_qty:100});await field('product-form','category').selectOption('cloth');const product=await save('product','Create product');
 await fill('location-form',{label:'Synthetic browser central'});const central=await save('location','Create location');
 await fill('location-form',{label:'Synthetic browser vehicle',team_id:t.id});await field('location-form','kind').selectOption('vehicle');const truck=await save('location','Create location');
 await fill('supplier-form',{code:'SYN-BROWSER-SUP',label:'Synthetic browser supplier'});const supplier=await save('supplier','Create supplier');
 checkpoint('purchase approval and receiving');
 await fill('order-form',{supplier_id:supplier,product_id:product,location_id:central,quantity:10,total_cents:'10.01'});const order=await save('order','Create purchase request');
 await fill('order-event-form',{order_id:order});await field('order-event-form','confirmed').check();await save('order-event','Record purchase decision');
 await fill('receive-form',{order_id:order,code:'SYN-BROWSER-LOT',quantity:10});await save('receive','Receive synthetic purchase');
 const stock=(await post(ad+'report',{},owner)).stock.find((x:any)=>x.product_id===product);expect(stock.quantity).toBe(10);
 await fill('move-form',{lot_id:stock.lot_id,from_id:central,to_id:truck,quantity:6});await field('move-form','confirmed').check();await save('move','Record stock movement');
 const pp=await context.newPage();watch(pp);
 try{
  checkpoint('professional proposed consumption');
  await pp.goto('/professional-portal');await pp.getByLabel('Professional access credential').fill(acct.credential);await pp.getByRole('button',{name:'Sign in',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Schedule updated.');
  await pp.getByRole('button',{name:'Open service #'+j.id,exact:true}).click();await pp.getByRole('button',{name:'Load assigned supplies',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Assigned supplies loaded.');await expect(pp.locator('#inventory-stock')).toContainText('6 each');
  // Stable accessible names must not depend on dynamically populated option text.
  pp.setDefaultTimeout(10000);
  const kindControl=pp.getByRole('combobox',{name:'Supply request type',exact:true});
  const productControl=pp.getByRole('combobox',{name:'Supply product',exact:true});
  const locationControl=pp.getByRole('combobox',{name:'Team stock location',exact:true});
  const lotControl=pp.getByRole('combobox',{name:'Supply lot',exact:true});
  await expect(productControl).toBeVisible();await expect(locationControl).toBeVisible();
  await expect(productControl.locator('option[value="'+product+'"]')).toHaveCount(1);
  await expect(locationControl.locator('option[value="'+truck+'"]')).toHaveCount(1);
  await kindControl.selectOption('consume');await productControl.selectOption(String(product));await locationControl.selectOption(String(truck));
  await expect(lotControl).toBeEnabled();await expect(lotControl.locator('option[value="'+stock.lot_id+'"]')).toHaveCount(1);
  await lotControl.selectOption(String(stock.lot_id));await expect(lotControl).toHaveValue(String(stock.lot_id));await pp.getByRole('spinbutton',{name:'Supply quantity (base units)',exact:true}).fill('2');
  const requested=pp.waitForResponse(r=>r.url().endsWith('/professional-portal/inventory/request')&&r.request().method()==='POST',{timeout:10000});await pp.getByRole('button',{name:'Submit supply request'}).click();const rr=await requested;expect(rr.status()).toBe(201);const rq=await rr.json();await expect(pp.locator('#status')).toHaveText('Supply request recorded for review.');
  const pending=await post(ad+'report',{},owner);expect(pending.inventory_value_cents-before.inventory_value_cents).toBe(1001);
  checkpoint('owner approves and compares finance');
  await fill('review-form',{request_id:rq.id});await field('review-form','confirmed').check();await save('review','Review supply request');
  const after=await post(ad+'report',{},owner);expect(after.inventory_value_cents-before.inventory_value_cents).toBe(801);expect(after.consumption_30d_cents-before.consumption_30d_cents).toBe(200);expect(after.stock.find((x:any)=>x.location_id===truck&&x.product_id===product).quantity).toBe(4);
  const financeAfter=await post('/api/v1/admin/finance/report',period,owner);expect(financeAfter.pnl).toEqual(financeBefore.pnl);expect(financeAfter.balance).toEqual(financeBefore.balance);
  await post('/api/v1/admin/professional-portal/revoke',{account_id:acct.account_id},owner);await pp.getByRole('button',{name:'Load assigned supplies',exact:true}).click();await expect(pp.locator('#login')).toBeVisible();await expect(pp.locator('#inventory-stock')).toBeEmpty();
 }finally{await pp.close();}
 checkpoint('CSV and responsive access');
 const dl=page.waitForEvent('download',{timeout:10000});await page.getByRole('button',{name:'Export inventory CSV'}).click();const download=await dl;expect(download.suggestedFilename()).toBe('synthetic-inventory-ledger.csv');const file=await download.path();expect(file).toBeTruthy();const fs=await import('node:fs/promises');const csv=await fs.readFile(file!,'utf8');expect(csv).toContain('consume');expect(csv).toContain('USD');await expect(page.locator('#status')).toHaveText('Synthetic inventory CSV exported.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#summary')).toBeEmpty();await page.getByLabel('Owner email').fill('staff@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.staff!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Owner access required.');await expect(page.locator('#workspace')).toBeHidden();expect(errors).toEqual([]);expect(external).toEqual([]);
});

test('academy intelligence: online learning, safety assessment, practical review and internal certification',async({page,context,request,baseURL})=>{
 page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
 const origin=baseURL!,ad='/api/v1/admin/academy/';const {randomUUID}=await import('node:crypto');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner},'')).token;
 const staff=(await post('/api/v1/auth/login',{email:'staff@example.invalid',password:passwords.staff},'')).token;
 const learner=await post('/api/v1/admin/governance/team',{display_name:'Synthetic academy browser learner',work_role:'Contractor'},owner,201);
 const other=await post('/api/v1/admin/governance/team',{display_name:'Synthetic academy browser other learner',work_role:'Contractor'},owner,201);
 const acct=await post('/api/v1/admin/professional-portal/issue',{team_id:learner.id},owner,201);
 const otherAcct=await post('/api/v1/admin/professional-portal/issue',{team_id:other.id},owner,201);
 const otherToken=(await post('/api/v1/professional-portal/login',{credential:otherAcct.credential},'')).token;
 const checkpoint=(s:string)=>console.log('[academy browser] '+s);
 const errors:string[]=[],external:string[]=[];const watch=(p:typeof page)=>{p.on('pageerror',e=>errors.push(e.message));p.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});};watch(page);
 const field=(form:string,name:string)=>page.locator('#'+form+' [name='+name+']');
 const save=async(action:string,label:string)=>{const response=page.waitForResponse(r=>r.url().endsWith('/admin/academy/'+action)&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:label,exact:true}).click();const res=await response;expect(res.status()).toBe(201);const v=await res.json();await expect(page.locator('#status')).toHaveText('Academy record #'+v.id+' saved.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');return v.id;};
 checkpoint('owner catalog and enrollment');
 await page.goto('/academy');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Academy dashboard loaded.');
 await post(ad+'report',{},staff,403);
 page.once('dialog',d=>d.accept());const seeded=page.waitForResponse(r=>r.url().endsWith('/admin/academy/seed')&&r.request().method()==='POST',{timeout:10000});await page.getByRole('button',{name:'Initialize synthetic starter catalog'}).click();expect((await seeded).status()).toBe(200);await expect(page.locator('#status')).toHaveText('Starter catalog ready: 10 courses, 3 paths.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 const rep=await post(ad+'report',{},owner);const course=rep.courses.find((c:any)=>c.code==='CHEMICAL-SAFETY');expect(course).toBeTruthy();const version=rep.versions.find((v:any)=>v.course_id===course.id);expect(version.practical_required).toBe(true);
 await field('enroll-form','team_id').fill(String(learner.id));await field('enroll-form','version_id').fill(String(version.id));await field('enroll-form','confirmed').check();const enrollment=await save('enroll','Assign training');
 await post('/api/v1/professional-portal/academy/get',{enrollment_id:enrollment},otherToken,409);
 const pp=await context.newPage();pp.setDefaultTimeout(10000);watch(pp);
 try{
  checkpoint('professional course and server-side assessment');
  await pp.goto('/professional-portal');await pp.getByLabel('Professional access credential').fill(acct.credential);await pp.getByRole('button',{name:'Sign in',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Schedule updated.');
  await pp.getByRole('button',{name:'Load my courses',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Learning courses loaded.');
  await pp.getByRole('button',{name:'Open course #'+enrollment,exact:true}).click();await expect(pp.locator('#status')).toHaveText('Course loaded.');await expect(pp.locator('#academy-detail')).toContainText('Chemical Safety');
  const write=async(action:string,label:string)=>{const pending=pp.waitForResponse(r=>r.url().endsWith('/professional-portal/academy/'+action)&&r.request().method()==='POST',{timeout:10000});await pp.getByRole('button',{name:label,exact:true}).click();const res=await pending;expect(res.status(),'learning '+action).toBe(201);const v=await res.json();await expect(pp.locator('#status')).toHaveText('Learning progress saved.');return v;};
  await write('lesson','Complete lesson intro');const lessons=await write('lesson','Complete lesson practice');expect(lessons.enrollment.progress_percent).toBe(100);expect(lessons.enrollment.questions.every((q:any)=>!Object.hasOwn(q,'correct'))).toBe(true);
  await pp.locator('#academy-assessment input[name=q1][value="1"]').check();await pp.locator('#academy-assessment input[name=q2][value="0"]').check();const fail=await write('attempt','Submit assessment');expect(fail.enrollment.attempts[0].passed).toBe(false);await expect(pp.locator('#academy-detail')).toContainText('review required');
  await write('review','Confirm content review');await pp.locator('#academy-assessment input[name=q1][value="0"]').check();await pp.locator('#academy-assessment input[name=q2][value="1"]').check();const pass=await write('attempt','Submit assessment');expect(pass.enrollment.attempts[1].score).toBe(100);await expect(pp.locator('#academy-detail')).toContainText('practical pending');
  checkpoint('owner practical review and certificate');
  await post(ad+'certify',{request_key:randomUUID(),enrollment_id:enrollment,confirmed:true},owner,409);
  await field('practical-form','enrollment_id').fill(String(enrollment));await field('practical-form','evidence_code').fill('SYN-BROWSER-PRACTICAL');for(const key of ['procedure','safety','quality','confirmed'])await field('practical-form',key).check();await save('practical','Record practical assessment');
  await field('certify-form','enrollment_id').fill(String(enrollment));await field('certify-form','confirmed').check();const certificate=await save('certify','Issue internal certificate');
  const report=await post(ad+'report',{},owner);const cert=report.enrollments.find((e:any)=>e.id===enrollment).certificate;expect(cert.id).toBe(certificate);expect(cert.status).toBe('valid');
  await field('verify-form','code').fill(cert.code);await page.getByRole('button',{name:'Verify internal certificate'}).click();await expect(page.locator('#verification')).toContainText('valid');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
  await pp.getByRole('button',{name:'Load my courses',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Learning courses loaded.');await pp.getByRole('button',{name:'Open course #'+enrollment,exact:true}).click();await expect(pp.locator('#academy-detail')).toContainText(cert.code);
  checkpoint('revocation and access boundaries');
  await field('revoke-form','certificate_id').fill(String(certificate));await field('revoke-form','confirmed').check();await save('revoke','Revoke internal certificate');expect((await post(ad+'verify',{code:cert.code},owner)).status).toBe('revoked');
  await pp.getByRole('button',{name:'Load my courses',exact:true}).click();await expect(pp.locator('#status')).toHaveText('Learning courses loaded.');await pp.getByRole('button',{name:'Open course #'+enrollment,exact:true}).click();await expect(pp.locator('#academy-detail')).toContainText('revoked');
  for(const width of [320,390,768,1280]){await pp.setViewportSize({width,height:900});expect(await pp.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
  await post('/api/v1/admin/professional-portal/revoke',{account_id:acct.account_id},owner);await pp.getByRole('button',{name:'Load my courses',exact:true}).click();await expect(pp.locator('#login')).toBeVisible();await expect(pp.locator('#academy-list')).toBeEmpty();await expect(pp.locator('#academy-detail')).toBeEmpty();
 }finally{await pp.close();}
 checkpoint('responsive owner dashboard and staff isolation');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#metrics')).toBeEmpty();await page.getByLabel('Owner email').fill('staff@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.staff!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Owner access required.');await expect(page.locator('#workspace')).toBeHidden();expect(errors).toEqual([]);expect(external).toEqual([]);
});

test('automation skills: owner previews, versions, rules, approval and one internal review task',async({page,request,baseURL})=>{
 page.setDefaultTimeout(15000);page.setDefaultNavigationTimeout(15000);
 const origin=baseURL!,ad='/api/v1/admin/automation/';const {randomUUID}=await import('node:crypto');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner},'')).token;
 const staff=(await post('/api/v1/auth/login',{email:'staff@example.invalid',password:passwords.staff},'')).token;
 const errors:string[]=[],external:string[]=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});
 const checkpoint=(s:string)=>console.log('[automation browser] '+s);
 const click=async(action:string,label:string,code=201)=>{const pending=page.waitForResponse(r=>r.url().endsWith('/admin/automation/'+action)&&r.request().method()==='POST',{timeout:15000});await page.getByRole('button',{name:label,exact:true}).click();const res=await pending;expect(res.status(),action).toBe(code);const v=await res.json();await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');return v;};
 checkpoint('owner-only catalog and read-only preview');
 await page.goto('/automation');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Automation dashboard loaded.');
 await expect(page.locator('#catalog article')).toHaveCount(20);await expect(page.locator('#skill option')).toHaveCount(10);
 await post(ad+'catalog',{},staff,403);
 await page.getByLabel('Business skill',{exact:true}).selectOption('inventory-manager');await page.getByLabel('Parameters (JSON object)',{exact:true}).fill('{}');
 const preview=await click('preview','Preview skill',200);expect(preview.dry_run).toBe(true);expect(preview.summary.partial).toBe(false);await expect(page.locator('#preview-result')).toContainText('low stock count');
 const prepared=await click('prepare','Prepare review run');expect(prepared.state).toBe('prepared');expect(prepared.task_id).toBeNull();
 await post(ad+'execute',{request_key:randomUUID(),run_id:prepared.id,snapshot_hash:prepared.snapshot_hash,params:{},confirmed:true},owner,409);
 checkpoint('separate approval, execution, idempotency and resolution');
 await page.getByLabel('Confirm selected internal action').check();const approved=await click('approve','Approve run');expect(approved.state).toBe('approved');expect(approved.task_id).toBeNull();
 await page.getByLabel('Confirm selected internal action').check();const result=await click('execute','Execute approved run');expect(result.state).toBe('executed');expect(result.task_id).toBeGreaterThan(0);await expect(page.locator('#run-detail')).toContainText('Internal review task #'+result.task_id);
 await post(ad+'execute',{request_key:randomUUID(),run_id:prepared.id,snapshot_hash:prepared.snapshot_hash,params:{},confirmed:true},owner,409);
 await page.getByLabel('Confirm selected internal action').check();const resolved=await click('resolve','Resolve internal task');expect(resolved.state).toBe('resolved');
 checkpoint('rule creation, activation, evaluation and version pinning');
 await page.getByLabel('Rule name',{exact:true}).fill('Browser stock review');await page.getByLabel('Rule skill',{exact:true}).selectOption('inventory-manager');await page.getByLabel('Metric',{exact:true}).selectOption('low_stock_count');await page.getByLabel('Comparison',{exact:true}).selectOption('gte');await page.getByLabel('Integer threshold (cents or basis points when indicated)').fill('0');await page.getByLabel('Rule report parameters (JSON object)').fill('{}');await page.getByLabel('Confirm rule configuration').check();
 const rule=await click('rule-create','Create disabled rule');await expect(page.locator('#rules')).toContainText('Rule #'+rule.id);
 const typedRules=await post(ad+'rule-list',{after_id:0,limit:50},owner);const typedRule=typedRules.items.find((v:{id:number})=>v.id===rule.id);expect(typedRule.params).toEqual({});expect(Array.isArray(typedRule.params)).toBe(false);
 page.once('dialog',d=>d.accept());await click('rule-state','Enable rule #'+rule.id);await expect(page.locator('#rules')).toContainText('Enabled');
 await page.getByLabel('Enabled rule IDs (comma separated, maximum five)').fill(String(rule.id));const batch=await click('evaluate','Evaluate selected rules',200);expect(batch.items[0].status).toBe('prepared');const rid=batch.items[0].run_id;
 await page.getByRole('button',{name:'Review run #'+rid,exact:true}).click();await expect(page.locator('#status')).toHaveText('Run loaded.');await page.getByLabel('Confirm selected internal action').check();const ar=await click('approve','Approve run');
 await page.getByRole('button',{name:'Edit rule #'+rule.id,exact:true}).click();await expect(page.locator('#status')).toHaveText('Rule version fields loaded.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 await expect(page.getByLabel('Rule ID',{exact:true})).toHaveValue(String(rule.id));await expect(page.getByLabel('Expected current version')).toHaveValue('1');await expect(page.getByLabel('Rule report parameters (JSON object)')).toHaveValue('{}');
 await page.getByLabel('Integer threshold (cents or basis points when indicated)').fill('-1');await page.getByLabel('Confirm new version').check();expect(await page.locator('#version-form').evaluate((f:HTMLFormElement)=>f.checkValidity())).toBe(true);const version=await click('rule-version','Publish rule version');expect(version.id).toBe(rule.id);await expect(page.locator('#status')).toHaveText('Rule #'+rule.id+' version saved.');
 const revisedRules=await post(ad+'rule-list',{after_id:0,limit:50},owner);const revised=revisedRules.items.find((v:{id:number})=>v.id===rule.id);expect(revised.version).toBe(2);expect(revised.threshold).toBe(-1);expect(revised.params).toEqual({});
 checkpoint('stale approved execution must be rejected');
 await page.getByLabel('Confirm selected internal action').check();
 // The UI handles non-OK fetches by status, without reading their bodies.
 // Observe the actual rejected POST and status, then verify the rendered state
 // and independent persisted record; do not ask Chromium for an unconsumed body.
 const rejectedResponse=page.waitForResponse(r=>r.url().endsWith('/admin/automation/execute')&&r.request().method()==='POST',{timeout:15000});
 await page.getByRole('button',{name:'Execute approved run',exact:true}).click();
 const rejected=await rejectedResponse;expect(rejected.status()).toBe(409);
 expect(rejected.request().postDataJSON()).toMatchObject({run_id:rid,snapshot_hash:ar.snapshot_hash,params:null,confirmed:true});
 await expect(page.locator('#status')).toHaveText('Conflict: reload current evidence and review again.');
 await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 await expect(page.locator('#run-detail')).toContainText('State: stale');
 await expect(page.locator('#execute')).toBeDisabled();await expect(page.locator('#approve')).toBeDisabled();
 const stale=await post(ad+'run-get',{run_id:rid},owner);expect(stale.state).toBe('stale');expect(stale.task_id).toBeNull();expect(ar.snapshot_hash).toBe(stale.snapshot_hash);
 checkpoint('responsive layout, no persistence, role boundaries');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>({local:Object.keys(localStorage),session:Object.keys(sessionStorage)}))).toEqual({local:[],session:[]});
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#catalog')).toBeEmpty();await expect(page.locator('#run-detail')).toBeEmpty();await expect(page.locator('#workspace')).toBeHidden();
 await page.getByLabel('Owner email').fill('staff@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.staff!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Owner access required.');await expect(page.locator('#workspace')).toBeHidden();
 expect(errors).toEqual([]);expect(external).toEqual([]);
});

test('airbnb intelligence: manual stays, turnover window, verified linens and guest readiness',async({page,request,baseURL})=>{
 page.setDefaultTimeout(15000);page.setDefaultNavigationTimeout(15000);
 const origin=baseURL!,ad='/api/v1/admin/airbnb/';const {randomUUID}=await import('node:crypto');
 const post=async(path:string,data:object,token:string,code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),'POST '+path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner},'')).token;
 const staff=(await post('/api/v1/auth/login',{email:'staff@example.invalid',password:passwords.staff},'')).token;
 const checkpoint=(s:string)=>console.log('[rental browser] '+s);
 const lead=await post('/api/v1/leads',{name:'Synthetic rental browser',email:'rental-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);
 await post('/api/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},owner);const client=await post('/api/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},owner,201);
 const home=await post('/api/v1/admin/home-dna/create',{client_id:client.client_id,request_key:randomUUID(),profile:{label:'Synthetic rental browser home',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:['no_bleach'],preferences:[]}},owner,201);
 const estimate=await post('/api/v1/admin/estimates',{lead_id:lead.id,version:1,rooms:[{id:1,type:'bedroom',size:'M',heavy:false,position:0}],service:'residential',frequency:'weekly',city:'Manchester',estimated_price:120},owner,201);
 await post('/api/v1/admin/estimates/'+estimate.id+'/transition',{expected_status:'draft',status:'requested'},owner);await post('/api/v1/admin/estimates/'+estimate.id+'/transition',{expected_status:'requested',status:'accepted'},owner);
 const job=await post('/api/v1/admin/jobs',{estimate_id:estimate.id},owner,201),team=await post('/api/v1/admin/governance/team',{display_name:'Synthetic rental browser crew',work_role:'Contractor'},owner,201);
 await post('/api/v1/admin/governance/assignments',{job_id:job.id,team_id:team.id,expected_team_id:null},owner,201);
 // Choose an unused historical 11:00–13:00 New York slot, not an invented availability.
 const occupied:{start:number,end:number}[]=[];let complete=false;
 for(let offset=0;offset<=5000;offset+=50){const rr=await request.get('/api/v1/admin/schedules?limit=50&offset='+offset,{headers:{Authorization:'Bearer '+owner}});expect(rr.status()).toBe(200);const items=(await rr.json()).items;for(const row of items)occupied.push({start:Date.parse(row.starts_at),end:Date.parse(row.ends_at)});if(items.length<50){complete=true;break;}}
 expect(complete).toBe(true);
 const dateAt=(t:number)=>new Date(t).toISOString().slice(0,10);
 let day='',start='',end='';
 for(let i=1;i<=27;i++){const date='2026-02-'+String(i).padStart(2,'0'),a=date+'T11:00:00-05:00',b=date+'T13:00:00-05:00';if(Date.parse(b)<Date.now()&&!occupied.some(x=>x.start<Date.parse(b)&&x.end>Date.parse(a))){day=date;start=a;end=b;break;}}
 expect(day,'historical fixture slot').not.toBe('');
 const previous=dateAt(Date.parse(day+'T12:00:00Z')-86400000),next=dateAt(Date.parse(day+'T12:00:00Z')+86400000);
 await post('/api/v1/admin/jobs/'+job.id+'/schedule',{expected_status:'pending',starts_at:start,ends_at:end,timezone:'America/New_York'},owner);
 const quality=await post('/api/v1/admin/quality/create',{job_id:job.id,property_id:home.id,request_key:randomUUID()},owner,201);
 const q=await post('/api/v1/admin/quality/get',{inspection_id:quality.id},owner);
 for(const item of q.items)await post('/api/v1/admin/quality/event',{inspection_id:quality.id,request_key:randomUUID(),kind:'assess',item_key:item.key,result:'pass',reason:null,stars:null},owner,201);
 await post('/api/v1/admin/quality/event',{inspection_id:quality.id,request_key:randomUUID(),kind:'finalize',item_key:null,result:null,reason:null,stars:null},owner,201);
 await post('/api/v1/admin/jobs/'+job.id+'/transition',{expected_status:'scheduled',status:'active'},owner);await post('/api/v1/admin/jobs/'+job.id+'/transition',{expected_status:'active',status:'completed'},owner);
 const errors:string[]=[],external:string[]=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});
 const click=async(action:string,label:string,code=201)=>{const p=page.waitForResponse(r=>r.url().endsWith('/admin/airbnb/'+action)&&r.request().method()==='POST',{timeout:15000});await page.getByRole('button',{name:label,exact:true}).click();const r=await p;expect(r.status(),action).toBe(code);const v=await r.json();await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');return v;};
 const readyGet=(id:number)=>({id,finance_from:null,finance_through:null,logistics:null});
 checkpoint('owner profile and manual reservations');
 await page.goto('/airbnb');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Rental dashboard loaded.');
 await post(ad+'profile-list',{after_id:0,limit:25},staff,403);
 await page.getByLabel('Home DNA property ID',{exact:true}).fill(String(home.id));await page.getByLabel('Confirm rental configuration').check();const rental=await click('profile-create','Create rental property');expect(rental.home_revision).toBe(1);
 const stay=async(a:string,b:string)=>{await page.getByLabel('Rental property ID',{exact:true}).fill(String(rental.id));await page.getByLabel('Arrival date',{exact:true}).fill(a);await page.getByLabel('Arrival time',{exact:true}).fill('15:00');await page.getByLabel('Departure date',{exact:true}).fill(b);await page.getByLabel('Departure time',{exact:true}).fill('10:00');await page.getByLabel('Confirm manual stay record').check();return click('stay-create','Create stay');};
 const first=await stay(previous,day),second=await stay(day,next);expect(first.external_confirmation_verified).toBe(false);expect(second.rental_id).toBe(rental.id);
 // Conflict is tested through the actual browser POST; body is validated by Core HTTP tests.
 await page.getByLabel('Rental property ID',{exact:true}).fill(String(rental.id));await page.getByLabel('Arrival date',{exact:true}).fill(previous);await page.getByLabel('Arrival time',{exact:true}).fill('16:00');await page.getByLabel('Departure date',{exact:true}).fill(day);await page.getByLabel('Confirm manual stay record').check();
 const conflict=page.waitForResponse(r=>r.url().endsWith('/admin/airbnb/stay-create')&&r.request().method()==='POST',{timeout:15000});await page.getByRole('button',{name:'Create stay',exact:true}).click();expect((await conflict).status()).toBe(409);await expect(page.locator('#status')).toHaveText('Conflict: review current rental evidence.');await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
 const list=await post(ad+'stay-list',{after_id:0,limit:50,rental_id:rental.id},owner);expect(list.items).toHaveLength(2);
 checkpoint('same-day window and approved plan');
 await page.getByLabel('Departing stay ID',{exact:true}).fill(String(first.id));const preview=await click('turnover-preview','Preview turnover',200);expect(preview.planning.window.same_day).toBe(true);expect(preview.planning.window.available_minutes).toBe(270);expect(preview.planning.window.remaining_minutes).toBe(150);
 await page.getByLabel('Confirm reviewed turnover plan').check();const turn=await click('turnover-prepare','Prepare turnover');expect(turn.state).toBe('planned');expect(turn.ready).toBe(false);
 await page.getByLabel('Existing cleaning job ID').fill(String(job.id));await page.getByLabel('Matching quality inspection ID').fill(String(quality.id));await page.getByLabel('Confirm selected internal action').check();const attached=await click('turnover-event','Link cleaning service');expect(attached.job_id).toBe(job.id);expect(attached.ready).toBe(false);await expect(page.getByRole('button',{name:'Mark ready for guest',exact:true})).toBeDisabled();
 checkpoint('linen counts and owner readiness');
 for(const c of ['sheets','pillowcases','bath towels','hand towels','bath mats'])await page.getByLabel(c+' clean',{exact:true}).fill(c==='bath towels'?'1':'2');
 await page.getByLabel('Confirm linen observation').check();const short=await click('linen-check','Save linen check');expect(short.linen.complete).toBe(false);await expect(page.getByRole('button',{name:'Mark ready for guest',exact:true})).toBeDisabled();
 await page.getByLabel('bath towels clean',{exact:true}).fill('2');await page.getByLabel('Confirm linen observation').check();const full=await click('linen-check','Save linen check');expect(full.linen.complete).toBe(true);expect(full.readiness.eligible).toBe(true);
 await page.getByLabel('Confirm selected internal action').check();const ready=await click('turnover-event','Mark ready for guest');expect(ready.ready).toBe(true);expect(ready.late).toBe(true);await expect(page.locator('#turnover-detail')).toContainText('Ready for guest');
 const persisted=await post(ad+'turnover-get',readyGet(turn.id),owner);expect(persisted.ready).toBe(true);expect(persisted.guest_notified).toBe(false);
 checkpoint('neighbor revision invalidates effective readiness');
 await page.getByRole('button',{name:'Edit stay #'+second.id,exact:true}).click();await expect(page.locator('#status')).toHaveText('Stay revision loaded.');await page.getByLabel('Arrival time',{exact:true}).fill('16:00');await page.getByLabel('Confirm manual stay record').check();const revised=await click('stay-revise','Save stay revision');expect(revised.version).toBe(2);
 const stale=await post(ad+'turnover-get',readyGet(turn.id),owner);expect(stale.current_plan).toBe(false);expect(stale.ready).toBe(false);await expect(page.locator('#turnover-detail')).toContainText('State: stale');
 await page.getByLabel('Calendar from',{exact:true}).fill(previous);await page.getByLabel('Calendar through',{exact:true}).fill(next);const cal=await click('dashboard','Load calendar',200);expect(cal.items.some((v:{id:number})=>v.id===first.id)).toBe(true);
 checkpoint('responsive and owner-only session');
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>({local:Object.keys(localStorage),session:Object.keys(sessionStorage)}))).toEqual({local:[],session:[]});
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#turnover-detail')).toBeEmpty();await expect(page.locator('#workspace')).toBeHidden();
 await page.getByLabel('Owner email').fill('staff@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.staff!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Owner access required.');await expect(page.locator('#workspace')).toBeHidden();
 expect(errors).toEqual([]);expect(external).toEqual([]);
});

test('enterprise contracts, real private gateway and site-scoped supervisor lifecycle',async({page,request,baseURL,browser})=>{
 const {randomUUID}=await import('node:crypto');const origin=baseURL!;
 const post=async(path:string,data:unknown,token='',code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner!})).token;
 const ad='/api/v1/admin/enterprise/',pr='/api/v1/professional-portal/enterprise/';
 const lead=await post('/api/v1/leads',{name:'Synthetic commercial browser client',email:'enterprise-browser@example.invalid',phone:'5550100',city:'Manchester',service:'Commercial Cleaning',message:'Synthetic only'},owner,201);
 await post('/api/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},owner);
 const converted=await post('/api/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},owner,201);
 const client=converted.client_id;
 const profile={label:'Commercial fixture',sqft:1200,rooms:[{key:1,type:'bedroom',size:'M',sqft:160,floor:'hardwood',surfaces:['wood'],delicate:false,heavy:false}],pets:[],restrictions:['no_bleach'],preferences:[]};
 const home=await post('/api/v1/admin/home-dna/create',{client_id:client,request_key:randomUUID(),profile},owner,201);
 const otherHome=await post('/api/v1/admin/home-dna/create',{client_id:client,request_key:randomUUID(),profile:{...profile,label:'Second commercial fixture'}},owner,201);
 const errors:string[]=[];page.on('pageerror',e=>errors.push(e.message));
 const write=(x:Record<string,unknown>)=>({...x,request_key:randomUUID(),confirmed:true});
 await page.goto('/enterprise');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Enterprise dashboard loaded.');
 async function operation(action:string,fields:Record<string,unknown>,confirm=true,code=201){
  await page.getByLabel('Operation',{exact:true}).selectOption(action);
  for(const [key,value] of Object.entries(fields))await page.locator('#field-'+key).fill(value===null?'':typeof value==='object'?JSON.stringify(value):String(value));
  if(confirm)await page.getByLabel('Confirm internal action').check();
  const p=page.waitForResponse(r=>r.url().endsWith('/admin/enterprise/'+action)&&r.request().method()==='POST',{timeout:15000});
  await page.getByRole('button',{name:'Run operation',exact:true}).click();const r=await p;expect(r.status()).toBe(code);await expect(page.locator('body')).not.toHaveAttribute('aria-busy','true');
  if(code===409){await expect(page.locator('#status')).toHaveText('Conflict: review current enterprise evidence.');return null;}
  await expect(page.locator('#status')).toHaveText('Enterprise operation completed.');return r.json();
 }
 await expect(page.getByRole('combobox',{name:'Operation',exact:true})).toHaveCount(1);
 const account=await operation('account-create',{client_id:client});
 const site=await operation('site-create',{account_id:account.id,property_id:home.id,config:{home_revision:1,label:'Commercial North',site_type:'office'}});
 const site2=await operation('site-create',{account_id:account.id,property_id:otherHome.id,config:{home_revision:1,label:'Commercial South',site_type:'clinic'}});
 const today=new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
 const config={status:'active',starts_on:today,ends_on:today,frequency:'weekly',service:'commercial',billing_basis:'monthly',reference_cents:250000,renewal_days:30,sla:Object.fromEntries(['low','normal','high','urgent'].map(p=>[p,{response_minutes:60,resolution_minutes:120}])),site_ids:[site.id,site2.id]};
 const contract=await operation('contract-create',{account_id:account.id,config});expect(contract.site_ids).toEqual([site.id,site2.id]);
 await operation('contract-create',{account_id:account.id,config},true,409);
 const persisted=await post(ad+'contract-list',{account_id:account.id,after_id:0,limit:50},owner);expect(persisted.items).toHaveLength(1);
 const team=await post('/api/v1/admin/governance/team',{display_name:'Synthetic commercial supervisor A',work_role:'Contractor'},owner,201);
 const team2=await post('/api/v1/admin/governance/team',{display_name:'Synthetic commercial supervisor B',work_role:'Contractor'},owner,201);
 const pa=await post('/api/v1/admin/professional-portal/issue',{team_id:team.id},owner,201),pb=await post('/api/v1/admin/professional-portal/issue',{team_id:team2.id},owner,201);
 const expiry=Math.floor(Date.now()/1000)+3600;
 await operation('access-event',{site_id:site.id,professional_account_id:pa.account_id,kind:'grant',expires_at:expiry});
 await operation('access-event',{site_id:site2.id,professional_account_id:pb.account_id,kind:'grant',expires_at:expiry});
 const contexts=[await browser.newContext(),await browser.newContext()];
 try{
  const supervisor=await contexts[0].newPage(),second=await contexts[1].newPage();
  for(const [p,credential] of [[supervisor,pa.credential],[second,pb.credential]] as const){await p.goto(origin+'/professional-portal');await p.getByLabel('Professional access credential').fill(credential);await p.getByRole('button',{name:'Sign in',exact:true}).click();await expect(p.locator('#workspace')).toBeVisible();await expect(p.locator('#status')).toHaveText('Schedule updated.');await p.getByRole('button',{name:'Load authorized sites',exact:true}).click();await expect(p.locator('#status')).toHaveText('Commercial sites loaded.');}
  await expect(supervisor.locator('#enterprise-sites')).toContainText('Commercial North');await expect(supervisor.locator('#enterprise-sites')).not.toContainText('Commercial South');
  await expect(second.locator('#enterprise-sites')).toContainText('Commercial South');await expect(second.locator('#enterprise-sites')).not.toContainText('Commercial North');
  await supervisor.getByRole('button',{name:'Open commercial site #'+site.id,exact:true}).click();await expect(supervisor.locator('#status')).toHaveText('Site tickets loaded.');
  await supervisor.getByLabel('Operational note').fill('Synthetic inspection request');const tResponse=supervisor.waitForResponse(r=>r.url().endsWith('/professional-portal/enterprise/ticket-create')&&r.request().method()==='POST');
  await supervisor.getByRole('button',{name:'Open site ticket',exact:true}).click();const t=await tResponse;expect(t.status()).toBe(201);const ticket=await t.json();await expect(supervisor.locator('#status')).toHaveText('Site ticket created.');
  const ackResponse=supervisor.waitForResponse(r=>r.url().endsWith('/professional-portal/enterprise/ticket-event')&&r.request().method()==='POST');await supervisor.getByRole('button',{name:'Acknowledge ticket #'+ticket.id,exact:true}).click();expect((await ackResponse).status()).toBe(201);await expect(supervisor.locator('#status')).toHaveText('Ticket event saved.');
  const current=await post(ad+'ticket-get',{id:ticket.id},owner);expect(current.state).toBe('acknowledge');
  const resolved=await operation('ticket-event',{ticket_id:ticket.id,kind:'resolve',expected_event_id:current.last_event_id,note:''});expect(resolved.state).toBe('resolve');
  await operation('access-event',{site_id:site.id,professional_account_id:pa.account_id,kind:'revoke',expires_at:null});
  await supervisor.getByRole('button',{name:'Load authorized sites',exact:true}).click();await expect(supervisor.locator('#status')).toHaveText('Commercial sites loaded.');await expect(supervisor.locator('#enterprise-sites')).toBeEmpty();
  await second.getByRole('button',{name:'Sign out',exact:true}).click();await expect(second.locator('#enterprise-sites')).toBeEmpty();
 }finally{for(const c of contexts)await c.close();}
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>({local:Object.keys(localStorage),session:Object.keys(sessionStorage)}))).toEqual({local:[],session:[]});
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#workspace')).toBeHidden();await expect(page.locator('#result')).toBeEmpty();expect(errors).toEqual([]);
});

test('Smart AI deterministic review and scoped customer/professional assistants',async({page,request,baseURL,browser})=>{
 const {randomUUID}=await import('node:crypto');const origin=baseURL!;
 const post=async(path:string,data:unknown,token='',code=200)=>{const r=await request.post(path,{headers:{Origin:origin,...(token?{Authorization:'Bearer '+token}:{})},data});expect(r.status(),path).toBe(code);return r.json();};
 const owner=(await post('/api/v1/auth/login',{email:'owner@example.invalid',password:passwords.owner!})).token;
 const ad='/api/v1/admin/smart-ai/',cp='/api/v1/customer-portal/',pr='/api/v1/professional-portal/';
 const errors:string[]=[],external:string[]=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith(origin+'/'))external.push(r.url());});
 const initial=await post(ad+'policy-get',{},owner);expect(initial.enabled).toBe(false);
 await page.goto('/smart-ai');await page.getByLabel('Owner email').fill('owner@example.invalid');await page.getByLabel('Password',{exact:true}).fill(passwords.owner!);await page.getByRole('button',{name:'Sign in',exact:true}).click();await expect(page.locator('#status')).toHaveText('Smart AI dashboard loaded.');
 await expect(page.getByRole('combobox',{name:'Intelligence intent',exact:true})).toHaveCount(1);await expect(page.getByRole('button',{name:'Preview guidance',exact:true})).toBeDisabled();
 await page.getByLabel('Confirm policy change',{exact:true}).check();await page.getByRole('button',{name:'Enable intelligence',exact:true}).click();await expect(page.locator('#status')).toHaveText('Intelligence enabled.');
 await page.getByRole('combobox',{name:'Intelligence intent',exact:true}).selectOption('inventory-manager');await page.getByRole('button',{name:'Preview guidance',exact:true}).click();await expect(page.locator('#status')).toHaveText('Guidance previewed. No action executed.');await expect(page.locator('#evidence')).toContainText('commercial_action_authorized');
 await page.getByLabel('Confirm reviewed evidence',{exact:true}).check();const pp=page.waitForResponse(r=>r.url().endsWith('/admin/smart-ai/prepare')&&r.request().method()==='POST');await page.getByRole('button',{name:'Prepare internal review',exact:true}).click();const prepared=await pp;expect(prepared.status()).toBe(201);const run=await prepared.json();await expect(page.locator('#status')).toHaveText('Internal review prepared.');
 await expect(page.getByRole('button',{name:'Acknowledge recommendation',exact:true})).toBeEnabled();await page.getByLabel('Confirm review decision',{exact:true}).check();await page.getByRole('button',{name:'Acknowledge recommendation',exact:true}).click();await expect(page.locator('#status')).toHaveText('Review recorded. No commercial action executed.');const approved=await post(ad+'run-get',{run_id:run.id},owner);expect(approved.state).toBe('approved');expect(approved.commercial_action_authorized).toBe(false);
 await page.getByRole('button',{name:'Mark useful',exact:true}).click();await expect(page.locator('#status')).toHaveText('Feedback recorded. Learning remains disabled.');
 const makeClient=async(n:string)=>{const lead=await post('/api/v1/leads',{name:'Synthetic AI '+n,email:'smartai-browser-'+n+'@example.invalid',phone:'5550100',city:'Manchester',service:'Residential Cleaning'},owner,201);await post('/api/v1/admin/leads/'+lead.id+'/transition',{expected_status:'new',status:'contacted'},owner);const client=await post('/api/v1/admin/leads/'+lead.id+'/convert',{expected_status:'contacted'},owner,201);return post('/api/v1/admin/customer-portal/issue',{client_id:client.client_id},owner,201);};
 const ca=await makeClient('A'),cb=await makeClient('B');
 const ct=(await post(cp+'login',{credential:ca.credential})).token;
 const req=await post(cp+'submit',{kind:'property',target_id:null,label:'Synthetic private browser label',desired_date:null,request_key:randomUUID()},ct,201);
 const makePro=async(n:string)=>{const t=await post('/api/v1/admin/governance/team',{display_name:'Synthetic AI professional '+n,work_role:'Contractor'},owner,201);return post('/api/v1/admin/professional-portal/issue',{team_id:t.id},owner,201);};
 const pa=await makePro('A'),pb=await makePro('B');const contexts=await Promise.all([browser.newContext(),browser.newContext(),browser.newContext(),browser.newContext()]);
 try{
  const credentials=[[ca.credential,'customer-portal','Private access credential','Dashboard updated.','my-requests'],[cb.credential,'customer-portal','Private access credential','Dashboard updated.','my-requests'],[pa.credential,'professional-portal','Professional access credential','Schedule updated.','my-workday'],[pb.credential,'professional-portal','Professional access credential','Schedule updated.','my-workday']];
  for(let i=0;i<contexts.length;i++){const p=await contexts[i].newPage();const [credential,path,label,ready,intent]=credentials[i];p.on('pageerror',e=>errors.push(e.message));await p.goto(origin+'/'+path);await p.getByLabel(label,{exact:true}).fill(credential);await p.getByRole('button',{name:'Sign in',exact:true}).click();await expect(p.locator('#status')).toHaveText(ready);await p.getByRole('button',{name:'Load AI assistant',exact:true}).click();await expect(p.locator('#status')).toHaveText('AI assistant loaded.');await p.getByRole('combobox',{name:'AI intent',exact:true}).selectOption(intent);const response=p.waitForResponse(r=>r.url().endsWith('/smart-ai/preview')&&r.request().method()==='POST');await p.getByRole('button',{name:'Preview AI guidance',exact:true}).click();const r=await response;expect(r.status()).toBe(200);const result=await r.json();expect(result.commercial_action_authorized).toBe(false);await expect(p.locator('#status')).toHaveText('AI guidance loaded. No action executed.');await expect(p.locator('#smart-ai-result')).not.toContainText('Synthetic private browser label');expect(await p.locator('#smart-ai-intent option[value="finance-analyst"]').count()).toBe(0);if(i===0)expect(result.sources[0].evidence.rows).toHaveLength(1);if(i===1)expect(result.sources[0].evidence.rows).toHaveLength(0);if(i===0||i===1)expect(JSON.stringify(result)).not.toContain('Synthetic private browser label');if(i===2){await contexts[i].setOffline(true);await expect(p.locator('#smart-ai-result')).toBeEmpty();await contexts[i].setOffline(false);}await p.getByRole('button',{name:'Sign out',exact:true}).click();await expect(p.locator('#smart-ai-result')).toBeEmpty();}
 }finally{for(const c of contexts)await c.close();}
 await page.getByLabel('Confirm policy change',{exact:true}).check();await page.getByRole('button',{name:'Pause intelligence',exact:true}).click();await expect(page.locator('#status')).toHaveText('Intelligence paused.');await expect(page.getByRole('button',{name:'Preview guidance',exact:true})).toBeDisabled();await post(ad+'preview',{intent:'inventory-manager',params:{}},owner,409);
 for(const width of [320,390,768,1280]){await page.setViewportSize({width,height:900});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 expect(await page.evaluate(()=>({local:Object.keys(localStorage),session:Object.keys(sessionStorage)}))).toEqual({local:[],session:[]});
 await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(page.locator('#workspace')).toBeHidden();await expect(page.locator('#run')).toBeEmpty();await expect(page.locator('#evidence')).toBeEmpty();expect(errors).toEqual([]);expect(external).toEqual([]);
});
