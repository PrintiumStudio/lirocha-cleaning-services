import {test,expect} from '@playwright/test';
import {resolve,sep} from 'node:path';
import {existsSync} from 'node:fs';
test.beforeEach(async({page,baseURL},info)=>{
 if(info.title.includes('@webgl-reference')){
  await page.route('**/*',route=>new URL(route.request().url()).origin===baseURL?route.continue():route.abort());
  const root=resolve('../three-runtime/out/public/assets/three/r187');
  await page.route('**/assets/three/r187/**',async route=>{
   const rel=new URL(route.request().url()).pathname.slice('/assets/three/r187/'.length);
   const path=resolve(root,rel);
   if(!path.startsWith(root+sep)||!path.endsWith('.js')||!existsSync(path))return route.abort();
   await route.fulfill({path,contentType:'text/javascript'});
  });
  return;
 }
 // Explicit deterministic fallback across engines, not evidence of real WebGL.
 await page.addInitScript(()=>{const original=HTMLCanvasElement.prototype.getContext;HTMLCanvasElement.prototype.getContext=function(type:string,...args:unknown[]){if(type.startsWith('webgl'))return null;return Reflect.apply(original,this,[type,...args]);} as typeof original;});
 await page.route('**/*',route=>new URL(route.request().url()).origin===baseURL?route.continue():route.abort());
});
test('accessible navigation, keyboard carousel and complete-page reflow',async({page},info)=>{
 await page.goto('/');
 const nav=page.getByRole('navigation',{name:'Main navigation'});
 await expect(nav).toBeVisible();
 if(info.project.name.endsWith('mobile-width')){
  const menu=nav.locator('button.lr-navbar__toggle');await expect(menu).toHaveAccessibleName('Menu');await menu.focus();await page.keyboard.press('Enter');
  await expect(menu).toHaveAccessibleName('Close menu');await expect(menu).toHaveAttribute('aria-expanded','true');await page.keyboard.press('Escape');
  await expect(menu).toHaveAccessibleName('Menu');await expect(menu).toHaveAttribute('aria-expanded','false');await expect(menu).toBeFocused();
 }
 const carousel=page.getByRole('region',{name:'Cleaning services slideshow'});
 await expect(carousel.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 const next=carousel.getByRole('button',{name:'Next slide'});await next.focus();await page.keyboard.press('Enter');
 await expect(carousel.locator('figure:not([hidden])')).toHaveAttribute('aria-label',/^2 of /);
 await page.keyboard.press('ArrowLeft');await expect(carousel.locator('figure:not([hidden])')).toHaveAttribute('aria-label',/^1 of /);
 await expect(page.getByRole('heading',{level:1})).toHaveCount(1);
 for(const id of ['services','about','areas','estimate','quote'])await expect(page.locator('#'+id)).toHaveCount(1);
 for(const width of [320,390,768,1024,1440]){
  await page.setViewportSize({width,height:900});
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'page width '+width).toBe(true);
 }
 await page.setViewportSize({width:320,height:700});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'simulated 200% root text').toBe(true);
 await page.screenshot({path:info.outputPath('reflow-200-percent.png'),fullPage:true,animations:'disabled'});
});
test('canonical quote fallback, accessible fields and blocked real structured submission',async({page},info)=>{
 let posted=0;await page.route('**/send-quote.php',route=>{posted++;return route.fulfill({status:200,contentType:'application/json',body:'{"success":true}'});});
 await page.goto('/');const e=page.locator('#estimate'),f=page.locator('#request');
 await expect(e.getByRole('button',{name:'Request this quote →'})).toBeDisabled();
 for(const room of ['Bedroom','Bathroom','Kitchen','Living','Dining','Office','Laundry','Hall'])await e.getByRole('button',{name:'Add '+room,exact:true}).click();
 await expect(e.locator('.lr-est-scene')).toHaveAttribute('data-renderer','2d');
 await expect(e.locator('.lr-est-total')).toHaveText('Estimated price: $164');
 await e.getByLabel('Cleaning type',{exact:true}).selectOption('deep');await e.getByLabel('Frequency',{exact:true}).selectOption('weekly');await e.getByLabel('City',{exact:true}).selectOption('Nashua');
 await expect(e.locator('.lr-est-total')).toHaveText('Estimated price: $209');await expect(e.locator('.lr-est-totals')).toContainText('5h 8m');
 await e.getByRole('button',{name:'Request this quote →'}).click();
 await expect(f.getByLabel('Full name')).toBeFocused();await f.getByLabel('Full name').fill('Synthetic QA');await f.getByLabel('Phone number').fill('5550100');await f.getByLabel('Email address').fill('qa@example.invalid');
 await expect(f.getByLabel('City',{exact:true})).toHaveValue('Nashua');
 await expect(f.getByLabel('Cleaning service')).toHaveValue('Deep Cleaning');
 await f.getByRole('button',{name:'Request Free Quote'}).click();await expect(f.locator('#quote-status')).toContainText('Unable to send');expect(posted).toBe(0);
 await e.screenshot({path:info.outputPath('estimator-fallback.png'),animations:'disabled'});
});

