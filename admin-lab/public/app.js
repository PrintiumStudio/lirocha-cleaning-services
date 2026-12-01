'use strict';
const $=id=>document.getElementById(id);
const city=['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem','Other'];
const services={residential:'Residential Cleaning',deep:'Deep Cleaning',move:'Move In / Move Out',commercial:'Commercial Cleaning'};
const roomTypes={bedroom:'Bedroom',bath:'Bathroom',kitchen:'Kitchen',living:'Living',dining:'Dining',office:'Office',laundry:'Laundry',hall:'Hall'};
const state={token:null,role:null,offset:0,limit:25,rooms:0,generation:0};
let busy=false;
function status(message,error=false){$('status').textContent=message;$('status').classList.toggle('error',error);}
function options(select,entries){select.replaceChildren(...entries.map(([value,label])=>new Option(label,value)));}
for(const form of [$('create'),$('calculate')])options(form.elements.namedItem('city'),city.map(c=>[c,c]));
options($('create').elements.namedItem('service'),Object.values(services).map(s=>[s,s]));
options($('calculate').elements.namedItem('service'),Object.entries(services));
function resetSession(){
 state.generation++;state.token=null;state.role=null;state.offset=0;
 $('workspace').hidden=true;$('logout').hidden=true;$('login-panel').hidden=false;$('create').hidden=true;
 $('login').reset();$('create').reset();$('lookup').reset();$('calculate').reset();
 $('lead-list').replaceChildren();$('detail-fields').replaceChildren();$('detail').hidden=true;
 $('pricing-output').textContent='';$('pricing-output').hidden=true;$('estimate-output').textContent='';
 $('lead-count').textContent='—';$('new-count').textContent='—';$('role-metric').textContent='—';$('role').textContent='';
 $('rooms').replaceChildren();state.rooms=0;addRoom();showView('dashboard');resetOperations();resetGovernance();resetLogistics();
}
async function api(path,body){
 const generation=state.generation;
 const headers={Accept:'application/json'};if(state.token)headers.Authorization='Bearer '+state.token;
 if(body!==undefined)headers['Content-Type']='application/json';
 const response=await fetch('/api'+path,{method:body===undefined?'GET':'POST',headers,body:body===undefined?undefined:JSON.stringify(body),cache:'no-store',credentials:'omit',redirect:'error'});
 const data=await response.json();
 if(generation!==state.generation)throw Error('Session changed.');
 if(response.status===401&&state.token){resetSession();throw Error('Session expired. Sign in again.');}
 if(!response.ok)throw Error(response.status===403?'Access denied.':response.status===429?'Too many attempts. Try later.':response.status===404?'Record not found.':response.status===409?'State or pricing conflict. Refresh records.':'Request could not be completed.');
 return data;
}
async function action(fn){if(busy)return;busy=true;status('Working…');try{await fn();}catch(error){status(error instanceof Error?error.message:'Request failed.',true);}finally{busy=false;}}
function showView(id){for(const el of document.querySelectorAll('[data-view]')){const selected=el.dataset.view===id;el.setAttribute('aria-pressed',String(selected));$(el.dataset.view).hidden=!selected;}}
function text(tag,value){const el=document.createElement(tag);el.textContent=String(value??'');return el;}
async function loadLeads(){
 const data=await api('/v1/leads?limit='+state.limit+'&offset='+state.offset);
 if(!Array.isArray(data.items))throw Error('Invalid lead list.');
 const items=data.items;$('lead-count').textContent=String(items.length);$('new-count').textContent=String(items.filter(l=>l.status==='new').length);
 $('page').textContent='Page '+(state.offset/state.limit+1);$('prev').disabled=state.offset===0;$('next').disabled=items.length<state.limit;
 $('lead-list').replaceChildren();$('detail').hidden=true;$('detail-fields').replaceChildren();
 for(const l of items){
  const item=document.createElement('div');item.className='lead';
  item.append(text('span',l.name+' · '+l.city+' · '+l.status));
  const b=text('button','View lead '+l.id);b.type='button';b.addEventListener('click',()=>action(async()=>{
   const detail=await api('/v1/leads/'+encodeURIComponent(l.id));
   $('detail-fields').replaceChildren();for(const k of ['name','email','phone','city','service','status','message']){$('detail-fields').append(text('dt',k),text('dd',detail[k]));}
   $('detail').hidden=false;status('Lead loaded.');
  }));item.append(b);$('lead-list').append(item);
 }
 if(!items.length)$('lead-list').append(text('p','No leads on this page.'));
 status('Lead list updated.');
}
$('login').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 const password=$('password').value,email=$('email').value;$('password').value='';
 const result=await api('/v1/auth/login',{email,password});
 if(typeof result.token!=='string'||!/^[a-f0-9]{64}$/.test(result.token))throw Error('Invalid session.');
 state.token=result.token;
 try{const me=await api('/v1/me');if(!['owner','staff','viewer'].includes(me.role))throw Error('Invalid role.');
 state.role=me.role;$('role').textContent=me.role;$('role-metric').textContent=me.role;
 $('create').hidden=me.role==='viewer';$('ops-action').hidden=me.role==='viewer';$('save-estimate').hidden=me.role==='viewer';$('ops-kind').querySelector('[value=audit]').hidden=me.role!=='owner';configureGovernance(me.role);document.querySelector('[data-view=logistics]').hidden=!writable();$('login-panel').hidden=true;$('workspace').hidden=false;$('logout').hidden=false;
 await loadLeads();}catch(error){resetSession();throw error;}
});});
$('logout').addEventListener('click',()=>void action(async()=>{
 try{await api('/v1/auth/logout',{});resetSession();status('Signed out.');}catch(error){resetSession();status('Local session cleared; server logout could not be confirmed.',true);}
}));
for(const b of document.querySelectorAll('[data-view]'))b.addEventListener('click',()=>{showView(b.dataset.view);if(b.dataset.view==='leads')void action(loadLeads);if(b.dataset.view==='operations')void action(loadOperations);if(b.dataset.view==='governance')void action(loadGovernance);});
$('refresh').addEventListener('click',()=>void action(loadLeads));
$('prev').addEventListener('click',()=>void action(async()=>{state.offset=Math.max(0,state.offset-state.limit);await loadLeads();}));
$('next').addEventListener('click',()=>void action(async()=>{state.offset+=state.limit;await loadLeads();}));
$('create').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 if(!['owner','staff'].includes(state.role))throw Error('Access denied.');
 const data=Object.fromEntries(new FormData(e.currentTarget));await api('/v1/leads',data);$('create').reset();state.offset=0;await loadLeads();status('Lead created.');
});});
function addRoom(){
 if($('rooms').children.length>=40)return;
 const id=++state.rooms,el=document.createElement('div');el.className='room';el.dataset.id=String(id);
 const grid=document.createElement('div');grid.className='form-grid';
 for(const [label,key,entries] of [['Room type','type',Object.entries(roomTypes)],['Size','size',[['S','Small'],['M','Medium'],['L','Large']]]]){
  const l=text('label',label),s=document.createElement('select');s.dataset.field=key;options(s,entries);if(key==='size')s.value='M';l.append(s);grid.append(l);
 }
 const heavy=text('label','Heavy cleaning');heavy.className='checkbox';const checkbox=document.createElement('input');checkbox.type='checkbox';checkbox.dataset.field='heavy';heavy.append(checkbox);grid.append(heavy);
 const remove=text('button','Remove room');remove.type='button';remove.addEventListener('click',()=>{el.remove();$('add-room').disabled=false;});
 el.append(grid,remove);$('rooms').append(el);$('add-room').disabled=$('rooms').children.length>=40;
}
$('add-room').addEventListener('click',addRoom);addRoom();
$('calculate').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 const values=new FormData(e.currentTarget);const rooms=[...$('rooms').children].map((el,position)=>({id:Number(el.dataset.id),type:el.querySelector('[data-field=type]').value,size:el.querySelector('[data-field=size]').value,heavy:el.querySelector('[data-field=heavy]').checked,position}));
 if(!rooms.length)throw Error('Add at least one room.');
 const input={version:1,rooms,service:values.get('service'),frequency:values.get('frequency'),city:values.get('city')};
 const data=await api('/v1/estimates/calculate',input);lastEstimate={...input,estimated_price:data.price};
 $('estimate-output').textContent='Estimated price: $'+data.price+' · Estimated time: '+data.time;status('Server calculation complete.');
});});
$('lookup').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 const id=String(new FormData(e.currentTarget).get('id'));$('pricing-output').hidden=true;$('pricing-output').textContent='';
 if(!/^[1-9][0-9]{0,17}$/.test(id))throw Error('Invalid record ID.');
 const data=await api('/v1/pricing/versions/'+id);$('pricing-output').textContent=JSON.stringify(data,null,2);$('pricing-output').hidden=false;status('Published version loaded.');
});});
window.addEventListener('pagehide',()=>{state.token=null;state.generation++;});

