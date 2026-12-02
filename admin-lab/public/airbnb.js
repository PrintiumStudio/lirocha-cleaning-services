'use strict';
const $=id=>document.getElementById(id);
const cats=['sheets','pillowcases','bath_towels','hand_towels','bath_mats'], kinds=['clean','dirty','damaged','missing'];
let token='',epoch=0,busy=false,pending=null,profileEdit=null,stayEdit=null,preview=null,selected=null;
const pages={property:{cursor:0,next:null,history:[]},stay:{cursor:0,next:null,history:[]},turnover:{cursor:0,next:null,history:[]}};
const status=(s,error=false)=>{$('status').textContent=s;$('status').classList.toggle('error',error);};
const title=s=>s.replaceAll('_',' ');
function node(p,tag,v){const e=document.createElement(tag);e.textContent=String(v);p.append(e);return e;}
function card(p,h,v){const e=document.createElement('article');e.className='lead';node(e,'strong',h);if(v!==undefined)node(e,'p',v);p.append(e);return e;}
function button(p,label,fn){const e=node(p,'button',label);e.type='button';e.addEventListener('click',()=>work(fn));return e;}
function field(p,id,label,value){const l=node(p,'label',label);l.htmlFor=id;const e=document.createElement('input');e.id=id;e.type='number';e.min='0';e.max='999';e.step='1';e.required=true;e.defaultValue=String(value);p.append(e);}
for(const c of cats){const d=document.createElement('div');field(d,'req-'+c,'Required '+title(c),2);$('required-linens').append(d);const a=card($('linen-counts'),title(c));const g=document.createElement('div');g.className='form-grid';for(const k of kinds){const d=document.createElement('div');field(d,c+'-'+k,title(c)+' '+k,0);g.append(d);}a.append(g);}
const day=()=>{const a=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(x=>[x.type,x.value]));return a.year+'-'+a.month+'-'+a.day;};
function dateDefaults(){for(const id of ['from','through','finance-from','finance-through'])$(id).value=day();}
function resetProfile(){profileEdit=null;$('profile-form').reset();$('home-id').disabled=false;$('profile-save').textContent='Create rental property';}
function resetStay(){stayEdit=null;$('stay-form').reset();$('rental-id').disabled=false;$('channel').disabled=false;$('stay-save').textContent='Create stay';}
function invalidatePreview(){preview=null;$('prepare').disabled=true;$('plan-confirm').checked=false;}
function clear(){
 epoch++;token='';pending=null;selected=null;invalidatePreview();resetProfile();resetStay();
 for(const f of document.querySelectorAll('form'))f.reset();
 $('workspace').hidden=true;$('login').hidden=false;$('detail').hidden=true;$('email').value='';$('password').value='';
 for(const id of ['metrics','calendar-results','property-list','stay-list','plan-result','turnover-list','turnover-detail','finance-result','logistics-result'])$(id).replaceChildren();$('inventory-overview').textContent='';
 for(const p of Object.values(pages)){p.cursor=0;p.next=null;p.history=[];}dateDefaults();
}
async function api(path,body,auth=token){
 const g=epoch,r=await fetch('/api/v1/'+path,{method:'POST',headers:{'Content-Type':'application/json',...(auth?{Authorization:'Bearer '+auth}:{})},body:JSON.stringify(body),credentials:'omit',cache:'no-store',redirect:'error'});
 if(g!==epoch)throw Error('Session changed.');
 if(!r.ok){if(r.status===401||r.status===403)clear();if(r.status>=400&&r.status<500)pending=null;throw Error(r.status===401?'Sign in required.':r.status===403?'Owner access required.':r.status===409?'Conflict: review current rental evidence.':r.status===503?'Source unavailable or report limit reached.':'Invalid request or record unavailable.');}
 return r.json();
}
const call=(a,b)=>api('admin/airbnb/'+a,b);
async function write(action,payload){const fp=JSON.stringify([action,payload]);if(!pending||pending.fp!==fp)pending={fp,key:crypto.randomUUID()};const r=await call(action,{...payload,request_key:pending.key});pending=null;return r;}
async function work(fn){if(busy)return;busy=true;document.body.setAttribute('aria-busy','true');status('Working…');try{await fn();}catch(e){status(e.message||'Request unavailable.',true);}finally{busy=false;document.body.removeAttribute('aria-busy');}}
function num(id,min=1,max=Number.MAX_SAFE_INTEGER){const s=$(id).value,n=Number(s);if(!/^\d+$/.test(s)||!Number.isSafeInteger(n)||n<min||n>max)throw Error('Enter a valid whole number: '+id);return n;}
function optional(id){return $(id).value===''?null:num(id);}
function requireConfirmation(id){if(!$(id).checked)throw Error('Explicit confirmation required.');return true;}
function minute(id){const s=$(id).value;if(!/^\d{2}:\d{2}$/.test(s))throw Error('Enter a valid local time.');const [h,m]=s.split(':').map(Number);return h*60+m;}
function wall(d,t){if(!$(d).value)throw Error('Enter a valid date.');return {date:$(d).value,minute:minute(t)};}
function timeText(n){return String(Math.floor(n/60)).padStart(2,'0')+':'+String(n%60).padStart(2,'0');}
function local(v){if(!v)return 'Unknown';return new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',dateStyle:'medium',timeStyle:'short'}).format(new Date(v));}
function json(id,nullable=false){let v;try{v=JSON.parse($(id).value);}catch{throw Error('Enter valid JSON.');}if(nullable&&v===null)return null;if(v===null||Array.isArray(v)||typeof v!=='object')throw Error('Expected a JSON object.');return v;}
function renderSummary(p,v,prefix=''){if(v===null){node(p,'p',prefix+'Unavailable');return;}for(const [k,x] of Object.entries(v)){const name=prefix+title(k);if(x!==null&&typeof x==='object'&&!Array.isArray(x))renderSummary(p,x,name+' · ');else if(Array.isArray(x)){node(p,'p',name+': '+(x.length?x.map(y=>typeof y==='object'?JSON.stringify(y):String(y)).join('; '):'None'));}else node(p,'p',name+': '+(x===null?'Unavailable':String(x)));}}
function profileConfig(){return {home_revision:num('home-revision',1,1000000),checkin_minute:minute('default-in'),checkout_minute:minute('default-out'),cleaning_minutes:num('cleaning',15,720),buffer_minutes:num('buffer',0,240),linen_required:Object.fromEntries(cats.map(c=>[c,num('req-'+c,0,999)]))};}
async function calendar(){const v=await call('dashboard',{from:$('from').value,through:$('through').value});$('metrics').replaceChildren();for(const [k,n] of [['Rental properties',v.properties],['Stays in range',v.items.length],['Same-day turnovers',v.items.filter(x=>x.same_day).length]]){const e=document.createElement('article');node(e,'span',k);node(e,'strong',n);$('metrics').append(e);}
 $('calendar-results').replaceChildren();for(const x of v.items){const a=card($('calendar-results'),'Stay #'+x.id+' · Rental #'+x.rental_id,local(x.arrival_at)+' — '+local(x.departure_at)+' · '+x.priority);if(x.turnover_id)button(a,'View calendar turnover #'+x.turnover_id,async()=>{await open(x.turnover_id);status('Turnover loaded.');});}
 $('inventory-overview').textContent=v.inventory_overview?'Company-wide inventory: '+v.inventory_overview.low_stock_count+' low-stock products; '+v.inventory_overview.pending_requests+' pending requests. Not allocated linen.':'Inventory overview unavailable.';
}
async function list(kind){
 const p=pages[kind],v=await call(kind==='property'?'profile-list':kind+'-list',{after_id:p.cursor,limit:25,...(kind==='property'?{}:{rental_id:null})});p.next=v.next_after_id;const target=$(kind+'-list');target.replaceChildren();
 for(const x of v.items){
  if(kind==='property'){const a=card(target,'Rental #'+x.id+' · Home DNA #'+x.property_id,'Version '+x.version+' · '+(x.home_current?'Current profile':'Home revision changed'));button(a,'Edit rental #'+x.id,async()=>{const v=await call('profile-get',{id:x.id});profileEdit=v;$('home-id').value=v.property_id;$('home-id').disabled=true;$('home-revision').value=v.current_home_revision;$('default-in').value=timeText(v.checkin_minute);$('default-out').value=timeText(v.checkout_minute);$('cleaning').value=v.cleaning_minutes;$('buffer').value=v.buffer_minutes;for(const c of cats)$('req-'+c).value=v.linen_required[c];$('profile-confirm').checked=false;$('profile-save').textContent='Save rental revision';status('Rental revision loaded.');});button(a,'Use rental #'+x.id,async()=>{resetStay();$('rental-id').value=x.id;$('arrival-time').value=timeText(x.checkin_minute);$('departure-time').value=timeText(x.checkout_minute);status('Rental selected.');});}
  else if(kind==='stay'){const a=card(target,'Stay #'+x.id+' · '+x.channel,x.status+' · '+local(x.arrival_at)+' — '+local(x.departure_at)+' · v'+x.version);if(x.status==='confirmed'){button(a,'Edit stay #'+x.id,async()=>{const v=await call('stay-get',{id:x.id});stayEdit=v;$('rental-id').value=v.rental_id;$('rental-id').disabled=true;$('channel').value=v.channel;$('channel').disabled=true;$('arrival-date').value=v.arrival_local.date;$('arrival-time').value=timeText(v.arrival_local.minute);$('departure-date').value=v.departure_local.date;$('departure-time').value=timeText(v.departure_local.minute);$('stay-confirm').checked=false;$('stay-save').textContent='Save stay revision';status('Stay revision loaded.');});button(a,'Cancel stay #'+x.id,async()=>{if(!window.confirm('Cancel this manual stay record?')){status('Cancelled action.');return;}await write('stay-cancel',{stay_id:x.id,expected_version:x.version,confirmed:true});invalidatePreview();await reload();status('Stay #'+x.id+' cancelled.');});button(a,'Plan stay #'+x.id,async()=>{$('stay-id').value=x.id;invalidatePreview();status('Departing stay selected.');});}}
  else{const a=card(target,'Turnover #'+x.id+' · Stay #'+x.stay_id,local(x.checkout_at)+' — '+local(x.deadline_at)+' · '+(x.current_plan?'Current plan':'Stale/cancelled')+' · Open for readiness');button(a,'Open turnover #'+x.id,async()=>{await open(x.id);status('Turnover loaded.');});}
 }
 if(!v.items.length)node(target,'p','No records.');$(kind+'-prev').disabled=!p.history.length;$(kind+'-next').disabled=p.next===null;
}
function planPayload(){return {stay_id:num('stay-id'),manual_deadline:$('manual-date').value?wall('manual-date','manual-time'):null,quote_id:optional('quote-id'),booking:json('booking',true)};}
function draw(v){
 selected=v;$('detail').hidden=false;$('turnover-detail').replaceChildren();const a=card($('turnover-detail'),'Turnover #'+v.id,'State: '+v.state+(v.late?' · Late / deadline passed':''));node(a,'p','Checkout: '+local(v.planning.window.checkout_at)+' · Deadline: '+local(v.planning.window.deadline_at));
 node(a,'p','Readiness: '+(v.ready?'Ready for guest':v.readiness.blockers.join(', ')||'Owner confirmation required'));
 if(v.readiness.quality)renderSummary(a,v.readiness.quality,'Inspection · ');
 if(v.planning.quote)renderSummary(a,v.planning.quote,'Estimated cleaning · ');
 if(v.planning.booking)node(a,'p','Booking preview options: '+v.planning.booking.option_count+' (not confirmed)');
 for(const c of cats){const x=v.linen.categories[c];node(a,'p',title(c)+': '+(x.counts?.clean??0)+' clean / '+x.required+' required; shortage '+x.shortage);for(const k of kinds)$(c+'-'+k).value=x.counts?.[k]??0;}
 $('job-id').value=v.job_id??'';$('inspection-id').value=v.inspection_id??'';$('event-confirm').checked=false;$('linen-confirm').checked=false;
 $('attach').disabled=!v.current_plan||v.last_event==='mark-ready';$('ready').disabled=!v.current_plan||!v.readiness.eligible||v.last_event==='mark-ready';$('revoke').disabled=v.last_event!=='mark-ready';$('cancel').disabled=v.last_event==='cancel';$('linen-form').querySelector('button').disabled=!v.current_plan;
 $('finance-result').replaceChildren();$('logistics-result').replaceChildren();
}
const getPayload=id=>({id,finance_from:null,finance_through:null,logistics:null});
async function open(id){draw(await call('turnover-get',getPayload(id)));}
async function reload(){await calendar();for(const k of Object.keys(pages))await list(k);if(selected)await open(selected.id);}
function submit(id,fn){$(id).addEventListener('submit',e=>{e.preventDefault();work(fn);});}
dateDefaults();
submit('login',async()=>{const r=await api('auth/login',{email:$('email').value,password:$('password').value},'');token=r.token;$('password').value='';try{await reload();$('workspace').hidden=false;$('login').hidden=true;status('Rental dashboard loaded.');}catch(e){clear();throw e;}});
$('logout').addEventListener('click',()=>work(async()=>{try{await api('auth/logout',{});}finally{clear();status('Signed out.');}}));
$('refresh').addEventListener('click',()=>work(async()=>{await reload();status('Rental dashboard loaded.');}));submit('calendar-form',async()=>{await calendar();status('Calendar loaded.');});
$('profile-new').addEventListener('click',resetProfile);$('stay-new').addEventListener('click',resetStay);
submit('profile-form',async()=>{const data={config:profileConfig(),confirmed:requireConfirmation('profile-confirm')};const v=await write(profileEdit?'profile-revise':'profile-create',profileEdit?{...data,rental_id:profileEdit.id,expected_version:profileEdit.version}:{...data,property_id:num('home-id')});resetProfile();invalidatePreview();await reload();status('Rental #'+v.id+' saved.');});
submit('stay-form',async()=>{const data={arrival:wall('arrival-date','arrival-time'),departure:wall('departure-date','departure-time'),confirmed:requireConfirmation('stay-confirm')};const v=await write(stayEdit?'stay-revise':'stay-create',stayEdit?{...data,stay_id:stayEdit.id,expected_version:stayEdit.version}:{...data,rental_id:num('rental-id'),channel:$('channel').value});resetStay();invalidatePreview();await reload();status('Stay #'+v.id+' saved.');});
for(const id of ['stay-id','manual-date','manual-time','quote-id','booking'])$(id).addEventListener('input',invalidatePreview);
submit('plan-form',async()=>{const data=planPayload(),v=await call('turnover-preview',data);preview={data,v};$('plan-result').replaceChildren();const w=v.planning.window,a=card($('plan-result'),w.feasible?'Feasible turnover':'Review required',w.priority+' · Available minutes: '+(w.available_minutes??'Unknown'));node(a,'p','Checkout: '+local(w.checkout_at)+' · Deadline: '+local(w.deadline_at));node(a,'p','Cleaning minutes: '+w.cleaning_minutes+' · Remaining: '+(w.remaining_minutes??'Unknown'));if(v.planning.booking)node(a,'p','Booking options: '+v.planning.booking.option_count+' (not confirmed)');$('plan-confirm').checked=false;$('prepare').disabled=!w.feasible;status('Turnover preview loaded.');});
$('prepare').addEventListener('click',()=>work(async()=>{if(!preview||JSON.stringify(planPayload())!==JSON.stringify(preview.data))throw Error('Preview current inputs first.');const v=await write('turnover-prepare',{...preview.data,preview_hash:preview.v.preview_hash,reviewed_at:preview.v.reviewed_at,confirmed:requireConfirmation('plan-confirm')});invalidatePreview();await list('turnover');draw(v);await calendar();status('Turnover #'+v.id+' prepared.');}));
submit('linen-form',async()=>{if(!selected)throw Error('Open a turnover.');const counts=Object.fromEntries(cats.map(c=>[c,Object.fromEntries(kinds.map(k=>[k,num(c+'-'+k,0,999)]))]));const v=await write('linen-check',{turnover_id:selected.id,expected_check_id:selected.linen_check_id,counts,confirmed:requireConfirmation('linen-confirm')});draw(v);status('Linen check saved.');});
for(const [id,kind] of [['attach','attach-job'],['ready','mark-ready'],['revoke','revoke-ready'],['cancel','cancel']])$(id).addEventListener('click',()=>work(async()=>{if(!selected)throw Error('Open a turnover.');const v=selected,link=kind==='attach-job'||kind==='mark-ready';const data={turnover_id:v.id,kind,expected_event_id:v.last_event_id,job_id:link?num('job-id'):null,inspection_id:link?num('inspection-id'):null,evidence_hash:kind==='mark-ready'?v.readiness.hash:null,confirmed:requireConfirmation('event-confirm')};try{draw(await write('turnover-event',data));await list('turnover');status('Turnover event saved.');}catch(e){if(token)try{await open(v.id);}catch{}throw e;}}));
submit('finance-form',async()=>{if(!selected)throw Error('Open a turnover.');const v=await call('turnover-get',{...getPayload(selected.id),finance_from:$('finance-from').value,finance_through:$('finance-through').value});draw(v);const a=card($('finance-result'),'Posted cleaning-service finance');renderSummary(a,v.finance);status('Finance read completed.');});
submit('logistics-form',async()=>{if(!selected)throw Error('Open a turnover.');const v=await call('turnover-get',{...getPayload(selected.id),logistics:json('logistics')});draw(v);const a=card($('logistics-result'),'Candidate logistics (no assignment)');renderSummary(a,v.logistics);status('Logistics preview loaded.');});
for(const k of Object.keys(pages)){const p=pages[k];$(k+'-next').addEventListener('click',()=>work(async()=>{if(p.next===null)return;p.history.push(p.cursor);p.cursor=p.next;await list(k);status('Page loaded.');}));$(k+'-prev').addEventListener('click',()=>work(async()=>{if(!p.history.length)return;p.cursor=p.history.pop();await list(k);status('Page loaded.');}));}
window.addEventListener('pagehide',clear);window.addEventListener('offline',()=>{clear();status('Offline. Sign in again when connected.');});
