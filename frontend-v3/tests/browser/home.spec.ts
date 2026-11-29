import {test,expect} from '@playwright/test';
test('prerendered content is available without JS',async({browser,baseURL})=>{const context=await browser.newContext({javaScriptEnabled:false});const page=await context.newPage();await page.goto(baseURL!);await expect(page.locator('h1')).toContainText('A cleaner home.');await expect(page.locator('#request button')).toBeDisabled();await expect(page.locator('.lr-carousel__slide').first()).toBeVisible();await context.close();});
test('carousel and form preserve behavior',async({page})=>{
 const errors:string[]=[];page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error')errors.push(m.text())});
 await page.emulateMedia({reducedMotion:'reduce'});
 let body='';let success=true;
 await page.route('**/send-quote.php',async route=>{body=route.request().postData()??'';await route.fulfill({status:success?200:500,contentType:'application/json',body:JSON.stringify({success})})});
 await page.goto('/');await expect(page.getByRole('button',{name:'Play slideshow'})).toBeVisible();
 const images=page.locator('.lr-carousel__slide img');for(const img of await images.all())await expect.poll(()=>img.evaluate((n:HTMLImageElement)=>n.complete&&n.naturalWidth===1200)).toBe(true);
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth)).toBe(true);
 await page.getByRole('button',{name:'Next slide'}).click();await expect(page.locator('.lr-carousel__slide').nth(1)).toBeVisible();
 await page.getByRole('button',{name:'Previous slide'}).click();await expect(page.locator('.lr-carousel__slide').first()).toBeVisible();
 await page.getByRole('button',{name:'Show commercial cleaning slide'}).click();await expect(page.locator('.lr-carousel__slide').nth(1)).toBeVisible();
 const fill=async()=>{await page.locator('#name').fill('QA Test');await page.locator('#phone').fill('5550100');await page.locator('#email').fill('test@example.invalid');await page.locator('#city').selectOption('Manchester');await page.locator('#details').fill('Mock only')};
 await fill();await page.getByRole('button',{name:'Request Free Quote'}).click();await expect(page.locator('#quote-status')).toContainText('Thank you!');expect(new URLSearchParams(body).get('message')).toBe('Mock only');await expect(page.locator('#name')).toHaveValue('');
 success=false;await fill();await page.getByRole('button',{name:'Request Free Quote'}).click();await expect(page.locator('#quote-status')).toContainText('Unable to send');await expect(page.locator('#name')).toHaveValue('QA Test');
 expect(errors.filter(x=>!x.includes('500 (Internal Server Error)'))).toEqual([]);
});