let opsOffset=0,lastEstimate=null;
function resetOperations(){
 opsOffset=0;lastEstimate=null;$('ops-kind').value='clients';$('ops-kind').querySelector('[value=audit]').hidden=true;
 $('ops-list').replaceChildren();$('ops-detail').replaceChildren();$('ops-counts').textContent='';$('ops-page').textContent='Page 1';
 $('ops-prev').disabled=true;$('ops-next').disabled=true;$('ops-action').reset();$('ops-action').hidden=true;$('ops-dates').hidden=true;
 $('save-estimate').reset();$('save-estimate').hidden=true;
}
function writable(){return ['owner','staff'].includes(state.role);}
function safeId(s){if(!/^[1-9][0-9]{0,17}$/.test(s))throw Error('Invalid record ID.');const id=Number(s);if(!Number.isSafeInteger(id))throw Error('Record ID exceeds safe browser range.');return id;}
$('calculate').addEventListener('input',()=>{lastEstimate=null;});
$('rooms').addEventListener('click',()=>{lastEstimate=null;});
$('add-room').addEventListener('click',()=>{lastEstimate=null;});
$('save-estimate').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 if(!writable())throw Error('Access denied.');if(!lastEstimate)throw Error('Calculate the current estimate first.');
 const data=await api('/v1/admin/estimates',{...lastEstimate,lead_id:safeId($('estimate-lead').value)});
 lastEstimate=null;$('save-estimate').reset();status('Estimate saved. ID '+data.id);
});});
async function loadOperations(){
 const overview=await api('/v1/admin/overview');const sum=x=>Object.values(x).reduce((a,b)=>a+Number(b),0);
 $('ops-counts').textContent='Leads: '+sum(overview.leads)+' · Clients: '+overview.clients+' · Estimates: '+sum(overview.estimates)+' · Jobs: '+sum(overview.jobs)+' · Upcoming: '+overview.upcoming;
 const kind=$('ops-kind').value;if(kind==='audit'&&state.role!=='owner')throw Error('Access denied.');
 const result=await api('/v1/admin/'+kind+'?limit=25&offset='+opsOffset);
 $('ops-list').replaceChildren();$('ops-detail').replaceChildren();
 $('ops-page').textContent='Page '+(opsOffset/25+1);$('ops-prev').disabled=opsOffset===0;$('ops-next').disabled=result.items.length<25;
 for(const r of result.items){
  const el=document.createElement('div');el.className='lead';
  el.append(text('span','#'+r.id+' · '+(r.name??r.status??r.action??r.starts_at??'Record')));
  const b=text('button','View '+kind+' '+r.id);b.type='button';b.addEventListener('click',()=>void action(async()=>{
   const data=['clients','estimates','jobs'].includes(kind)?await api('/v1/admin/'+kind+'/'+encodeURIComponent(r.id)):r;
   $('ops-detail').replaceChildren();for(const [key,value] of Object.entries(data))$('ops-detail').append(text('dt',key),text('dd',value!==null&&typeof value==='object'?JSON.stringify(value):value??'—'));
   status('Record loaded.');
  }));el.append(b);$('ops-list').append(el);
 }
 if(!result.items.length)$('ops-list').append(text('p','No records on this page.'));
 status('Operations updated.');
}
$('ops-refresh').addEventListener('click',()=>void action(loadOperations));
$('ops-kind').addEventListener('change',()=>{opsOffset=0;void action(loadOperations);});
$('ops-prev').addEventListener('click',()=>void action(async()=>{opsOffset=Math.max(0,opsOffset-25);await loadOperations();}));
$('ops-next').addEventListener('click',()=>void action(async()=>{opsOffset+=25;await loadOperations();}));
$('ops-command').addEventListener('change',()=>{$('ops-dates').hidden=!['schedule','reschedule'].includes($('ops-command').value);});
$('ops-action').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 if(!writable())throw Error('Access denied.');
 const id=safeId($('ops-id').value),cmd=$('ops-command').value;
 const transitions={contact:['leads','new','contacted'],'close-new':['leads','new','closed'],'close-contacted':['leads','contacted','closed'],request:['estimates','draft','requested'],accept:['estimates','requested','accepted'],decline:['estimates','requested','declined'],'expire-draft':['estimates','draft','expired'],'expire-requested':['estimates','requested','expired'],activate:['jobs','scheduled','active'],complete:['jobs','active','completed'],'cancel-pending':['jobs','pending','cancelled'],'cancel-scheduled':['jobs','scheduled','cancelled'],'cancel-active':['jobs','active','cancelled']};
 let result;
 if(cmd==='convert')result=await api('/v1/admin/leads/'+id+'/convert',{expected_status:'contacted'});
 else if(cmd==='job')result=await api('/v1/admin/jobs',{estimate_id:id});
 else if(['schedule','reschedule'].includes(cmd))result=await api('/v1/admin/jobs/'+id+'/schedule',{expected_status:cmd==='schedule'?'pending':'scheduled',starts_at:$('ops-start').value,ends_at:$('ops-end').value,timezone:'America/New_York'});
 else if(transitions[cmd]){const [entity,expected_status,status]=transitions[cmd];result=await api('/v1/admin/'+entity+'/'+id+'/transition',{expected_status,status});}
 else throw Error('Invalid action.');
 await loadOperations();status('Record action completed. ID '+result.id);
});});

