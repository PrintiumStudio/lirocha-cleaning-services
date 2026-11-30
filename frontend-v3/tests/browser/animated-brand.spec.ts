import {test,expect} from '@playwright/test';
const logo='/assets/brand/lirocha_logo_loop_transparent.webm';
test('brand static fallback and preserved navigation',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 const videoRequests:string[]=[];page.on('request',r=>{if(r.url().endsWith(logo))videoRequests.push(r.url())});
 await page.goto('/');
 const poster=page.locator('.lr-brand__poster');
 await expect(poster).toBeVisible();
 await expect.poll(()=>poster.evaluate((e:HTMLImageElement)=>e.complete&&e.naturalWidth===480)).toBe(true);
 await expect(page.locator('.lr-brand__video')).not.toHaveAttribute('src',/.+/);
 expect(videoRequests).toEqual([]);
 expect(await page.locator('header nav a').evaluateAll(a=>a.map(x=>x.getAttribute('href')))).toEqual(['#home','#services','#about','#areas','#quote']);
 await expect(page.getByRole('navigation',{name:'Main navigation',exact:true}).getByRole('link',{name:'Free Quote',exact:true})).toBeVisible();
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});
test('brand plays muted, preserves alpha and pause control',async({page})=>{
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.goto('/');
 const v=page.locator('.lr-brand__video');
 await expect(v).toHaveAttribute('src',logo);
 await expect.poll(()=>v.evaluate((e:HTMLVideoElement)=>!e.paused&&e.readyState>=2),{timeout:15000}).toBe(true);
 const data=await v.evaluate((e:HTMLVideoElement)=>{
 const c=document.createElement('canvas');c.width=e.videoWidth;c.height=e.videoHeight;
 const ctx=c.getContext('2d')!;ctx.drawImage(e,0,0);return {alpha:ctx.getImageData(0,0,1,1).data[3],muted:e.muted,loop:e.loop,inline:e.playsInline,width:e.videoWidth,height:e.videoHeight};
 });
 expect(data).toEqual({alpha:0,muted:true,loop:true,inline:true,width:480,height:230});
 await page.getByRole('button',{name:'Pause logo animation'}).click();
 await expect.poll(()=>v.evaluate((e:HTMLVideoElement)=>e.paused)).toBe(true);
 await expect(page.locator('.lr-brand__poster')).toBeVisible();
 await page.getByRole('button',{name:'Play logo animation'}).click();
 await expect.poll(()=>v.evaluate((e:HTMLVideoElement)=>!e.paused)).toBe(true);
 await page.emulateMedia({reducedMotion:'reduce'});
 await expect(v).not.toHaveAttribute('src',/.+/);
 await expect(page.locator('.lr-brand__poster')).toBeVisible();
});
test('brand media error keeps poster and quote link usable',async({page})=>{
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.route('**'+logo,r=>r.abort());
 await page.goto('/');
 await expect(page.locator('.lr-brand__poster')).toBeVisible();
 await expect(page.getByRole('navigation',{name:'Main navigation',exact:true}).getByRole('link',{name:'Free Quote',exact:true})).toBeVisible();
});
