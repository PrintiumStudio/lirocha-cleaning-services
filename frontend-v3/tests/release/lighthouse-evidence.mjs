import {readdirSync,readFileSync} from 'node:fs';
const dir='.lighthouseci';
const files=readdirSync(dir).filter(n=>/^lhr-.*\.json$/.test(n));
if(files.length<3)throw Error('Expected at least three Lighthouse JSON runs');
const results=files.map(file=>JSON.parse(readFileSync(dir+'/'+file,'utf8')));
const targets={performance:.95,accessibility:.98,'best-practices':.95,seo:1};
let failed=false;
const median=values=>{if(values.some(v=>typeof v!=='number'||!Number.isFinite(v)))throw Error('Missing measured metric');const a=[...values].sort((a,b)=>a-b);return a[Math.floor(a.length/2)];};
for(const [key,target] of Object.entries(targets)){
 const values=results.map(r=>r.categories?.[key]?.score);const value=median(values);const pass=value>=target;console.log(key,JSON.stringify(values),'median',value,'target',target,pass?'PASS':'FAIL');if(!pass)failed=true;
}
for(const [key,target] of [['largest-contentful-paint',2500],['cumulative-layout-shift',.1]]){
 const values=results.map(r=>r.audits?.[key]?.numericValue);const value=median(values);const pass=value<=target;console.log(key,JSON.stringify(values),'median',value,'target',target,pass?'PASS':'FAIL');if(!pass)failed=true;
}
console.log('INP: not certified by Lighthouse navigation; real user/interaction evidence required. WCAG and physical devices require manual evidence.');
if(failed)process.exitCode=1;
