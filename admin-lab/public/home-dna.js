'use strict';
const $=id=>document.getElementById(id);
const sets={pets:['dog','cat','bird','other'],restrictions:['no_bleach','no_ammonia','no_fragrance','no_abrasives','no_acidic_cleaners'],preferences:['shoes_off','quiet_cleaning','eco_products','avoid_moving_furniture','close_doors','prioritize_kitchen','prioritize_bathrooms'],types:['bedroom','bath','kitchen','living','dining','office','laundry','hall'],floors:['hardwood','tile','carpet','laminate','vinyl','stone','other'],surfaces:['wood','glass','steel','stone','laminate','ceramic','fabric','other']};
let token='',role='',generation=0,busy=false,id=0,revision=0,client=0,after=null,before=null,requestKey='',nextKey=1,staffLoaded=0,sessionTimer=null;
const status=s=>{$('status').textContent=s;};
function options(el,items,selected=[]){el.replaceChildren(...items.map(x=>new Option(x.replaceAll('_',' '),x,false,selected.includes(x))));}
const selected=el=>Array.from(el.selectedOptions,x=>x.value);
function clearAccess(){staffLoaded=0;$('access-rev').value='';$('access-status').textContent='';$('apply-access').disabled=true;}
function clearEditor(){id=0;revision=0;requestKey='';before=null;nextKey=1;$('profile').reset();$('access').reset();clearAccess();$('rooms').replaceChildren();$('history-list').replaceChildren();$('revision').textContent='';$('history-panel').hidden=true;$('access').hidden=true;$('older').hidden=true;$('editor').hidden=true;}
function clear(){generation++;token='';role='';busy=false;client=0;after=null;clearTimeout(sessionTimer);sessionTimer=null;clearEditor();$('login').reset();$('lookup').reset();$('properties').replaceChildren();$('role').textContent='';$('workspace').hidden=true;$('login').hidden=false;$('logout').hidden=true;$('new').hidden=true;$('more').hidden=true;}
async function request(path,body,t=token){
 const r=await fetch('/api/v1/'+path,{method:'POST',headers:{'Content-Type':'application/json',...(t?{Authorization:'Bearer '+t}:{})},body:JSON.stringify(body),cache:'no-store',signal:AbortSignal.timeout(10000)});
 if(!r.ok){const e=new Error('Request rejected ('+r.status+'). Reload before retrying a conflict.');e.status=r.status;throw e;}return r.json();
}
const dna=(path,body)=>request('admin/home-dna/'+path,body);
async function action(fn){if(busy)return;busy=true;const g=generation;try{await fn(g);}catch(e){if(g===generation){if(e.status===401||e.status===403||$('workspace').hidden){const t=token;clear();if(t)void request('auth/logout',{},t).catch(()=>{});}else if(e.status===404){clearEditor();$('properties').replaceChildren();$('more').hidden=true;$('new').hidden=true;}status(e.message||'Unavailable');}}finally{if(g===generation)busy=false;}}
function field(parent,labelText,tag,props={}){
 const l=document.createElement('label');l.append(document.createTextNode(labelText));const el=document.createElement(tag);Object.assign(el,props);l.append(el);parent.append(l);return el;
}
function room(data){
 if($('rooms').children.length>=40)return;
 const f=document.createElement('fieldset');f.className='room';const legend=document.createElement('legend');legend.textContent='Room '+data.key;f.append(legend);f.dataset.key=String(data.key);
 const t=field(f,'Type','select',{className:'type'});options(t,sets.types,[data.type]);
 const z=field(f,'Size','select',{className:'size'});options(z,['S','M','L'],[data.size]);
 field(f,'Square feet','input',{className:'sqft',type:'number',min:'1',max:'100000',step:'1',required:true,value:String(data.sqft)});
 const fl=field(f,'Floor','select',{className:'floor'});options(fl,sets.floors,[data.floor]);
 const sf=field(f,'Surfaces','select',{className:'surfaces',multiple:true,size:4});options(sf,sets.surfaces,data.surfaces);
 for(const key of ['delicate','heavy']){const c=field(f,key==='delicate'?'Delicate furniture':'Heavy cleaning','input',{type:'checkbox',className:key,checked:data[key]});c.parentElement.className='checkbox';}
 const del=document.createElement('button');del.type='button';del.textContent='Remove room';del.addEventListener('click',()=>{if(!busy&&$('rooms').children.length>1)f.remove();});f.append(del);$('rooms').append(f);
}
function addRoom(){if(nextKey>2147483647||$('rooms').children.length>=40){status('Room limit reached');return;}room({key:nextKey++,type:'bedroom',size:'M',sqft:100,floor:'other',surfaces:[],delicate:false,heavy:false});}
function show(p){
 clearEditor();id=p.id||0;revision=p.revision||0;requestKey=id?'':crypto.randomUUID();$('editor-title').textContent=id?'Property '+id:'New property';$('revision').textContent=id?'Current revision '+revision:'New profile';
 const v=p.profile||{label:'',sqft:1000,rooms:[],pets:[],restrictions:[],preferences:[]};
 $('nickname').value=v.label;$('sqft').value=String(v.sqft);for(const k of ['pets','restrictions','preferences'])options($(k),sets[k],v[k]);
 nextKey=Math.max(0,...v.rooms.map(x=>x.key))+1;for(const x of v.rooms)room(x);if(!v.rooms.length)addRoom();
 $('editor').hidden=false;$('history-panel').hidden=!id;$('access').hidden=!id||role!=='owner';
}
function payload(){return {label:$('nickname').value,sqft:Number($('sqft').value),pets:selected($('pets')),restrictions:selected($('restrictions')),preferences:selected($('preferences')),rooms:Array.from($('rooms').children,f=>({key:Number(f.dataset.key),type:f.querySelector('.type').value,size:f.querySelector('.size').value,sqft:Number(f.querySelector('.sqft').value),floor:f.querySelector('.floor').value,surfaces:selected(f.querySelector('.surfaces')),delicate:f.querySelector('.delicate').checked,heavy:f.querySelector('.heavy').checked}))};}
async function list(g,append=false){const r=await dna('list',{client_id:client,after_id:append?after:0,limit:25});if(g!==generation)return;if(!append)$('properties').replaceChildren();for(const p of r.items){const b=document.createElement('button');b.type='button';b.textContent=p.label+' · #'+p.id+' · rev '+p.revision;b.addEventListener('click',()=>void action(async x=>{const v=await dna('get',{id:p.id});if(x===generation)show(v);}));$('properties').append(b);}after=r.next_after_id;$('more').hidden=after===null;$('new').hidden=role!=='owner';status(r.items.length+' properties loaded');}
$('login').addEventListener('submit',e=>{e.preventDefault();void action(async g=>{const email=$('email').value,password=$('password').value;$('password').value='';const r=await request('auth/login',{email,password},'');if(g!==generation)return;token=r.token;const me=await fetch('/api/v1/me',{headers:{Authorization:'Bearer '+token},cache:'no-store',signal:AbortSignal.timeout(8000)});if(!me.ok)throw Error('Identity unavailable');const a=await me.json();if(g!==generation)return;if(!['owner','staff'].includes(a.role)){const t=token;clear();void request('auth/logout',{},t).catch(()=>{});status('Access denied');return;}role=a.role;$('role').textContent='Role: '+role;$('workspace').hidden=false;$('login').hidden=true;$('logout').hidden=false;sessionTimer=setTimeout(()=>{clear();status('Session expired');},Math.max(0,Math.min(3600,r.expires_in)-5)*1000);status('Signed in');});});
$('logout').addEventListener('click',()=>{const t=token;clear();if(t)void request('auth/logout',{},t).catch(()=>{});status('Signed out');});
window.addEventListener('pagehide',clear);
$('lookup').addEventListener('submit',e=>{e.preventDefault();if(busy)return;client=Number($('client').value);clearEditor();$('properties').replaceChildren();$('new').hidden=true;$('more').hidden=true;void action(g=>list(g));});
$('more').addEventListener('click',()=>{if(after!==null)void action(g=>list(g,true));});
$('new').addEventListener('click',()=>{if(!busy&&role==='owner'&&client)show({});});
$('add-room').addEventListener('click',()=>{if(!busy)addRoom();});
$('profile').addEventListener('submit',e=>{e.preventDefault();void action(async g=>{const p=payload();const r=id?await dna('revise',{id,expected_revision:revision,profile:p}):await dna('create',{client_id:client,request_key:requestKey,profile:p});if(g!==generation)return;show(r);await list(g);if(g===generation)status('Saved revision '+r.revision);});});
async function history(g,append=false){const r=await dna('history',{id,before_revision:append?before:1000001,limit:10});if(g!==generation)return;if(!append)$('history-list').replaceChildren();for(const v of r.items){const d=document.createElement('details');const s=document.createElement('summary');s.textContent='Revision '+v.revision+' · '+v.created_at;const pre=document.createElement('pre');pre.textContent=JSON.stringify(v.profile,null,2);d.append(s,pre);$('history-list').append(d);}before=r.next_before_revision;$('older').hidden=before===null;}
$('history').addEventListener('click',()=>void action(g=>history(g)));
$('older').addEventListener('click',()=>{if(before!==null)void action(g=>history(g,true));});
$('staff').addEventListener('input',clearAccess);
$('access-state').addEventListener('click',()=>void action(async g=>{const staff=Number($('staff').value);clearAccess();const r=await dna('access-state',{id,staff_id:staff});if(g===generation&&Number($('staff').value)===staff){staffLoaded=staff;$('access-rev').value=String(r.revision);$('access-status').textContent=r.allowed?'Access granted':'No access';$('allowed').value=r.allowed?'revoke':'grant';$('apply-access').disabled=false;}}));
$('access').addEventListener('submit',e=>{e.preventDefault();if(!staffLoaded||Number($('staff').value)!==staffLoaded)return;void action(async g=>{const staff=staffLoaded;const r=await dna('access',{id,staff_id:staff,expected_revision:Number($('access-rev').value),allowed:$('allowed').value==='grant'});if(g===generation){clearAccess();status('Staff access revision '+r.revision+' saved. Load state to change again.');}});});
