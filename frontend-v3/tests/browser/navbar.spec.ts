import {test,expect} from '@playwright/test';
test('glass navigation preserves destinations and responsive disclosure',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 const nav=page.getByRole('navigation',{name:'Main navigation'}),toggle=nav.getByRole('button',{name:/^(Menu|Close menu)$/});
 await expect(nav).toBeVisible();await expect(nav.getByRole('link',{name:'Free Quote',exact:true})).toHaveAttribute('href','#quote');
 const compact=await page.evaluate(()=>!matchMedia('(min-width: 64rem)').matches);
 if(compact){await expect(toggle).toBeVisible();await expect(toggle).toHaveAccessibleName('Menu');await expect(toggle).toHaveAttribute('aria-expanded','false');await expect(nav.getByRole('link',{name:'Services',exact:true})).not.toBeVisible();await toggle.focus();await page.keyboard.press('Enter');await expect(toggle).toHaveAttribute('aria-expanded','true');await expect(toggle).toHaveAccessibleName('Close menu');await expect(nav.getByRole('link',{name:'Services',exact:true})).toBeVisible();await page.keyboard.press('Escape');await expect(toggle).toBeFocused();await expect(toggle).toHaveAttribute('aria-expanded','false');await expect(toggle).toHaveAccessibleName('Menu');await toggle.click();await expect(toggle).toHaveAttribute('aria-expanded','true');await expect(toggle).toHaveAccessibleName('Close menu');}
 else{await expect(toggle).not.toBeVisible();}
 for(const [name,href] of [['Services','#services'],['About','#about'],['Service Areas','#areas']])await expect(nav.getByRole('link',{name,exact:true})).toHaveAttribute('href',href);
 await nav.getByRole('link',{name:'Services',exact:true}).click();await expect(page).toHaveURL(/#services$/);
 if(compact){await expect(toggle).toHaveAttribute('aria-expanded','false');await expect(toggle).toHaveAccessibleName('Menu');await expect(nav.getByRole('link',{name:'Services',exact:true})).not.toBeVisible();}
});
test('glass navbar reflows and keeps quote accessible',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 for(const width of [320,390,768,1024,1440]){await page.setViewportSize({width,height:900});const nav=page.getByRole('navigation',{name:'Main navigation'});await expect(nav.getByRole('link',{name:'Free Quote',exact:true})).toBeVisible();expect(await nav.evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);}
 await page.setViewportSize({width:320,height:900});await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});const nav=page.getByRole('navigation',{name:'Main navigation'});await expect(nav.getByRole('link',{name:'Free Quote',exact:true})).toBeVisible();expect(await nav.evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
});

test('v2 glass sticks, compacts, and tracks the section without covering anchors',async({page})=>{
 await page.setViewportSize({width:1440,height:900});await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');
 const header=page.locator('header.lr-navbar'),nav=page.getByRole('navigation',{name:'Main navigation'});
 await expect(header).toHaveCSS('position','sticky');await expect(header).toHaveAttribute('data-scrolled','false');
 await expect(page.locator('.lr-brand__link')).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
 const services=nav.getByRole('link',{name:'Services',exact:true});
 await services.click();await expect(page).toHaveURL(/#services$/);await expect(header).toHaveAttribute('data-scrolled','true');await expect(services).toHaveAttribute('aria-current','true');
 expect(await page.evaluate(()=>document.querySelector('#services')!.getBoundingClientRect().top>=document.querySelector('header.lr-navbar')!.getBoundingClientRect().bottom-1)).toBe(true);
 await page.evaluate(()=>document.querySelector('#estimate')!.scrollIntoView());await expect(nav.locator('a[aria-current=true]')).toHaveCount(0);
 await page.evaluate(()=>document.querySelector('#areas')!.scrollIntoView());await expect(nav.getByRole('link',{name:'Service Areas',exact:true})).toHaveAttribute('aria-current','true');
 await page.evaluate(()=>document.querySelector('#quote')!.scrollIntoView());await expect(nav.locator('a[aria-current=true]')).toHaveCount(0);
});
test('v2 mobile glass preserves a usable single-row menu and controls',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.setViewportSize({width:390,height:844});await page.goto('/');
 const nav=page.getByRole('navigation',{name:'Main navigation'}),toggle=nav.getByRole('button',{name:'Menu',exact:true});
 expect((await nav.boundingBox())!.height).toBeLessThan(100);
 await toggle.click();await expect(nav.getByRole('button',{name:'Close menu'})).toBeVisible();
 await nav.getByRole('link',{name:'About',exact:true}).click();await expect(page).toHaveURL(/#about$/);
 await expect(nav.getByRole('button',{name:'Menu',exact:true})).toHaveAttribute('aria-expanded','false');
 expect(await page.evaluate(()=>document.querySelector('#about')!.getBoundingClientRect().top>=document.querySelector('header.lr-navbar')!.getBoundingClientRect().bottom-1)).toBe(true);
 await page.setViewportSize({width:320,height:844});expect(await nav.evaluate(e=>e.scrollWidth<=e.clientWidth)).toBe(true);
});
