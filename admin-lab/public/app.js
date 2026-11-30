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
 $('rooms').replaceChildren();state.rooms=0;addRoom();showView('dashboard');
}
async function api(path,body){
 const generation=state.generation;
 const headers={Accept:'application/json'};if(state.token)headers.Authorization='Bearer '+state.token;
 if(body!==undefined)headers['Content-Type']='application/json';
 const response=await fetch('/api'+path,{method:body===undefined?'GET':'POST',headers,body:body===undefined?undefined:JSON.stringify(body),cache:'no-store',credentials:'omit',redirect:'error'});
 const data=await response.json();
 if(generation!==state.generation)throw Error('Session changed.');
 if(response.status===401&&state.token){resetSession();throw Error('Session expired. Sign in again.');}
 if(!response.ok)throw Error(response.status===403?'Access denied.':response.status===429?'Too many attempts. Try later.':response.status===404?'Record not found.':'Request could not be completed.');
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
 $('create').hidden=me.role==='viewer';$('login-panel').hidden=true;$('workspace').hidden=false;$('logout').hidden=false;
 await loadLeads();}catch(error){resetSession();throw error;}
});});
$('logout').addEventListener('click',()=>void action(async()=>{
 try{await api('/v1/auth/logout',{});resetSession();status('Signed out.');}catch(error){resetSession();status('Local session cleared; server logout could not be confirmed.',true);}
}));
for(const b of document.querySelectorAll('[data-view]'))b.addEventListener('click',()=>{showView(b.dataset.view);if(b.dataset.view==='leads')void action(loadLeads);});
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
 const data=await api('/v1/estimates/calculate',{version:1,rooms,service:values.get('service'),frequency:values.get('frequency'),city:values.get('city')});
 $('estimate-output').textContent='Estimated price: $'+data.price+' · Estimated time: '+data.time;status('Server calculation complete.');
});});
$('lookup').addEventListener('submit',e=>{e.preventDefault();void action(async()=>{
 const id=String(new FormData(e.currentTarget).get('id'));$('pricing-output').hidden=true;$('pricing-output').textContent='';
 if(!/^[1-9][0-9]{0,17}$/.test(id))throw Error('Invalid record ID.');
 const data=await api('/v1/pricing/versions/'+id);$('pricing-output').textContent=JSON.stringify(data,null,2);$('pricing-output').hidden=false;status('Published version loaded.');
});});
window.addEventListener('pagehide',()=>{state.token=null;state.generation++;});
