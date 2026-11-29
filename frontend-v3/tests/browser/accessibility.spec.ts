import {test,expect} from '@playwright/test';
test('timed rotation, pause and keyboard controls',async({page})=>{
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.clock.install();
 await page.goto('/');
 await expect(page.getByRole('button',{name:'Pause slideshow'})).toBeVisible();
 await expect(page.locator('.lr-carousel__slide').first()).toBeVisible();
 await page.clock.runFor(6100);
 await expect(page.locator('.lr-carousel__slide').nth(1)).toBeVisible();
 await page.locator('.lr-carousel').hover();
 await page.clock.runFor(6100);
 await expect(page.locator('.lr-carousel__slide').nth(1)).toBeVisible();
 await page.locator('header').hover();
 await page.clock.runFor(6100);
 await expect(page.locator('.lr-carousel__slide').first()).toBeVisible();
 const next=page.getByRole('button',{name:'Next slide'});
 await next.focus();
 await page.clock.runFor(6100);
 await expect(page.locator('.lr-carousel__slide').first()).toBeVisible();
 await page.keyboard.press('Enter');
 await expect(page.locator('.lr-carousel__slide').nth(1)).toBeVisible();
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await expect(page.locator('[aria-live="polite"].lr-carousel__sr')).toContainText('Slide 2');
});
test('semantic structure, local media and form labels',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 const external:string[]=[];
 await page.route('**/*',async route=>{
  if(!route.request().url().startsWith('http://127.0.0.1:4173/')){external.push(route.request().url());await route.abort();}else await route.continue();
 });
 await page.goto('/');
 await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 await expect(page.locator('html')).toHaveAttribute('lang','en');
 await expect(page.locator('h1')).toHaveCount(1);
 await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href','https://lirochacleaningservices.com/');
 await expect(page.locator('meta[name="description"]')).toHaveAttribute('content',/Manchester/);
 const info=await page.evaluate(()=>({
   brokenAnchors:[...document.querySelectorAll<HTMLAnchorElement>('a[href^="#"]')].filter(a=>!document.getElementById(a.hash.slice(1))).length,
   unlabeledFields:[...document.querySelectorAll<HTMLInputElement|HTMLSelectElement|HTMLTextAreaElement>('#request input,#request select,#request textarea')].filter(e=>!e.labels?.length).length,
   missingAlt:[...document.images].filter(i=>!i.getAttribute('alt')).length,
   minimumControl:[...document.querySelectorAll<HTMLElement>('.lr-carousel__controls button')].every(b=>b.offsetWidth>=44&&b.offsetHeight>=44),
   overflow:document.documentElement.scrollWidth>innerWidth
 }));
 expect(info).toEqual({brokenAnchors:0,unlabeledFields:0,missingAlt:0,minimumControl:true,overflow:false});
 expect(external).toEqual([]);
});
