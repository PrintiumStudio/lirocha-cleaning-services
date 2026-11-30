import {test,expect} from '@playwright/test';
import {createServer,type ViteDevServer} from 'vite';
let server:ViteDevServer, url:string;
test.beforeAll(async()=>{server=await createServer({server:{host:'127.0.0.1',port:0,strictPort:true,open:false}});await server.listen();const address=server.httpServer?.address();if(!address||typeof address==='string')throw Error('Local dev server unavailable');url='http://127.0.0.1:'+address.port+'/design-system.html';});
test.afterAll(async()=>{await server?.close();});
test('catalogue keyboard, dialog, form and controls',async({page})=>{
 await page.goto(url);await expect(page.getByRole('heading',{level:1})).toBeVisible();
 const primary=page.getByRole('button',{name:'Primary action'});await primary.focus();await page.keyboard.press('Enter');await expect(page.getByRole('region',{name:'Actions'}).getByRole('status')).toHaveText('Primary action selected.');await expect(page.locator('#form-example').getByRole('status')).toHaveText('Ready for form validation.');await expect(page.getByLabel('Email address')).not.toHaveAttribute('aria-invalid','true');
 const radio=page.getByRole('radio',{name:'M',exact:true});await radio.focus();await page.keyboard.press('ArrowRight');await expect(page.getByRole('radio',{name:'L',exact:true})).toBeChecked();
 const toggle=page.getByRole('switch',{name:'Heavy',exact:true});await toggle.focus();await page.keyboard.press('Space');await expect(toggle).toBeChecked();
 const open=page.getByRole('button',{name:'Open dialog'});await open.click();await expect(page.getByRole('dialog')).toBeVisible();await page.keyboard.press('Escape');await expect(page.getByRole('dialog')).not.toBeVisible();await expect(open).toBeFocused();
 await page.getByRole('button',{name:'Validate example'}).click();await expect(page.getByLabel('Email address')).toHaveAttribute('aria-invalid','true');await expect(page.locator('#form-example').getByRole('alert')).toHaveText('Enter a valid example email.');await expect(page.getByRole('region',{name:'Actions'}).getByRole('status')).toHaveText('Primary action selected.');await page.getByLabel('Email address').fill('qa@example.invalid');await page.getByRole('button',{name:'Validate example'}).click();await expect(page.locator('#form-example').getByRole('status')).toContainText('No request sent');await expect(page.getByLabel('Email address')).not.toHaveAttribute('aria-invalid','true');await expect(page.getByRole('region',{name:'Actions'}).getByRole('status')).toHaveText('Primary action selected.');
});
test('catalogue reflow and reduced motion',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto(url);
 for(const width of [320,390,768,1024,1440]){await page.setViewportSize({width,height:900});await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth)).toBe(true);}
 await page.setViewportSize({width:320,height:900});await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await expect(page.getByRole('button',{name:'Primary action'})).toHaveCSS('transition-duration','0s');
});
