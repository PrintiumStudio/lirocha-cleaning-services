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
