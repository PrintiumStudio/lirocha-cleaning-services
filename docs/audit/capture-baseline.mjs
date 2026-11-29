import { chromium } from '../../frontend-v3/node_modules/playwright/index.mjs';
import { mkdir, writeFile } from 'node:fs/promises';
const site='https://lirochacleaningservices.com';
const sizes=[[1920,1080],[1440,900],[1280,720],[1024,768],[820,1180],[768,1024],[700,900],[699,900],[414,896],[390,844],[320,568],[844,390]];
await mkdir('audit-evidence',{recursive:true});
const browser=await chromium.launch();
const reports=[];
try{
 for(const [width,height] of sizes){
  const ctx=await browser.newContext({viewport:{width,height},deviceScaleFactor:1,reducedMotion:'reduce',hasTouch:width<=844});
  const page=await ctx.newPage();
  const errors=[],blocked=[];
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const req=route.request();
   if(!['GET','HEAD'].includes(req.method())||new URL(req.url()).origin!==site){blocked.push(req.method()+' '+new URL(req.url()).origin);await route.abort();return;}
   await route.continue();
  });
  try{
   const response=await page.goto(site+'/',{waitUntil:'networkidle',timeout:25000});
   await page.screenshot({path:'audit-evidence/home-'+width+'x'+height+'.png',fullPage:true,animations:'disabled'});
   const data=await page.evaluate(()=>{
    const r=e=>{const b=e.getBoundingClientRect();return {x:Math.round(b.x),y:Math.round(b.y),w:Math.round(b.width),h:Math.round(b.height)}};
    return {viewport:innerWidth,scrollWidth:document.documentElement.scrollWidth,overflow:document.documentElement.scrollWidth>innerWidth,header:r(document.querySelector('header')),nav:r(document.querySelector('nav')),footer:r(document.querySelector('footer')),h1:document.querySelector('h1')?.textContent,logo:[...document.querySelectorAll('img[src*="logo"]')].map(e=>({rect:r(e),natural:[e.naturalWidth,e.naturalHeight]})),smallTargets:[...document.querySelectorAll('nav a, .lr-carousel__controls button, #request button')].filter(e=>{const b=e.getBoundingClientRect();return b.width<44||b.height<44}).map(e=>({text:e.textContent?.trim(),rect:r(e)})),brokenImages:[...document.images].filter(e=>!e.complete||!e.naturalWidth).map(e=>e.getAttribute('src')),navWrap:[...document.querySelectorAll('nav a')].map(e=>({text:e.textContent?.trim(),rect:r(e)}))};
   });
   const result={width,height,http:response?.status(),...data,errors,blocked};
   reports.push(result);console.log('BASELINE',JSON.stringify(result));
  }catch(e){reports.push({width,height,error:String(e)});console.log('BASELINE ERROR',width,height,String(e));}
  finally{await ctx.close()}
 }
}finally{await browser.close();await writeFile('audit-evidence/report.json',JSON.stringify(reports,null,2));}
if(reports.some(r=>r.error))process.exitCode=1;
