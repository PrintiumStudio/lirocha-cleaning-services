import {test,expect} from '@playwright/test';
import type {Page,TestInfo} from '@playwright/test';

const cities=['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem'];
const services=['Residential Cleaning','Deep Cleaning','Move In / Move Out','Commercial Cleaning'];
const slide=(page:Page)=>page.locator('.lr-carousel__slide:not([hidden])');
async function documentFits(page:Page){
 const info=await page.evaluate(()=>({viewport:innerWidth,html:document.documentElement.scrollWidth,body:document.body.scrollWidth}));
 expect(info.html,'document width '+JSON.stringify(info)).toBeLessThanOrEqual(info.viewport+1);
 expect(info.body,'body width '+JSON.stringify(info)).toBeLessThanOrEqual(info.viewport+1);
}
async function visibleImages(page:Page){
 // Native lazy loading requires actual viewport intersection. In particular,
 // a quick footer-to-top jump can leave WebKit's lazy image pending.
 const images=page.locator('img:visible');
 const count=await images.count();
 expect(count,'visible Home images').toBeGreaterThanOrEqual(4);
 for(let i=0;i<count;i++){
  const img=images.nth(i);
  const src=await img.getAttribute('src');
  await img.scrollIntoViewIfNeeded();
  await expect(img,'image intersects viewport: '+src).toBeInViewport();
  await expect.poll(()=>img.evaluate((e:HTMLImageElement)=>({complete:e.complete,decoded:e.naturalWidth>0})),{message:'loaded image: '+src,timeout:15000}).toEqual({complete:true,decoded:true});
 }
 await page.evaluate(()=>scrollTo(0,0));
}
async function capture(page:Page,info:TestInfo,name:string){
 await page.evaluate(()=>document.fonts.ready);
 await page.screenshot({path:info.outputPath(name+'.png'),fullPage:true,animations:'disabled',caret:'hide'});
}
test.beforeEach(async({page,baseURL})=>{
 const origin=new URL(baseURL!).origin;
 const errors:string[]=[];const external:string[]=[];
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async route=>{
  const url=new URL(route.request().url());
  if(url.origin!==origin){external.push(url.origin);return route.abort();}
  // Every submission is synthetic; fail closed if not explicitly mocked below.
  if(route.request().method()!=='GET'&&route.request().method()!=='HEAD')return route.abort();
  await route.continue();
 });
 // Assert recorded errors after the scenario, including those from screenshot preparation.
 test.info().annotations.push({type:'network',description:'Loopback preview only; no real quote or external service'});
 page.once('close',()=>{});
 // Expose test-local evidence without injecting anything into application source.
 observations.set(page,{errors,external});
});
const observations=new WeakMap<Page,{errors:string[],external:string[]}>();
test.afterEach(async({page})=>{
 const o=observations.get(page);
 if(o){expect(o.errors,'uncaught browser errors').toEqual([]);expect(o.external,'outbound network requests').toEqual([]);}
});
test('complete Home visual evidence, semantic structure, and accessible navigation',async({page},info)=>{
 await page.goto('/');
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await expect(page.locator('html')).toHaveAttribute('lang','en');
 await expect(page.getByRole('main')).toHaveCount(1);
 await expect(page.getByRole('heading',{level:1})).toHaveCount(1);
 await expect(page.getByRole('contentinfo')).toHaveCount(1);
 await expect(page.locator('#services article h3')).toHaveText(services);
 await expect(page.locator('#areas li')).toHaveText(cities);
 await expect(page.locator('.lr-brand__poster')).toBeVisible();
 await expect(page.locator('.lr-brand__video')).not.toHaveAttribute('src',/.+/);
 const structure=await page.evaluate(()=>{
  const ids=[...document.querySelectorAll('[id]')].map(e=>e.id);
  return {duplicates:ids.filter((id,i)=>ids.indexOf(id)!==i),brokenAnchors:[...document.querySelectorAll<HTMLAnchorElement>('a[href^="#"]')].filter(a=>!document.getElementById(a.hash.slice(1))).map(a=>a.hash),
   unlabelled:[...document.querySelectorAll<HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement>('#request input,#request select,#request textarea')].filter(e=>!e.labels?.length).map(e=>e.id),
   missingAlt:[...document.images].filter(e=>!e.getAttribute('alt')).map(e=>e.src)};
 });
 expect(structure).toEqual({duplicates:[],brokenAnchors:[],unlabelled:[],missingAlt:[]});
 await documentFits(page);
 // Visit each visible image, including the native lazy footer logo, before capture.
 await visibleImages(page);
 await capture(page,info,'home-full');
 await page.screenshot({path:info.outputPath('home-first-viewport.png'),animations:'disabled',caret:'hide'});
 const nav=page.getByRole('navigation',{name:'Main navigation'});
 const toggle=nav.locator('button.lr-navbar__toggle');
 await expect(nav.getByRole('link',{name:'Free Quote',exact:true})).toBeVisible();
 if(await toggle.isVisible()){
  await expect(toggle).toHaveAccessibleName('Menu');
  await toggle.focus();await page.keyboard.press('Enter');
  await expect(toggle).toHaveAttribute('aria-expanded','true');await expect(toggle).toHaveAccessibleName('Close menu');
  await expect(nav.getByRole('link',{name:'Services',exact:true})).toBeVisible();
  await capture(page,info,'home-open-menu');
  await page.keyboard.press('Escape');await expect(toggle).toBeFocused();
  await expect(toggle).toHaveAttribute('aria-expanded','false');
 }
 const next=page.getByRole('button',{name:'Next slide'});await next.focus();await page.keyboard.press('Enter');
 await expect(slide(page)).toHaveAttribute('aria-label','2 of 2');
 await expect(next).toBeFocused();await visibleImages(page);
 await capture(page,info,'home-second-slide');
 await next.focus();await page.keyboard.press('ArrowLeft');await expect(slide(page)).toHaveAttribute('aria-label','1 of 2');
 await expect(page.locator('.lr-carousel__sr')).toContainText('Slide 1');
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 const controls=await page.locator('.lr-carousel__controls button,.lr-editorial-hero__actions a,#services .btn,#about .btn,#request button,.lr-footer-nav a,.lr-footer-contact a').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {name:e.textContent?.trim(),width:r.width,height:r.height};}));
 expect(controls.length).toBeGreaterThan(10);
 for(const c of controls){expect(c.width,c.name).toBeGreaterThanOrEqual(44);expect(c.height,c.name).toBeGreaterThanOrEqual(44);}
});
test('simulated 200 percent text reflow and forced-colors keyboard access',async({page},info)=>{
 await page.goto('/');await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
 await documentFits(page);
 for(const sel of ['.lr-cinematic','.lr-editorial-hero','#services','#about','#areas','#quote','.lr-premium-footer']){
  expect(await page.locator(sel).evaluate(e=>e.scrollWidth<=e.clientWidth+1),sel).toBe(true);
 }
 const quote=page.getByRole('navigation',{name:'Main navigation'}).getByRole('link',{name:'Free Quote',exact:true});
 await expect(quote).toBeVisible();
 await page.evaluate(()=>scrollTo(0,0));await capture(page,info,'home-text-200-percent');
 await page.emulateMedia({forcedColors:'active'});
 const footer=page.getByRole('navigation',{name:'Footer navigation'});
 await footer.getByRole('link',{name:'Home',exact:true}).focus();await page.keyboard.press('Tab');
 await expect(footer.getByRole('link',{name:'Services',exact:true})).toBeFocused();
 await documentFits(page);
 await page.evaluate(()=>scrollTo(0,0));await capture(page,info,'home-forced-colors');
});
test('logo motion capability, poster fallback and local-only quote interaction',async({page,browserName},info)=>{
 await page.emulateMedia({reducedMotion:'no-preference'});
 const sent:string[]=[];let ok=true;
 await page.route('**/send-quote.php',async route=>{
  expect(route.request().method()).toBe('POST');sent.push(route.request().postData()??'');
  await route.fulfill({status:ok?200:500,contentType:'application/json',body:JSON.stringify({success:ok})});
 });
 await page.goto('/');
 const video=page.locator('.lr-brand__video'),poster=page.locator('.lr-brand__poster');
 if(browserName==='chromium'){
  await expect(video).toHaveAttribute('src','/assets/brand/lirocha_logo_loop_transparent.webm');
  await expect.poll(()=>video.evaluate((e:HTMLVideoElement)=>!e.paused&&e.readyState>=2),{timeout:15000}).toBe(true);
  const properties=await video.evaluate((e:HTMLVideoElement)=>{const c=document.createElement('canvas');c.width=e.videoWidth;c.height=e.videoHeight;const ctx=c.getContext('2d')!;ctx.drawImage(e,0,0);return {alpha:ctx.getImageData(0,0,1,1).data[3],muted:e.muted,loop:e.loop,width:e.videoWidth,height:e.videoHeight};});
  expect(properties).toEqual({alpha:0,muted:true,loop:true,width:480,height:230});
  await page.getByRole('button',{name:'Pause logo animation'}).click();await expect(poster).toBeVisible();
 }else{
  await expect(video).not.toHaveAttribute('src',/.+/);await expect(poster).toBeVisible();
 }
 await page.emulateMedia({reducedMotion:'reduce'});await expect(video).not.toHaveAttribute('src',/.+/);
 const form=page.locator('#request');
 const fill=async()=>{await form.getByLabel('Full name').fill('Synthetic Home QA');await form.getByLabel('Phone number').fill('5550100');await form.getByLabel('Email address').fill('qa@example.invalid');await form.getByLabel('City',{exact:true}).selectOption('Manchester');await form.getByLabel('Tell us about your space').fill('Mock only');};
 await fill();await form.getByRole('button',{name:'Request Free Quote'}).click();await expect(form.locator('#quote-status')).toContainText('Thank you!');
 expect(new URLSearchParams(sent[0]).get('message')).toBe('Mock only');expect(new URLSearchParams(sent[0]).get('email')).toBe('qa@example.invalid');await expect(form.getByLabel('Full name')).toHaveValue('');
 ok=false;await fill();await form.getByRole('button',{name:'Request Free Quote'}).click();await expect(form.locator('#quote-status')).toContainText('Unable to send');await expect(form.getByLabel('Full name')).toHaveValue('Synthetic Home QA');expect(sent).toHaveLength(2);
 await form.screenshot({path:info.outputPath('quote-mocked-failure.png'),animations:'disabled',caret:'hide'});
});