test('real static robots and canonical XML sitemap without SPA fallback',async({request,page})=>{
 const robots=await request.get('/robots.txt');expect(robots.status()).toBe(200);
 expect(robots.headers()['content-type']).toMatch(/^text\/plain(?:;|$)/i);
 const directives=(await robots.text()).trim().split(/\r?\n/);
 expect(directives).toEqual(['User-agent: *','Disallow: /admin/','Disallow: /api/','Disallow: /send-quote.php','Sitemap: https://lirochacleaningservices.com/sitemap.xml']);
 const sitemap=await request.get('/sitemap.xml');expect(sitemap.status()).toBe(200);
 expect(sitemap.headers()['content-type']).toMatch(/^(?:application|text)\/xml(?:;|$)/i);
 const xml=await sitemap.text();
 const parsed=await page.evaluate(xml=>{
  const doc=new DOMParser().parseFromString(xml,'application/xml');
  const ns='http://www.sitemaps.org/schemas/sitemap/0.9';
  return {error:doc.getElementsByTagName('parsererror').length,root:doc.documentElement.localName,namespace:doc.documentElement.namespaceURI,urls:Array.from(doc.getElementsByTagNameNS(ns,'url')).length,locations:Array.from(doc.getElementsByTagNameNS(ns,'loc')).map(n=>n.textContent),rootChildren:Array.from(doc.documentElement.children).map(n=>n.localName)};
 },xml);
 expect(parsed).toEqual({error:0,root:'urlset',namespace:'http://www.sitemaps.org/schemas/sitemap/0.9',urls:1,locations:['https://lirochacleaningservices.com/'],rootChildren:['url']});
 expect(xml).not.toMatch(/\/(?:admin\/|api\/|send-quote\.php)/);
});

test('canonical eight-room WebGL visual reference @webgl-reference',async({page},info)=>{
 await page.goto('/');
 const e=page.locator('#estimate'),scene=e.locator('.lr-est-scene');
 for(const room of ['Bedroom','Bathroom','Kitchen','Living','Dining','Office','Laundry','Hall'])await e.getByRole('button',{name:'Add '+room,exact:true}).click();
 await e.getByRole('group',{name:'Bathroom 2 size'}).getByRole('button',{name:'S',exact:true}).click();
 await e.getByRole('group',{name:'Kitchen 3 size'}).getByRole('button',{name:'L',exact:true}).click();
 await e.getByRole('button',{name:'Heavy Kitchen 3'}).click();
 await e.getByRole('group',{name:'Hall 8 size'}).getByRole('button',{name:'S',exact:true}).click();
 await expect(e.getByLabel('Cleaning type',{exact:true})).toHaveValue('residential');
 await expect(e.getByLabel('Frequency',{exact:true})).toHaveValue('onetime');
 await expect(e.getByLabel('City',{exact:true})).toHaveValue('Manchester');
 await expect(e.locator('.lr-est-total')).toHaveText('Estimated price: $194');
 await expect(e.locator('.lr-est-totals')).toContainText('4h 2m');
 await scene.scrollIntoViewIfNeeded();
 await expect(scene).toHaveAttribute('data-renderer','webgl',{timeout:25000});
 await expect(scene).toHaveAttribute('data-room-count','8');
 const canvas=scene.locator('canvas');
 const colors=()=>canvas.evaluate((c:HTMLCanvasElement)=>{const gl=c.getContext('webgl2');if(!gl||gl.isContextLost())return 0;const p=new Uint8Array(4),seen=new Set<string>();for(let y=1;y<12;y++)for(let x=1;x<12;x++){gl.readPixels(Math.floor(c.width*x/12),Math.floor(c.height*y/12),1,1,gl.RGBA,gl.UNSIGNED_BYTE,p);seen.add(Array.from(p).join(','));}return seen.size;});
 await expect.poll(colors,{timeout:10000}).toBeGreaterThan(2);
 await e.screenshot({path:info.outputPath('estimator-canonical-webgl.png'),animations:'disabled'});
 await scene.screenshot({path:info.outputPath('house-canonical-webgl.png'),animations:'disabled'});
});
