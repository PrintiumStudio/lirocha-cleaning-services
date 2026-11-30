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
