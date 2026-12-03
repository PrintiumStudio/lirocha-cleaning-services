import {expect,test} from '@playwright/test';

test('premium home preserves brand and provides two distinct quote paths',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 await page.goto('/');
 const hero=page.locator('.lr-editorial-hero');
 const photo=hero.locator('.lr-home-hero__photo');
 await expect(photo).toBeVisible();
 await expect.poll(()=>photo.evaluate((img: HTMLImageElement)=>img.complete&&img.naturalWidth>0)).toBe(true);
 await expect(hero.getByRole('img',{name:'Original Li Rocha Cleaning Services logo'})).toBeVisible();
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
