'use strict';
const $=id=>document.getElementById(id);
const sections=['properties','quotes','services','requests'];
let token='',generation=0,busy=false,pending=null;
const cursors={};
const status=(s,error=false)=>{$('status').textContent=s;$('status').classList.toggle('error',error);};
function clear(){clearSmartAI();clearQuality();generation++;token='';pending=null;$('workspace').hidden=true;$('login').hidden=false;$('credential').value='';$('label').value='';$('quote-id').value='';$('date').value='';for(const x of sections){$(x).replaceChildren();cursors[x]=0;document.querySelector('[data-more="'+x+'"]').hidden=true;}}
async function api(action,data={},credential=token){
 const epoch=generation;
 const response=await fetch('/api/v1/customer-portal/'+action,{method:'POST',headers:{'Content-Type':'application/json',...(credential?{Authorization:'Bearer '+credential}:{})},body:JSON.stringify(data),cache:'no-store',credentials:'omit',redirect:'error'});
 if(epoch!==generation)throw Error('Session changed.');
 if(response.status===401){clear();throw Error('Sign in required.');}
 if(!response.ok)throw Error(response.status===409?'Request conflicts with current records.':'Request unavailable.');
 return response.json();
}
function card(text){const el=document.createElement('article');el.className='lead';const span=document.createElement('span');span.textContent=text;el.append(span);return el;}
function action(el,label,fn){const button=document.createElement('button');button.type='button';button.textContent=label;button.addEventListener('click',()=>work(fn));el.append(button);}
function money(cents){return new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(cents/100);}
async function load(name,more=false){
 const g=generation;const next=more?cursors[name]:0;const result=await api(name,{after_id:next,limit:25});if(g!==generation)return;
 const container=$(name);if(!more){container.replaceChildren();cursors[name]=0;}
 if(!result.items.length&&!more)container.append(card('No records yet.'));
 for(const r of result.items){
  let el;
  if(name==='properties')el=card(r.label+' · Property #'+r.id+' · Revision '+r.revision);
  if(name==='quotes'){el=card('Quote #'+r.id+' · '+r.service+' · '+r.frequency+' · '+money(r.total_cents)+' · '+(!r.current?'Requires updated quote':r.approval_requested?'Approval requested':'Available for review'));if(r.current&&!r.approval_requested)action(el,'Request quote approval',()=>submit('quote_approval',r.id));}
  if(name==='services'){const time=r.starts_at?new Intl.DateTimeFormat('en-US',{dateStyle:'medium',timeStyle:'short',timeZone:'America/New_York'}).format(new Date(r.starts_at))+' ET':'';el=card('Service #'+r.id+' · '+r.status+(time?' · '+time:''));if(['pending','scheduled'].includes(r.status))action(el,'Request cancellation',()=>submit('cancellation',r.id));}
  if(name==='requests')el=card('Request #'+r.id+' · '+r.kind.replaceAll('_',' ')+' · '+(r.label||r.desired_date||('Record #'+r.target_id))+' · Pending review');
  container.append(el);cursors[name]=r.id;
 }
 document.querySelector('[data-more="'+name+'"]').hidden=result.items.length<25;
}
async function refresh(){for(const name of sections)await load(name);}
async function work(fn){if(busy)return;busy=true;try{await fn();}catch(e){status(e.message||'Request unavailable.',true);}finally{busy=false;}}
async function submit(kind,target_id=null,label=null,desired_date=null){
 const fields={kind,target_id,label,desired_date};const signature=JSON.stringify(fields);
 if(!pending||pending.signature!==signature)pending={signature,key:crypto.randomUUID()};
 const r=await api('submit',{...fields,request_key:pending.key});pending=null;
 if(r.booking_authorized!==false)throw Error('Unexpected response.');
 await refresh();status('Request saved for review. No booking confirmed.');
}
$('login').addEventListener('submit',event=>{event.preventDefault();work(async()=>{const credential=$('credential').value;$('credential').value='';const r=await api('login',{credential},'');token=r.token;$('login').hidden=true;$('workspace').hidden=false;await refresh();status('Dashboard updated.');});});
$('logout').addEventListener('click',()=>work(async()=>{try{await api('logout');}finally{clear();status('Signed out.');}}));
$('refresh').addEventListener('click',()=>work(async()=>{await refresh();status('Dashboard updated.');}));
$('property-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{await submit('property',null,$('label').value);$('label').value='';});});
$('booking-form').addEventListener('submit',e=>{e.preventDefault();work(()=>submit('booking',Number($('quote-id').value),null,$('date').value));});
for(const name of sections)document.querySelector('[data-more="'+name+'"]').addEventListener('click',()=>work(()=>load(name,true)));
window.addEventListener('pagehide',clear);


let qualityCursor=0,qualitySelected=null,qualityPending=null;
function clearQuality(){qualityCursor=0;qualitySelected=null;qualityPending=null;$('quality-list').replaceChildren();$('quality-detail').replaceChildren();$('quality-more').hidden=true;}
function qLine(el,text){const p=document.createElement('p');p.textContent=text;el.append(p);}
function qButton(el,label,fn){const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',()=>work(fn));el.append(b);}
async function qualityList(more=false){if(!navigator.onLine)throw Error('Online quality authorization required.');const r=await api('quality/list',{after_id:more?qualityCursor:0,limit:25});if(!more){$('quality-list').replaceChildren();$('quality-detail').replaceChildren();qualitySelected=null;}
 for(const i of r.items){const el=document.createElement('article');el.className='lead';qLine(el,'Quality inspection #'+i.id+' · Service #'+i.job_id+' · '+i.phase);qButton(el,'Open quality inspection #'+i.id,()=>qualityDetail(i.id));$('quality-list').append(el);}qualityCursor=r.next_after_id;$('quality-more').hidden=!r.has_more;if(!r.items.length&&!more)qLine($('quality-list'),'No quality inspections available.');}
async function qualityEvent(kind,item_key=null,result=null,stars=null){if(!navigator.onLine||!qualitySelected)throw Error('Online quality authorization required.');const payload={inspection_id:qualitySelected.id,kind,item_key,result,reason:null,stars};const signature=JSON.stringify(payload);if(qualityPending?.signature!==signature)qualityPending={signature,key:crypto.randomUUID()};await api('quality/event',{...payload,request_key:qualityPending.key});qualityPending=null;await qualityDetail(payload.inspection_id);status('Quality record saved.');}
$('quality-load').addEventListener('click',()=>work(()=>qualityList()));$('quality-more').addEventListener('click',()=>work(()=>qualityList(true)));

async function qualityDetail(id){const i=await api('quality/get',{inspection_id:id});qualitySelected=i;const el=$('quality-detail');el.replaceChildren();qLine(el,'Quality inspection #'+i.id+' · '+i.phase);
 if(i.published)qLine(el,'Quality score: '+i.score+'/100');else qLine(el,'Results have not been published.');
 qLine(el,i.photo_consent?'Synthetic evidence consent active.':'No evidence consent.');
 qButton(el,i.photo_consent?'Withdraw synthetic evidence consent':'Allow synthetic evidence',()=>qualityEvent(i.photo_consent?'withdraw':'consent'));
 if(i.feedback!==null)qLine(el,'Your rating: '+i.feedback+'/5');
 else if(i.published){const label=document.createElement('label');label.textContent='Service rating';const select=document.createElement('select');select.setAttribute('aria-label','Service rating');for(let n=1;n<=5;n++){const o=document.createElement('option');o.value=String(n);o.textContent=n+' / 5';select.append(o);}select.value='5';label.append(select);el.append(label);qButton(el,'Submit service rating',()=>qualityEvent('feedback',null,null,Number(select.value)));}
}

let smartAIEpoch=0,smartAIIntents=[];
function clearSmartAI(){smartAIEpoch++;smartAIIntents=[];$('smart-ai-form').hidden=true;$('smart-ai-intent').replaceChildren();$('smart-ai-fields').replaceChildren();$('smart-ai-result').replaceChildren();}
async function smartAICall(action,params){if(!token||!navigator.onLine)throw Error('Online session required.');const e=smartAIEpoch;try{const v=await api('smart-ai/'+action,params);if(e!==smartAIEpoch||!navigator.onLine||!token)throw Error('Session changed.');return v;}catch(err){clearSmartAI();throw err;}}
function smartAIFields(){const item=smartAIIntents.find(v=>v.intent===$('smart-ai-intent').value);$('smart-ai-fields').replaceChildren();$('smart-ai-result').replaceChildren();if(!item)return;for(const k of item.fields){const l=document.createElement('label');l.textContent=k.replaceAll('_',' ');const input=document.createElement('input');input.id='smart-ai-param-'+k;input.dataset.key=k;input.required=true;input.autocomplete='off';input.value=k==='after_id'?'0':k==='limit'?'25':'';input.inputMode=k==='assignment_version'?'text':'numeric';l.append(input);$('smart-ai-fields').append(l);}}
function smartAIParams(){const p={};for(const x of $('smart-ai-fields').querySelectorAll('input'))p[x.dataset.key]=x.dataset.key==='assignment_version'?x.value:Number(x.value);return p;}
async function smartAILoad(){clearSmartAI();const v=await smartAICall('catalog',{});smartAIIntents=v.intents;for(const i of v.intents){const opt=document.createElement('option');opt.value=i.intent;opt.textContent=i.label;$('smart-ai-intent').append(opt);}$('smart-ai-form').hidden=false;smartAIFields();status('AI assistant loaded.');}
$('smart-ai-load').addEventListener('click',()=>work(smartAILoad));$('smart-ai-intent').addEventListener('change',smartAIFields);$('smart-ai-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const v=await smartAICall('preview',{intent:$('smart-ai-intent').value,params:smartAIParams()});const result=$('smart-ai-result');result.replaceChildren();const h=document.createElement('h3');h.textContent=v.recommendation.code.replaceAll('_',' ');result.append(h);const detail=document.createElement('pre');detail.textContent=JSON.stringify(v.sources.map(s=>s.evidence),null,2);result.append(detail);status('AI guidance loaded. No action executed.');});});
window.addEventListener('offline',clearSmartAI);
