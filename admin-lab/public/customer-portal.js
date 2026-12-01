'use strict';
const $=id=>document.getElementById(id);
const sections=['properties','quotes','services','requests'];
let token='',generation=0,busy=false,pending=null;
const cursors={};
const status=(s,error=false)=>{$('status').textContent=s;$('status').classList.toggle('error',error);};
function clear(){generation++;token='';pending=null;$('workspace').hidden=true;$('login').hidden=false;$('credential').value='';$('label').value='';$('quote-id').value='';$('date').value='';for(const x of sections){$(x).replaceChildren();cursors[x]=0;document.querySelector('[data-more="'+x+'"]').hidden=true;}}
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