let govOffset=0;
const govBase='/v1/admin/governance/';
const govCommands={
 'bill':['Create internal billing draft','owner','billing',[['estimate_id','Accepted estimate ID','id']]],
 'record':['Record billing draft','owner','billing/:id/transition',[['id','Billing ID','id'],['reason','Record reason','text',240]],{expected_status:'draft',status:'recorded'}],
 'void-draft':['Void billing draft','owner','billing/:id/transition',[['id','Billing ID','id'],['reason','Void reason','text',240]],{expected_status:'draft',status:'void'}],
 'void-recorded':['Void recorded billing','owner','billing/:id/transition',[['id','Billing ID','id'],['reason','Void reason','text',240]],{expected_status:'recorded',status:'void'}],
 'team-create':['Create team member','owner','team',[['display_name','Display name','text',120],['work_role','Work role','text',80]]],
 'team-update':['Update team member','owner','team/:id/update',[['id','Team member ID','id'],['display_name','Display name','text',120],['work_role','Work role','text',80],['expected_active','Currently active','bool'],['active','New active status','bool']]],
 'assign':['Assign or reassign job','staff','assignments',[['job_id','Job ID','id'],['team_id','New team ID','id'],['expected_team_id','Current team ID (blank if unassigned)','nullable-id']]],
 'content-create':['Create private CMS revision','owner','content',[['slot','Content slot','select',['home','about','service','contact']],['title','Title','text',120],['body','Plain-text draft','textarea',2000]]],
 'discard':['Discard CMS revision','owner','content/:id/discard',[['id','Content ID','id']],{expected_status:'draft'}],
 'consent':['Record synthetic consent decision','staff','consents',[['client_id','Client ID','id'],['channel','Channel','select',['email','sms']],['decision','Decision','select',['opt_in','withdraw']],['reason','Synthetic reason','text',240]]],
 'notice':['Create notification draft','staff','notifications',[['client_id','Client ID','id'],['channel','Channel','select',['email','sms']],['body','Synthetic draft body','textarea',500]]],
 'cancel':['Cancel notification draft','staff','notifications/:id/cancel',[['id','Notification ID','id']],{expected_status:'draft'}]
};
function canGovern(required){return state.role==='owner'||(required==='staff'&&state.role==='staff');}
function configureGovernance(role){
 const owner=role==='owner',staff=owner||role==='staff';
 for(const kind of ['billing','billing-summary','content'])$('gov-kind').querySelector('[value="'+kind+'"]').hidden=!owner;
 for(const kind of ['consents','notifications'])$('gov-kind').querySelector('[value="'+kind+'"]').hidden=!staff;
 $('gov-kind').value='team';$('gov-action').hidden=!staff;
 options($('gov-command'),Object.entries(govCommands).filter(([,v])=>canGovern(v[1])).map(([key,v])=>[key,v[0]]));renderGovFields();
}
function resetGovernance(){
 govOffset=0;$('gov-kind').value='team';$('gov-list').replaceChildren();$('gov-detail').replaceChildren();$('gov-page').textContent='Page 1';
 $('gov-prev').disabled=true;$('gov-next').disabled=true;$('gov-action').reset();$('gov-action').hidden=true;$('gov-fields').replaceChildren();$('gov-command').replaceChildren();
 for(const kind of ['billing','billing-summary','content','consents','notifications'])$('gov-kind').querySelector('[value="'+kind+'"]').hidden=true;
}
function renderGovFields(){
 const cmd=govCommands[$('gov-command').value];$('gov-fields').replaceChildren();$('gov-confirm').checked=false;
 if(!cmd||!canGovern(cmd[1]))return;
 for(const [key,label,type,extra] of cmd[3]){
  const wrap=text('label',label);let field;
  if(type==='select'||type==='bool'){field=document.createElement('select');options(field,type==='bool'?[['true','Yes'],['false','No']]:extra.map(x=>[x,x]));}
  else{field=document.createElement(type==='textarea'?'textarea':'input');if(type==='id'||type==='nullable-id'){field.inputMode='numeric';field.pattern='[1-9][0-9]{0,17}';}else if(extra)field.maxLength=extra;}
  field.id='gov-field-'+key;field.name=key;field.required=type!=='nullable-id';wrap.htmlFor=field.id;wrap.append(field);$('gov-fields').append(wrap);
 }
}
function govAllowed(kind){return ['team','assignments','catalog'].includes(kind)||(state.role==='owner'&&['billing','billing-summary','content'].includes(kind))||(canGovern('staff')&&['consents','notifications'].includes(kind));}
function showGovDetail(data){
 $('gov-detail').replaceChildren();for(const [key,value] of Object.entries(data))$('gov-detail').append(text('dt',key),text('dd',value!==null&&typeof value==='object'?JSON.stringify(value):value??'—'));
}
async function loadGovernance(){
 const kind=$('gov-kind').value;if(!govAllowed(kind))throw Error('Access denied.');
 const special=['catalog','billing-summary'].includes(kind);
 const data=await api(govBase+kind+(special?'':'?limit=25&offset='+govOffset));
 $('gov-list').replaceChildren();$('gov-detail').replaceChildren();$('gov-prev').disabled=special||govOffset===0;$('gov-next').disabled=special||data.items.length<25;
 $('gov-page').textContent=special?'Summary':'Page '+(govOffset/25+1);
 if(special){showGovDetail(data);}else{
  for(const r of data.items){
   const el=document.createElement('div');el.className='lead';el.append(text('span','#'+r.id+' · '+(r.display_name??r.title??r.status??r.decision??('Job '+r.job_id))));
   const b=text('button','View '+kind+' '+r.id);b.type='button';b.addEventListener('click',()=>void action(async()=>{
    const detail=['billing','team','content'].includes(kind)?await api(govBase+kind+'/'+encodeURIComponent(r.id)):r;showGovDetail(detail);status('Governance record loaded.');
   }));el.append(b);$('gov-list').append(el);
  }
  if(!data.items.length)$('gov-list').append(text('p','No records on this page.'));
 }
 status('Governance updated.');
}
$('gov-kind').addEventListener('change',()=>{govOffset=0;void action(loadGovernance);});
$('gov-refresh').addEventListener('click',()=>void action(loadGovernance));
$('gov-prev').addEventListener('click',()=>void action(async()=>{govOffset=Math.max(0,govOffset-25);await loadGovernance();}));
$('gov-next').addEventListener('click',()=>void action(async()=>{govOffset+=25;await loadGovernance();}));
$('gov-command').addEventListener('change',renderGovFields);
$('gov-action').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 const cmd=govCommands[$('gov-command').value];if(!cmd||!canGovern(cmd[1])||!$('gov-confirm').checked)throw Error('Action not authorized.');
 const payload={...(cmd[4]??{})};let path=cmd[2];
 for(const [key,label,type] of cmd[3]){
  const value=$('gov-field-'+key).value;const typed=type==='id'?safeId(value):type==='nullable-id'?(value===''?null:safeId(value)):type==='bool'?value==='true':value;
  if(key==='id')path=path.replace(':id',String(typed));else payload[key]=typed;
 }
 $('gov-confirm').checked=false;
 const result=await api(govBase+path,payload);await loadGovernance();status('Governance action completed. ID '+result.id);
});});

