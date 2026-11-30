import {test,expect} from '@playwright/test';
const cities=['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem'];
const services=['Residential Cleaning','Deep Cleaning','Move In / Move Out','Commercial Cleaning'];
test('premium sections and footer retain SSR content and verified destinations',async({browser,baseURL})=>{
 const context=await browser.newContext({javaScriptEnabled:false});
 try{const page=await context.newPage();await page.goto(baseURL!);
 await expect(page.locator('h1')).toHaveCount(1);
 await expect(page.locator('#services article h3')).toHaveText(services);
 await expect(page.locator('#areas li')).toHaveText(cities);
 await expect(page.locator('#about h2')).toHaveText('Care for the spaces you call home.');
 const footer=page.getByRole('contentinfo');
 await expect(footer).toHaveCount(1);
 await expect(footer.getByRole('img',{name:'Original Li Rocha Cleaning Services logo'})).toBeVisible();
 await expect(footer.getByRole('navigation',{name:'Footer navigation'}).locator('a')).toHaveCount(5);
 await expect(footer.locator('.lr-footer-areas li')).toHaveText(cities);
 for(const href of ['tel:+16034063799','mailto:contact@lirochacleaningservices.com','https://wa.me/16034063068'])await expect(footer.locator('a[href="'+href+'"]')).toHaveCount(1);
 expect(await page.evaluate(()=>[...document.querySelectorAll<HTMLAnchorElement>('a[href^="#"]')].every(a=>document.getElementById(a.hash.slice(1))))).toBe(true);
 await expect(page.locator('#request button')).toBeDisabled();
 }finally{await context.close();}
});
test('premium sections reflow, keyboard focus and forced colors',async({page,baseURL})=>{
 const external:string[]=[];await page.route('**/*',async r=>{if(!r.request().url().startsWith(baseURL!+'/')){external.push(r.request().url());await r.abort();}else await r.continue();});
 await page.emulateMedia({reducedMotion:'reduce',forcedColors:'active'});await page.goto('/');
 const roots=['#services','#about','#areas','#quote','.lr-premium-footer'];
 for(const width of [320,390,768,1024,1440]){
 await page.setViewportSize({width,height:900});
 for(const root of roots)expect(await page.locator(root).evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
 expect(await page.locator('#services .btn,#about .btn,#request button,.lr-footer-nav a,.lr-footer-contact a').evaluateAll(es=>es.every(e=>{const r=e.getBoundingClientRect();return r.width>=44&&r.height>=44;}))).toBe(true);
 }
 await page.setViewportSize({width:320,height:900});await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
 for(const root of roots)expect(await page.locator(root).evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
 const home=page.getByRole('navigation',{name:'Footer navigation'}).getByRole('link',{name:'Home',exact:true});await home.focus();await expect(home).toBeFocused();await page.keyboard.press('Tab');await expect(page.getByRole('navigation',{name:'Footer navigation'}).getByRole('link',{name:'Services',exact:true})).toBeFocused();
 expect(external).toEqual([]);
});
test('premium quote presentation preserves the form contract and mocked outcomes',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 let ok=true;const bodies:string[]=[];
 await page.route('**/send-quote.php',async route=>{bodies.push(route.request().postData()??'');await route.fulfill({status:ok?200:500,contentType:'application/json',body:JSON.stringify({success:ok})});});
 await page.goto('/');
 const form=page.locator('#request');
 await expect(form).toHaveAttribute('method','post');await expect(form).toHaveAttribute('action','/send-quote.php');
 await expect(form.locator('select[name="city"] option')).toHaveText(['Select your city',...cities,'Other']);
 await expect(form.locator('select[name="service"] option')).toHaveText(services);
 for(const id of ['name','phone','email','city'])await expect(form.locator('#'+id)).toHaveAttribute('required','');
 const fill=async()=>{await form.locator('#name').fill('QA Synthetic');await form.locator('#phone').fill('5550100');await form.locator('#email').fill('test@example.invalid');await form.locator('#city').selectOption('Manchester');await form.locator('#details').fill('Mock only');};
 await fill();await form.getByRole('button',{name:'Request Free Quote'}).click();await expect(form.locator('#quote-status')).toContainText('Thank you!');
 expect(new URLSearchParams(bodies[0]).get('message')).toBe('Mock only');await expect(form.locator('#name')).toHaveValue('');
 ok=false;await fill();await form.getByRole('button',{name:'Request Free Quote'}).click();await expect(form.locator('#quote-status')).toContainText('Unable to send');await expect(form.locator('#name')).toHaveValue('QA Synthetic');expect(bodies).toHaveLength(2);
});
