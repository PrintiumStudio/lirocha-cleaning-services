import {test,expect,type Page,type APIRequestContext} from '@playwright/test';
import {randomUUID} from 'node:crypto';
import {decodeOverview,total} from '../src/workspace/contracts';
import {navigation} from '../src/workspace/navigation';
const E=process.env;
const A=E.SYNMERON_WORKSPACE_A!,B=E.SYNMERON_WORKSPACE_B!,UA=E.LR_TENANT_A_URL!,UB=E.LR_TENANT_B_URL!,P=E.LR_PLATFORM_URL!;
const owner='owner@example.invalid',pwA=E.LR_OWNER_PW!,pwB=E.LR_TENANT_B_PW!;
const write=(a:object)=>({...a,confirmed:true,request_key:randomUUID()});
const basePath='/api/v1/';
async function post(request:APIRequestContext,base:string,path:string,data:unknown,token='',code=200){
 const r=await request.post(base+basePath+path,{headers:{Origin:base,...(token?{Authorization:'Bearer '+token}:{})},data});
 expect(r.status(),path).toBe(code);return r.json();
}
async function get(request:APIRequestContext,base:string,path:string,token='',code=200){
 const r=await request.get(base+basePath+path,{headers:{...(token?{Authorization:'Bearer '+token}:{})}});
 expect(r.status(),path).toBe(code);return r.json();
}
const loginToken=async(request:APIRequestContext,base:string,email:string,password:string)=>(await post(request,base,'auth/login',{email,password})).token as string;
const platform=async(request:APIRequestContext)=>(await post(request,P,'platform/auth/login',{email:'platform@example.invalid',password:E.LR_PLATFORM_PW!})).token as string;
const metrics=(page:Page)=>page.getByTestId('metric-clients');
const signInButton=(page:Page)=>page.getByRole('button',{name:'Sign in',exact:true});
const refreshButton=(page:Page)=>page.getByRole('button',{name:'Refresh access',exact:true});
const dashboard=(page:Page)=>page.getByRole('heading',{name:'Dashboard',exact:true,level:1});
const waitReady=async(page:Page)=>{await expect(dashboard(page)).toBeVisible();await expect(page.getByText('Verified session',{exact:true})).toBeVisible();};
async function signIn(page:Page,base:string,email=owner,password=base===A?pwA:pwB){
 await page.goto(base);await expect(signInButton(page)).toBeEnabled();
 await page.getByLabel('Email',{exact:false}).fill(email);await page.getByLabel('Password',{exact:false}).fill(password);await signInButton(page).click();await waitReady(page);
}
async function refresh(page:Page){await refreshButton(page).click();await expect(page.getByText('Verified session',{exact:true})).toBeVisible();}
async function fits(page:Page){expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
async function noStorage(page:Page){expect(await page.evaluate(async()=>[localStorage.length,sessionStorage.length,document.cookie,(await indexedDB.databases()).length,(await navigator.serviceWorker.getRegistrations()).length])).toEqual([0,0,'',0,0]);}
async function counts(page:Page,request:APIRequestContext,upstream:string,pw:string){
 const t=await loginToken(request,upstream,owner,pw);
 try{const o=decodeOverview(await get(request,upstream,'admin/overview',t));const fmt=(n:number)=>new Intl.NumberFormat('en-US').format(n);
 for(const [k,n] of Object.entries({clients:o.clients,leads:total(o.leads),estimates:total(o.estimates),upcoming:o.upcoming}))await expect(page.getByTestId('metric-'+k).locator('.metric-value')).toHaveText(fmt(n));
 }finally{await post(request,upstream,'auth/logout',{},t);}
}
test('owner dashboard equals authenticated Core aggregates',async({page,request})=>{
 await signIn(page,A);await expect(page.getByRole('heading',{name:'Synthetic Li Rocha',exact:true})).toBeVisible();
 await counts(page,request,UA,pwA);await expect(page.getByRole('heading',{name:'Operational status'})).toBeVisible();
 await expect(page.getByRole('navigation',{name:'Module navigation'}).getByRole('button')).toHaveCount(19);
 await expect(page.getByText('Commercial billing is disabled.',{exact:false})).toBeVisible();
 await noStorage(page);
});
test('two companies in one browser context retain independent data and logout',async({context,request})=>{
 const a=await context.newPage(),b=await context.newPage();await signIn(a,A);await signIn(b,B);
 await expect(a.getByRole('heading',{name:'Synthetic Li Rocha',exact:true})).toBeVisible();await expect(b.getByRole('heading',{name:'Synthetic Evergreen',exact:true})).toBeVisible();
 await counts(a,request,UA,pwA);await counts(b,request,UB,pwB);
 await a.getByRole('button',{name:'Sign out',exact:true}).click();await expect(signInButton(a)).toBeVisible();await expect(metrics(a)).toHaveCount(0);
 await b.bringToFront();await expect(metrics(b)).toBeVisible();await expect(b.getByRole('heading',{name:'Synthetic Evergreen',exact:true})).toBeVisible();
 await noStorage(a);await noStorage(b);
});
test('staff and viewer authenticate using existing RBAC, no module operations exposed',async({page})=>{
 for(const [email,pw,role] of [['staff@example.invalid',E.LR_STAFF_PW!,'staff'],['viewer@example.invalid',E.LR_VIEWER_PW!,'viewer']]){
  await signIn(page,A,email,pw);await expect(page.locator('.ws-access dd').filter({hasText:new RegExp('^'+role+'$')})).toBeVisible();
  await page.getByRole('navigation',{name:'Module navigation'}).getByRole('button',{name:'Finance',exact:true}).click();
  await expect(page.getByRole('heading',{name:'Finance',exact:true,level:1})).toBeVisible();
  await expect(page.getByText('Module workspace pending',{exact:true})).toBeVisible();
  await expect(page.getByRole('button',{name:'Back to dashboard'})).toBeVisible();await page.getByRole('button',{name:'Sign out',exact:true}).click();
  await expect(signInButton(page)).toBeEnabled();
 }
});
test('four viewports, both themes, keyboard navigation and all 18 module routes',async({page})=>{
 await signIn(page,A);
 const nav=page.getByRole('navigation',{name:'Module navigation'});
 for(const w of [1280,768,390,320]){
  await page.setViewportSize({width:w,height:900});await fits(page);
  await page.getByRole('button',{name:'Switch to light theme'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','light');await fits(page);
  await page.getByRole('button',{name:'Switch to dark theme'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','dark');
  if(w<=860){await page.getByRole('button',{name:'Open navigation'}).click();await expect(nav).toBeVisible();await expect(nav.getByRole('button',{name:'Dashboard',exact:true})).toBeFocused();await page.keyboard.press('Escape');await expect(page.getByRole('button',{name:'Open navigation'})).toBeFocused();}
 }
 await page.setViewportSize({width:1280,height:900});await expect(nav.getByRole('button')).toHaveCount(19);
 for(const n of navigation){
  await nav.getByRole('button',{name:n.name,exact:true}).click();await expect(page.getByRole('heading',{name:n.name,exact:true,level:1})).toBeVisible();
  await expect(page.getByText('Module workspace pending',{exact:true})).toBeVisible();await expect(page.getByRole('heading',{name:n.name,exact:true,level:1})).toBeFocused();
 }
 await page.getByRole('button',{name:'Back to dashboard'}).click();await waitReady(page);await fits(page);
});
test('invalid credentials and real server rate limiting',async({page})=>{
 await page.goto(A);await expect(signInButton(page)).toBeEnabled();
 const email='invalid-11b@example.invalid';
 for(let i=0;i<6;i++){
  await page.getByLabel('Email',{exact:false}).fill(email);await page.getByLabel('Password',{exact:false}).fill('Synthetic-invalid-password-1234');
  await signInButton(page).click();await expect(page.getByRole('status')).toContainText(i===5?'Too many sign-in attempts':'Invalid email or password');await expect(metrics(page)).toHaveCount(0);
 }
});
test('logout revokes, revoked token is denied, reload never restores session',async({page,request})=>{
 const loginAndCapture=async()=>{const outgoing=page.waitForRequest(r=>r.url()===A+basePath+'admin/overview');await signIn(page,A);const token=(await (await outgoing).allHeaders())['authorization'].slice(7);return token;};
 const t=await loginAndCapture();await page.getByRole('button',{name:'Sign out',exact:true}).click();
 await expect(page.getByRole('status')).toContainText('Server revocation confirmed');await get(request,UA,'me',t,401);
 const t2=await loginAndCapture();await post(request,UA,'auth/logout',{},t2);
 await refreshButton(page).click();await expect(page.getByRole('status')).toContainText('Session expired or revoked');await expect(metrics(page)).toHaveCount(0);
 await signIn(page,A);await page.reload();await expect(signInButton(page)).toBeEnabled();await expect(metrics(page)).toHaveCount(0);await noStorage(page);
});
test('gateway rejects foreign tokens, platform tokens, arbitrary paths and origins',async({request})=>{
 const at=await loginToken(request,UA,owner,pwA),bt=await loginToken(request,UB,owner,pwB),pt=await platform(request);
 try{
  await get(request,A,'me',at);await get(request,B,'me',bt);await get(request,B,'me',at,401);await get(request,A,'me',bt,401);await get(request,A,'me',pt,401);
  for(const path of ['leads','platform/me','tenant/members/list','admin/overview?tenant=other','admin%2foverview'])expect((await request.get(A+basePath+path,{headers:{Authorization:'Bearer '+at}})).status()).toBe(404);
  expect((await request.post(A+basePath+'auth/logout',{headers:{Origin:'https://external.invalid',Authorization:'Bearer '+at},data:{}})).status()).toBe(403);
  expect((await request.get(A+basePath+'tenant/context',{headers:{Origin:B}})).status()).toBe(403);
  expect((await request.get(A+basePath+'tenant/context',{headers:{'Sec-Fetch-Site':'cross-site'}})).status()).toBe(403);
  expect((await request.post(A+basePath+'admin/overview',{headers:{Origin:A,Authorization:'Bearer '+at},data:{}})).status()).toBe(405);
  expect((await request.get(A+basePath+'me')).status()).toBe(401);
  const response=await request.get(A);expect(response.headers()['cache-control']).toBe('no-store');expect(response.headers()['content-security-policy']).toContain("frame-ancestors 'none'");
  expect(response.headers()['access-control-allow-origin']).toBeUndefined();
 }finally{await post(request,UA,'auth/logout',{},at);await post(request,UB,'auth/logout',{},bt);await post(request,P,'platform/auth/logout',{},pt);}
});
test('real CRM module disable hides operational counts and licensed navigation, then restore',async({page,request})=>{
 const pt=await platform(request);await signIn(page,A);
 const org=E.LR_TENANT_A_ID!;let changed=false;
 try{
  const event=await post(request,P,'platform/modules/event',write({organization_id:org,module:'crm',expected_version:0,enabled:false}),pt,201);changed=true;
  expect(event.effective_modules).not.toContain('crm');
  await refresh(page);await expect(metrics(page)).toHaveCount(0);await expect(page.getByText('CRM unavailable',{exact:true})).toBeVisible();
  await expect(page.getByRole('navigation',{name:'Module navigation'}).getByRole('button',{name:'CRM',exact:true})).toHaveCount(0);
 }finally{
  if(changed)await post(request,P,'platform/modules/event',write({organization_id:org,module:'crm',expected_version:1,enabled:true}),pt,201);
  await post(request,P,'platform/auth/logout',{},pt);
 }
 await refresh(page);await expect(metrics(page)).toBeVisible();
});
test('real license suspension clears session and restoring license requires sign-in',async({page,request})=>{
 const pt=await platform(request);await signIn(page,A);const id=E.LR_TENANT_A_LICENSE!;
 const before=await post(request,P,'platform/licenses/get',{license_id:id},pt);let changed=false;
 try{
  await post(request,P,'platform/licenses/event',write({license_id:id,expected_version:before.version,state:'suspended'}),pt,201);changed=true;
  await refreshButton(page).click();await expect(page.getByText('Tenant access is inactive.',{exact:false})).toBeVisible();await expect(metrics(page)).toHaveCount(0);await expect(signInButton(page)).toHaveCount(0);
 }finally{
  if(changed)await post(request,P,'platform/licenses/event',write({license_id:id,expected_version:before.version+1,state:'active'}),pt,201);
  await post(request,P,'platform/auth/logout',{},pt);
 }
 await page.getByRole('button',{name:'Check access'}).click();await expect(signInButton(page)).toBeEnabled();await signIn(page,A);await expect(metrics(page)).toBeVisible();
});
test('offline clears private data and reconnect requires a fresh login',async({page,context})=>{
 await signIn(page,A);await context.setOffline(true);await expect(page.getByRole('status')).toContainText('Offline. Private data cleared.');await expect(metrics(page)).toHaveCount(0);
 await context.setOffline(false);await expect(signInButton(page)).toBeEnabled();await expect(metrics(page)).toHaveCount(0);
 await signIn(page,A);await expect(metrics(page)).toBeVisible();await noStorage(page);
});
test('controlled malformed API response is rejected without exposing stale values',async({page})=>{
 await signIn(page,A);await page.route(A+basePath+'admin/overview',route=>route.fulfill({status:200,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:JSON.stringify({clients:-1,leads:{new:1},estimates:[],jobs:[],upcoming:0})}));
 await refreshButton(page).click();await expect(page.getByRole('status')).toContainText('Connection or response unavailable');await expect(metrics(page)).toHaveCount(0);
 await page.unroute(A+basePath+'admin/overview');await page.getByRole('button',{name:'Check access'}).click();await expect(signInButton(page)).toBeEnabled();await signIn(page,A);await expect(metrics(page)).toBeVisible();
 expect(()=>decodeOverview({clients:0,leads:[1],estimates:[],jobs:[],upcoming:0})).toThrow();
});
test('controlled delayed response cannot resurrect a session after sign-out',async({page})=>{
 await signIn(page,A);let release!:()=>void,seen!:()=>void;const waiting=new Promise<void>(r=>{seen=r;}),gate=new Promise<void>(r=>{release=r;});
 await page.route(A+basePath+'admin/overview',async route=>{try{const response=await route.fetch();seen();await gate;await route.fulfill({response});}catch{/* aborted stale request */seen();}});
 try{await refreshButton(page).click();await waiting;await expect(metrics(page)).toHaveCount(0);await page.getByRole('button',{name:'Sign out',exact:true}).click();await expect(signInButton(page)).toBeVisible();release();await expect(page.getByRole('status')).toContainText('Server revocation confirmed');await expect(metrics(page)).toHaveCount(0);}
 finally{release();await page.unrouteAll({behavior:'wait'});}
 await noStorage(page);
});
