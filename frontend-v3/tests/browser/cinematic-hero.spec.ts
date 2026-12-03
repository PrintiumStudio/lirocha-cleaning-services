import {test,expect} from '@playwright/test';
import type {Page} from '@playwright/test';
const active=(page:Page)=>page.locator('.lr-carousel__slide:not([hidden])');
async function swipe(page:Page,dx:number,dy:number,cancel=false){
 await active(page).evaluate((el,{dx,dy,cancel})=>{
  const start={pointerId:9,pointerType:'touch',isPrimary:true,bubbles:true,clientX:150,clientY:80};
  el.dispatchEvent(new PointerEvent('pointerdown',start));
  if(cancel)el.dispatchEvent(new PointerEvent('pointercancel',start));
  el.dispatchEvent(new PointerEvent('pointerup',{...start,clientX:150+dx,clientY:80+dy}));
 },{dx,dy,cancel});
}
test('cinematic SSR and original links, images, and disclosure',async({browser,baseURL})=>{
 const context=await browser.newContext({javaScriptEnabled:false});
 try{const page=await context.newPage();await page.goto(baseURL!);
  await expect(page.locator('h1')).toHaveCount(1);await expect(page.locator('h1')).toContainText('A cleaner home.');
  await expect(active(page)).toHaveCount(1);await expect(active(page)).toHaveAttribute('aria-label','1 of 2');
  await expect(active(page).getByText('Illustrative photo')).toBeVisible();
  await expect(active(page).locator('img')).toHaveAttribute('fetchpriority','high');
  await expect(page.locator('.lr-carousel__controls')).not.toBeVisible();
  const hero=page.locator('.lr-editorial-hero');
  await expect(hero.getByRole('link',{name:'Get a free quote',exact:true})).toHaveAttribute('href','#quote');
  await expect(hero.getByRole('link',{name:'Call (603) 406-3799',exact:true})).toHaveAttribute('href','tel:+16034063799');
  await expect(hero.locator('.lr-editorial-hero__brand')).toHaveCount(0);
  await expect(page.getByRole('navigation',{name:'Main navigation'}).getByRole('img',{name:'Li Rocha Cleaning Services',exact:true})).toBeVisible();
 }finally{await context.close();}
});
test('scoped keyboard and touch swipe, cancellation and manual pause',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 const next=page.getByRole('button',{name:'Next slide'});
 await expect(next).toBeVisible();await next.focus();await page.keyboard.press('ArrowRight');
 await expect(active(page)).toHaveAttribute('aria-label','2 of 2');
 await expect(next).toBeFocused();await page.keyboard.press('ArrowLeft');
 await expect(active(page)).toHaveAttribute('aria-label','1 of 2');
 await swipe(page,-100,3);await expect(active(page)).toHaveAttribute('aria-label','2 of 2');
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await swipe(page,15,100);await expect(active(page)).toHaveAttribute('aria-label','2 of 2');
 await swipe(page,100,0,true);await expect(active(page)).toHaveAttribute('aria-label','2 of 2');
 await swipe(page,100,0);await expect(active(page)).toHaveAttribute('aria-label','1 of 2');
 await expect(page.locator('.lr-carousel__sr')).toContainText('Slide 1');
 await expect(active(page)).toHaveCount(1);
});
test('cinematic responsive reflow, local media and reduced motion',async({page,baseURL})=>{
 const external:string[]=[];await page.route('**/*',async r=>{if(!r.request().url().startsWith(baseURL!+'/')&&!r.request().url().startsWith(baseURL!+'?')){external.push(r.request().url());await r.abort();}else await r.continue();});
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await expect(active(page).locator('img')).toHaveCSS('animation-name','none');
 await expect(active(page)).toHaveCSS('touch-action','pan-y pinch-zoom');
 for(const width of [320,390,768,1024,1440]){
  await page.setViewportSize({width,height:900});
  for(const sel of ['.lr-cinematic','.lr-editorial-hero'])expect(await page.locator(sel).evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
  expect(await page.locator('.lr-carousel__controls button,.lr-editorial-hero__actions a').evaluateAll(es=>es.every(e=>{const r=e.getBoundingClientRect();return r.width>=44&&r.height>=44;}))).toBe(true);
 }
 await page.setViewportSize({width:320,height:900});
 await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
 for(const sel of ['.lr-cinematic','.lr-editorial-hero'])expect(await page.locator(sel).evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
 expect(external).toEqual([]);
});
