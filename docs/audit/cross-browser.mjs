import { chromium, firefox, webkit } from '../../frontend-v3/node_modules/playwright/index.mjs';
import { writeFile } from 'node:fs/promises';
const rows=[];
for(const [engine,type] of Object.entries({chromium,firefox,webkit})){
 const browser=await type.launch();
 try{
 for(const [width,height] of [[1440,900],[768,1024],[390,844],[320,568],[844,390]]){
  const page=await browser.newPage({viewport:{width,height},reducedMotion:'reduce'});
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const sent=[];
  await page.route('**/*',async r=>{
    const q=r.request();
    if(!q.url().startsWith('http://127.0.0.1:4173/'))return r.abort();
    if(q.method()==='POST'&&q.url().endsWith('/send-quote.php')){sent.push(q.postData());return r.fulfill({status:200,contentType:'application/json',body:'{"success":true}'});}
    if(!['GET','HEAD'].includes(q.method()))return r.abort();
    return r.continue();
  });
  const row={engine,width,height};
  try{
    await page.goto('http://127.0.0.1:4173/');
    const next=page.getByRole('button',{name:'Next slide'});
    await next.waitFor();await next.focus();await page.keyboard.press('Enter');
    row.keyboardCarousel=await page.locator('.lr-carousel__slide').nth(1).isVisible();
    row.reducedMotion=await page.getByRole('button',{name:'Play slideshow'}).isVisible();
    await page.locator('#name').fill('Synthetic QA');await page.locator('#phone').fill('5550100');await page.locator('#email').fill('qa@example.invalid');await page.locator('#city').selectOption('Manchester');await page.locator('#details').fill('Audit only');
    await page.getByRole('button',{name:'Request Free Quote'}).click();
    await page.locator('#quote-status').getByText(/Thank you!/).waitFor({timeout:5000}).catch(()=>{});
    row.mockQuote=sent.length===1&&new URLSearchParams(sent[0]).get('message')==='Audit only'&&(await page.locator('#quote-status').textContent()).includes('Thank you!');
    row.overflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth);
    row.labels=await page.evaluate(()=>[...document.querySelectorAll('#request input,#request select,#request textarea')].every(e=>e.labels?.length));
    row.errors=errors;
    await page.screenshot({path:'audit-evidence/'+engine+'-'+width+'x'+height+'.png',fullPage:true,animations:'disabled'});
    // Text zoom simulation, not physical browser zoom.
    await page.addStyleTag({content:'html { font-size:200% !important; }'});
    row.textZoomOverflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth);
  }catch(e){row.error=String(e)}
  rows.push(row);console.log('CROSS_BROWSER',JSON.stringify(row));await page.close();
 }
 }finally{await browser.close()}
}
await writeFile('audit-evidence/cross-browser.json',JSON.stringify(rows,null,2));
