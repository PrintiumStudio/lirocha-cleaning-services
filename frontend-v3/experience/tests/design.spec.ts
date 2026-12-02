import {test,expect,type Page} from '@playwright/test';
import {contrast,themes,brand,segments,moduleNames,plans} from '../src/tokens';
async function navigate(page:Page,name:string){
 const menu=page.getByRole('button',{name:'Open navigation'});if(await menu.isVisible())await menu.click();
 await page.getByRole('navigation',{name:'Design sections'}).getByRole('button',{name,exact:true}).click();
 await expect(page.getByRole('heading',{level:1,name,exact:true})).toBeVisible();
}
async function fits(page:Page){expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
test('isolated visual shell, all four sections, no external requests or storage',async({page})=>{
 const external:string[]=[],errors:string[]=[],api:string[]=[];
 page.on('request',r=>{if(/^https?:/.test(r.url())&&!r.url().startsWith('http://127.0.0.1:4191/'))external.push(r.url());if(/\/api\/|\/v1\//.test(new URL(r.url()).pathname))api.push(r.url());});
 page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error')errors.push(m.text());});
 await page.goto('/');await expect(page.getByRole('heading',{level:1,name:'Overview'})).toBeVisible();await expect(page.getByText('Isolated design laboratory',{exact:true})).toBeVisible();
 await fits(page);await navigate(page,'Foundations');await fits(page);await navigate(page,'Components');await fits(page);await navigate(page,'Module catalog');await fits(page);await navigate(page,'Overview');
 expect(await page.evaluate(()=>[localStorage.length,sessionStorage.length,document.cookie])).toEqual([0,0,'']);
 expect(external).toEqual([]);expect(api).toEqual([]);expect(errors).toEqual([]);
});
test('theme token parity, WCAG contrast and palette',async({page})=>{
 await page.goto('/');
 for(const theme of ['dark','light'] as const){
  if(theme==='light')await page.getByRole('button',{name:'Switch to light theme'}).click();
  await expect(page.locator('html')).toHaveAttribute('data-theme',theme);
  const t=themes[theme];
  const css=await page.evaluate(()=>{const style=getComputedStyle(document.documentElement);return Object.fromEntries(['canvas','surface','raised','text','muted','border','accent','on-accent','focus','success','warning','danger','info'].map(k=>[k,style.getPropertyValue('--'+k).trim().toLowerCase()]));});
  for(const [key,value] of Object.entries(t))expect(css[key==='onAccent'?'on-accent':key],key).toBe(value.toLowerCase());
  for(const bg of [t.canvas,t.surface,t.raised]){for(const fg of [t.text,t.muted,t.accent,t.success,t.warning,t.danger,t.info])expect(contrast(fg,bg),fg+' on '+bg).toBeGreaterThanOrEqual(4.5);expect(contrast(t.focus,bg)).toBeGreaterThanOrEqual(3);expect(contrast(t.border,bg)).toBeGreaterThanOrEqual(3);}
  expect(contrast(t.onAccent,t.accent)).toBeGreaterThanOrEqual(4.5);
  await navigate(page,'Foundations');for(const color of Object.values(brand))await expect(page.getByText(color,{exact:true})).toBeVisible();
  await fits(page);
 }
});
test('local form validation, reset, table filtering and empty state',async({page})=>{
 await page.goto('/');await navigate(page,'Components');
 const field=page.getByLabel('Sample workspace name');await page.getByRole('button',{name:'Validate preview'}).click();await expect(field).toHaveAttribute('aria-invalid','true');await expect(page.getByText('Enter at least two characters.')).toBeVisible();
 await field.fill('Synthetic workspace');await page.getByRole('button',{name:'Validate preview'}).click();await expect(page.getByText('Preview validated locally. Nothing was sent or saved.')).toBeVisible();
 await expect(page.getByRole('option',{name:'Painting — planned'})).toBeDisabled();
 await page.getByRole('button',{name:'Reset',exact:true}).click();await expect(field).toHaveValue('');await expect(field).toHaveAttribute('aria-invalid','false');
 const filter=page.getByLabel('Filter sample records');await filter.fill('quote');await expect(page.getByRole('row')).toHaveCount(2);await expect(page.getByText('1 of 3 sample records')).toBeVisible();
 await filter.fill('no such item');await expect(page.getByRole('heading',{name:'No matching samples'})).toBeVisible();await page.getByRole('button',{name:'Clear filter'}).click();await expect(page.getByRole('row')).toHaveCount(4);await fits(page);
});
test('keyboard navigation, dialog escape and reduced motion',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});await page.goto('/');await page.keyboard.press('Tab');await expect(page.getByRole('link',{name:'Skip to content'})).toBeFocused();
 await page.keyboard.press('Enter');await expect(page.locator('#main')).toBeFocused();
 const menu=page.getByRole('button',{name:'Open navigation'});if(await menu.isVisible()){await menu.click();await expect(page.getByRole('navigation').getByRole('button',{name:'Overview'})).toBeFocused();await page.keyboard.press('Escape');await expect(menu).toBeFocused();}
 await navigate(page,'Components');const trigger=page.getByRole('button',{name:'Open preview'});await trigger.focus();await page.keyboard.press('Enter');const modal=page.getByRole('dialog',{name:'Component dialog preview'});await expect(modal).toBeVisible();await page.keyboard.press('Tab');expect(await modal.evaluate(d=>d.contains(document.activeElement))).toBe(true);await page.keyboard.press('Escape');await expect(modal).not.toBeVisible();await expect(trigger).toBeFocused();
 expect(await trigger.evaluate(e=>parseFloat(getComputedStyle(e).transitionDuration)*1000)).toBeLessThanOrEqual(1);expect((await trigger.boundingBox())!.height).toBeGreaterThanOrEqual(44);
});
test('reference catalog labels six segments, 18 modules and four plans',async({page})=>{
 await page.goto('/');await navigate(page,'Module catalog');await expect(page.locator('.segment-card')).toHaveCount(segments.length);await expect(page.locator('.segment-card').getByText('Planned',{exact:true})).toHaveCount(5);await expect(page.locator('.segment-card').getByText('10O lab vertical',{exact:true})).toHaveCount(1);
 await expect(page.locator('.module-chip')).toHaveText([...moduleNames]);await expect(page.locator('.plan')).toHaveCount(plans.length);for(const p of plans)await expect(page.locator('.plan').filter({hasText:p.name})).toContainText(String(p.seats));
 await expect(page.getByText('No organization is connected.',{exact:false})).toBeVisible();await fits(page);
});