test('H3 canonical metadata and genuine static crawler resources',async({page,request})=>{
 await page.goto('/');
 await expect(page.locator('link[rel="canonical"]')).toHaveCount(1);
 await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href','https://lirochacleaningservices.com/');
 await expect(page).toHaveTitle('Li Rocha Cleaning Services | Manchester, NH');
 const meta=await page.evaluate(()=>{
  const value=(selector:string)=>document.querySelector<HTMLMetaElement>(selector)?.content;
  return {description:value('meta[name="description"]'),ogTitle:value('meta[property="og:title"]'),ogDescription:value('meta[property="og:description"]'),ogUrl:value('meta[property="og:url"]'),ogImage:value('meta[property="og:image"]'),ogType:value('meta[property="og:type"]'),ogAlt:value('meta[property="og:image:alt"]'),card:value('meta[name="twitter:card"]'),twitterTitle:value('meta[name="twitter:title"]'),twitterDescription:value('meta[name="twitter:description"]'),twitterImage:value('meta[name="twitter:image"]'),twitterAlt:value('meta[name="twitter:image:alt"]')};
 });
 expect(meta.description).toContain('Manchester');
 expect(meta.ogTitle).toBe(await page.title());expect(meta.twitterTitle).toBe(meta.ogTitle);
 expect(meta.ogDescription).toBe(meta.description);expect(meta.twitterDescription).toBe(meta.description);
 expect(meta.ogUrl).toBe('https://lirochacleaningservices.com/');expect(meta.ogType).toBe('website');
 expect(meta.ogImage).toBe('https://lirochacleaningservices.com/assets/images/cleaning-01.webp');
 expect(meta.twitterImage).toBe(meta.ogImage);expect(meta.card).toBe('summary_large_image');
 expect(meta.ogAlt).toBeTruthy();expect(meta.twitterAlt).toBe(meta.ogAlt);
 const previewImage=await request.get(new URL(meta.ogImage!).pathname);
 expect(previewImage.status()).toBe(200);expect(previewImage.headers()['content-type']).toMatch(/^image\/webp/);
 expect((await previewImage.body()).length).toBeGreaterThan(1000);
 const robots=await request.get('/robots.txt');expect(robots.status()).toBe(200);expect(robots.headers()['content-type']).toMatch(/^text\/plain(?:;|$)/i);
 expect((await robots.text()).trim().split(/\r?\n/)).toEqual(['User-agent: *','Disallow: /admin/','Disallow: /api/','Disallow: /send-quote.php','Sitemap: https://lirochacleaningservices.com/sitemap.xml']);
 const sitemap=await request.get('/sitemap.xml');expect(sitemap.status()).toBe(200);expect(sitemap.headers()['content-type']).toMatch(/^(?:application|text)\/xml(?:;|$)/i);
 const xml=await sitemap.text();
 const parsed=await page.evaluate(xml=>{
  const doc=new DOMParser().parseFromString(xml,'application/xml'),ns='http://www.sitemaps.org/schemas/sitemap/0.9';
  return {errors:doc.getElementsByTagName('parsererror').length,root:doc.documentElement.localName,namespace:doc.documentElement.namespaceURI,urls:doc.getElementsByTagNameNS(ns,'url').length,locs:Array.from(doc.getElementsByTagNameNS(ns,'loc')).map(n=>n.textContent),children:Array.from(doc.documentElement.children).map(n=>n.localName)};
 },xml);
 expect(parsed).toEqual({errors:0,root:'urlset',namespace:'http://www.sitemaps.org/schemas/sitemap/0.9',urls:1,locs:['https://lirochacleaningservices.com/'],children:['url']});
 expect(xml).not.toMatch(/\/(?:admin\/|api\/|send-quote\.php)/);
});
