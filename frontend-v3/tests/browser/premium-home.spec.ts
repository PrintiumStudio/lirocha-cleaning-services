import {expect,test} from '@playwright/test';

test('premium home preserves brand and provides two distinct quote paths',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 await page.goto('/');
 const hero=page.locator('.lr-editorial-hero');
 const photo=hero.locator('.lr-home-hero__photo');
 await expect(photo).toBeVisible();
 await expect.poll(()=>photo.evaluate((img: HTMLImageElement)=>img.complete&&img.naturalWidth>0)).toBe(true);
 await expect(hero.locator('.lr-editorial-hero__brand')).toHaveCount(0);
  await expect(page.getByRole('navigation',{name:'Main navigation'}).getByRole('img',{name:'Li Rocha Cleaning Services',exact:true})).toBeVisible();
 await expect(hero.getByRole('link',{name:'Get a free quote',exact:true})).toHaveAttribute('href','#quote');
 const start=hero.getByRole('link',{name:'Build your 3D estimate',exact:true});
 await start.focus();
 await page.keyboard.press('Enter');
 await expect(page).toHaveURL(/#estimate$/);
 await expect(page.getByRole('heading',{name:'Build your home in 3D',exact:true})).toBeVisible();
 await expect(page.locator('#estimate')).toContainText('Final price confirmed after a quick walkthrough.');
 await expect(hero.getByRole('link',{name:'Get a free quote',exact:true})).toBeEnabled();
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBeTruthy();
});

test('premium estimate has a local 2D fallback and sends nothing when opening the quote',async({page})=>{
 let submissions=0;
 await page.route('**/send-quote.php',route=>{submissions++;return route.abort();});
 await page.addInitScript(()=>{
  const original=HTMLCanvasElement.prototype.getContext;
  HTMLCanvasElement.prototype.getContext=function(type: string,...args: unknown[]){
   if(type.startsWith('webgl'))return null;
   return Reflect.apply(original,this,[type,...args]);
  } as typeof original;
 });
 await page.goto('/');
 await page.getByRole('link',{name:'Build your 3D estimate',exact:true}).click();
 const estimator=page.locator('#estimate');
 await estimator.getByRole('button',{name:'Add Kitchen',exact:true}).click();
 await estimator.getByRole('button',{name:'Add Bedroom',exact:true}).click();
 await expect(estimator.locator('.lr-est-scene')).toHaveAttribute('data-renderer','2d');
 await expect(estimator.locator('.lr-est-scene')).toHaveAttribute('data-room-count','2');
 await estimator.getByLabel('City',{exact:true}).selectOption('Nashua');
 await estimator.getByRole('button',{name:'Request this quote →',exact:true}).click();
 await expect(page.locator('#request #city')).toHaveValue('Nashua');
 await expect(page.locator('#request #details')).toHaveValue(/Bedroom[\s\S]*Kitchen|Kitchen[\s\S]*Bedroom/);
 expect(submissions).toBe(0);
});

test('public-origin estimate uses only the conventional form and confirms only after acceptance',async({context,page,request,baseURL})=>{
 const origin='https://lirochacleaningservices.com';
 const submissions: URLSearchParams[]=[];
 let accept=false;
 // Mirror the CI preview to the exact public origin with zero external requests.
 await context.route('**/*',async route=>{
  const url=new URL(route.request().url());
  if(url.origin!==origin)return route.abort();
  if(url.pathname==='/send-quote.php'){
   expect(route.request().method()).toBe('POST');
   submissions.push(new URLSearchParams(route.request().postData()??''));
   return route.fulfill({status:accept?200:500,json:{success:accept}});
  }
  if(route.request().method()!=='GET'||!baseURL)return route.abort();
  const local=new URL(baseURL);local.pathname=url.pathname;local.search=url.search;
  return route.fulfill({response:await request.get(local.href,{maxRedirects:0})});
 });
 await page.addInitScript(()=>{
  const original=HTMLCanvasElement.prototype.getContext;
  HTMLCanvasElement.prototype.getContext=function(type: string,...args: unknown[]){
   if(type.startsWith('webgl'))return null;
   return Reflect.apply(original,this,[type,...args]);
  } as typeof original;
 });
 await page.goto(origin+'/');
 const form=page.locator('#request'),e=page.locator('#estimate');
 await e.getByRole('button',{name:'Add Kitchen',exact:true}).click();
 await e.getByRole('button',{name:'Request this quote →',exact:true}).click();
 await expect(form.getByText('Your room summary is for reference only.',{exact:false})).toBeVisible();
 await expect(form.locator('#details')).toHaveValue(/Kitchen/);
 expect(submissions).toHaveLength(0);
 await form.locator('#name').fill('Synthetic QA');
 await form.locator('#email').fill('qa@example.invalid');
 await form.locator('#phone').fill('5550100');
 const send=form.getByRole('button',{name:'Request Free Quote'}),status=form.locator('#quote-status');
 await send.click();
 await expect(status).toContainText('Unable to send');
 await expect(form.locator('#details')).toHaveValue(/Kitchen/);
 expect(submissions).toHaveLength(1);
 accept=true;
 await send.click();
 await expect(status).toContainText('Your quote request was sent successfully.');
 await expect(form.locator('#details')).toHaveValue('');
 expect(submissions).toHaveLength(2);
 expect([...submissions[1].keys()].sort()).toEqual(['city','email','message','name','phone','service']);
 expect(submissions[1].get('message')).toMatch(/Kitchen[\s\S]*Not verified by the quote service/);
});

test('premium v2 keeps the approved colors and estimator brand',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 await expect(page.locator('meta[name=theme-color]')).toHaveAttribute('content','#071340');
 await expect(page.locator('.lr-site')).toHaveCSS('background-color','rgb(7, 19, 64)');
 const primary=page.getByRole('link',{name:'Build your 3D estimate'});
 await expect(primary).toHaveCSS('background-color','rgb(8, 124, 19)');await expect(primary).toHaveCSS('color','rgb(255, 255, 255)');
 await primary.hover();await expect(primary).toHaveCSS('background-color','rgb(6, 106, 16)');
 await expect(page.locator('#estimate .lr-est-brand')).toHaveText('Li Rocha Cleaning Services');
});