let logisticsContext=null;
function resetLogistics(){
 logisticsContext=null;$('logistics-context').reset();$('logistics-plan').reset();$('logistics-plan').hidden=true;
 for(const id of ['log-context','log-legs','log-road-points','log-result'])$(id).replaceChildren();
 document.querySelector('[data-view=logistics]').hidden=true;
}
function clock(minute){return String(Math.floor(minute/60)).padStart(2,'0')+':'+String(minute%60).padStart(2,'0');}
function minutes(id){const [h,m]=$(id).value.split(':').map(Number);return h*60+m;}
function logNumber(id){if($(id).value==='')throw Error('Enter required planning number.');return Number($(id).value);}
function clearLogPlan(){logisticsContext=null;$('logistics-plan').hidden=true;for(const id of ['log-context','log-legs','log-road-points','log-result'])$(id).replaceChildren();}
$('logistics-context').addEventListener('input',clearLogPlan);
$('logistics-context').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 if(!writable())throw Error('Access denied.');clearLogPlan();
 const payload={job_id:safeId($('log-job').value),start_date:$('log-date').value,days:logNumber('log-days')};
 const c=await api('/v1/admin/logistics/context',payload);logisticsContext={payload,data:c};
 const coverage=c.coverage_policy;$('log-coverage').hidden=!coverage;
 for(const id of ['log-lat','log-lon'])$(id).disabled=false;
 $('log-travel-source').value='manual';$('log-travel-source').querySelector('[value=road]').disabled=!c.road_routing_available;
 $('log-road-fields').hidden=true;$('log-legs').hidden=false;
 for(const id of ['log-locality','log-lat','log-lon'])$(id).value='';
 $('log-state').replaceChildren(new Option('Select state',''),...(coverage?coverage.states:['NH','MA']).map(s=>new Option(s,s)));
 $('log-context').append(text('p','Pending job '+c.candidate.job_id+' · '+c.candidate.city+' · '+c.candidate.frequency+' · '+c.candidate.duration_minutes+' labor minutes · $'+(c.candidate.price_cents/100).toFixed(2)));
 for(const day of c.days){
  const group=document.createElement('article');group.append(text('h3',day.date));
  if(day.blocked)group.append(text('p','Manual review required for this day.'));
  for(const v of day.visits)group.append(text('p','Job '+v.job_id+' · '+v.city+' · '+clock(v.start)+'–'+clock(v.end)+' · '+v.frequency+' · '+(v.team_id===null?'Unassigned':'Team member '+v.team_id)));
  if(!day.visits.length&&!day.blocked)group.append(text('p','No fixed visits.'));$('log-context').append(group);
 }
 for(const [i,leg] of c.required_legs.entries()){
  const el=document.createElement('div');el.className='log-leg';el.append(text('strong',leg.from+' → '+leg.to));
  for(const [key,label,max,step] of [['minutes','Minutes',360,1],['miles','Miles',300,.1]]){
   const wrap=text('label',label+' ('+leg.from+' to '+leg.to+')'),input=document.createElement('input');
   input.type='number';input.min='0';input.max=String(max);input.step=String(step);input.id='log-leg-'+i+'-'+key;wrap.append(input);el.append(wrap);
  }$('log-legs').append(el);
 }
 const ids=[...new Set(c.required_legs.flatMap(leg=>[leg.from,leg.to]).filter(id=>id!=='HQ'))];
 for(const id of ids){
  const el=document.createElement('fieldset');el.append(text('legend','Job '+id+' — operator-confirmed coordinates'));
  for(const [key,label,min,max] of [['lat','Latitude',41.1,45.4],['lon','Longitude',-73.6,-69.8]]){
   const wrap=text('label',label),input=document.createElement('input');input.type='number';input.min=String(min);input.max=String(max);input.step='any';input.id='log-road-'+id+'-'+key;input.disabled=true;wrap.append(input);el.append(wrap);
  }$('log-road-points').append(el);
 }
 $('logistics-plan').hidden=false;status('Schedule context loaded.');
});});
$('log-travel-source').addEventListener('change',()=>{
 const road=$('log-travel-source').value==='road';$('log-road-fields').hidden=!road;$('log-legs').hidden=road;
 for(const input of $('log-road-points').querySelectorAll('input')){input.disabled=!road;input.required=road;}
 for(const input of $('log-legs').querySelectorAll('input'))input.disabled=road;
 for(const id of ['log-lat','log-lon'])$(id).disabled=road;
 $('log-result').replaceChildren();
});
$('logistics-plan').addEventListener('input',()=>$('log-result').replaceChildren());
$('logistics-plan').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 if(!writable()||!logisticsContext)throw Error('Refresh schedule context.');
 $('log-result').replaceChildren();const {payload,data:c}=logisticsContext;const legs=[];const road=$('log-travel-source').value==='road';
 if(!road){
 for(const [i,leg] of c.required_legs.entries()){
  const m=$('log-leg-'+i+'-minutes').value,d=$('log-leg-'+i+'-miles').value;
  if(m===''&&d==='')continue;if(m===''||d==='')throw Error('Enter both minutes and miles, or leave both blank.');
  legs.push({...leg,minutes:Number(m),tenths_mile:Math.round(Number(d)*10)});
 }
 }
 const source=road?{road_points:[...new Set(c.required_legs.flatMap(leg=>[leg.from,leg.to]).filter(id=>id!=='HQ'))].map(job_id=>({job_id,lat:logNumber('log-road-'+job_id+'-lat'),lon:logNumber('log-road-'+job_id+'-lon')}))}:{legs};
 const evidence=c.coverage_policy?{locality_key:$('log-locality').value||null,...(road?{}:{destination_lat:$('log-lat').value===''?null:Number($('log-lat').value),destination_lon:$('log-lon').value===''?null:Number($('log-lon').value)})}:{};
 const r=await api('/v1/admin/logistics/recommend',{...payload,context_revision:c.context_revision,planning:{...evidence,state:$('log-state').value,work_start:minutes('log-start'),work_end:minutes('log-end'),lunch_start:minutes('log-ls'),lunch_end:minutes('log-le'),buffer_minutes:logNumber('log-buffer'),cost_cents_per_mile:logNumber('log-cost'),...source}});
 $('log-result').append(text('h3','Recommendations — not booked'),text('p','Service area: '+r.service_area.replaceAll('_',' ')+(r.mode==='local_osrm_estimate'?'. OpenStreetMap / OSRM car-profile estimate; no live traffic. Verify points, route and schedule before booking.':'. Manual inputs only; verify route and schedule before booking.')));
 if(r.mode==='local_osrm_estimate')for(const leg of r.legs)$('log-result').append(text('p',leg.from+' → '+leg.to+': '+leg.minutes+' min · '+(leg.tenths_mile/10).toFixed(1)+' mi'));
 for(const opt of r.recommendations){
  const article=document.createElement('article');article.className='log-option';
  article.append(text('h4',opt.date+' · '+clock(opt.start_minute)+'–'+clock(opt.end_minute)),text('p','HQ → '+opt.job_order.map(id=>'Job '+id).join(' → ')+' → HQ'),text('p','Extra travel: '+opt.extra_travel_minutes+' min · '+(opt.extra_tenths_mile/10).toFixed(1)+' mi · Estimated incremental driving cost: $'+(opt.extra_drive_cost_cents/100).toFixed(2)),text('p','Quote: $'+(opt.candidate_price_cents/100).toFixed(2)+' · '+opt.existing_visits+' existing visits. Not net profit.'));
  $('log-result').append(article);
 }
 if(!r.recommendations.length)$('log-result').append(text('p','No verified feasible recommendations on supplied inputs.'));
 for(const d of r.excluded_days)$('log-result').append(text('p',d.date+': '+d.reason.replaceAll('_',' ')));
 status('Route preview complete. No schedule changed.');
});});
