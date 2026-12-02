'use strict';
const $=id=>document.getElementById(id);
let token='',epoch=0,busy=false,catalog=null,selected=null,ruleCursor=0,runCursor=0,ruleNext=null,runNext=null,pending=null;
let ruleHistory=[],runHistory=[];
const actions=['approve','execute','cancel','resolve'];
const status=(s,error=false)=>{$('status').textContent=s;$('status').classList.toggle('error',error);};
function text(p,value,tag='p'){const n=document.createElement(tag);n.textContent=String(value);p.append(n);return n;}
function block(p,label,summary){const n=document.createElement('article');n.className='lead';text(n,label,'strong');if(summary!==undefined)text(n,summary);p.append(n);return n;}
function button(p,label,fn){const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',()=>work(fn));p.append(b);return b;}
function empty(id){$(id).replaceChildren();}
function clear(){
 epoch++;token='';catalog=null;selected=null;pending=null;ruleCursor=runCursor=0;ruleHistory=[];runHistory=[];ruleNext=runNext=null;
 $('workspace').hidden=true;$('login').hidden=false;$('transition-form').hidden=true;
 for(const f of document.querySelectorAll('form'))f.reset();$('password').value='';$('email').value='';
 for(const id of ['metrics','catalog','preview-result','rules','runs','run-detail','evaluation','skill','rule-skill','rule-metric','param-help'])empty(id);
}
async function api(path,body,auth=token){
 const g=epoch,r=await fetch('/api/v1/'+path,{method:'POST',headers:{'Content-Type':'application/json',...(auth?{Authorization:'Bearer '+auth}:{})},body:JSON.stringify(body),credentials:'omit',cache:'no-store',redirect:'error'});
 if(g!==epoch)throw Error('Session changed.');
 if(!r.ok){if(r.status===401||r.status===403)clear();if(r.status>=400&&r.status<500)pending=null;throw Error(r.status===401?'Sign in required.':r.status===403?'Owner access required.':r.status===409?'Conflict: reload current evidence and review again.':r.status===503?'Source unavailable or limit reached.':'Invalid request or record unavailable.');}
 return r.json();
}
const call=(a,b={})=>api('admin/automation/'+a,b);
async function work(fn){if(busy)return;busy=true;document.body.setAttribute('aria-busy','true');status('Working…');try{await fn();}catch(e){status(e.message||'Request unavailable.',true);}finally{busy=false;document.body.removeAttribute('aria-busy');}}
function object(id){let v;try{v=JSON.parse($(id).value);}catch{throw Error('Enter a valid JSON object.');}if(v===null||typeof v!=='object'||Array.isArray(v))throw Error('Enter a JSON object.');return v;}
function int(id,min=1,max=Number.MAX_SAFE_INTEGER){const v=$(id).value,n=Number(v);if(!/^-?\d+$/.test(v)||!Number.isSafeInteger(n)||n<min||n>max)throw Error('Enter a valid whole number.');return n;}
function requireConfirmation(id){if(!$(id).checked)throw Error('Explicit confirmation required.');return true;}
async function write(action,payload){
 const fingerprint=JSON.stringify([action,payload]);
 if(!pending||pending.fingerprint!==fingerprint)pending={fingerprint,key:crypto.randomUUID()};
 const v=await call(action,{...payload,request_key:pending.key});pending=null;return v;
}
function choices(id,values,chosen){const p=$(id);p.replaceChildren();for(const v of values){const o=document.createElement('option');o.value=v;o.textContent=v;p.append(o);}if(values.includes(chosen))p.value=chosen;}
const today=()=>{const p=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date()).map(x=>[x.type,x.value]));return p.year+'-'+p.month+'-'+p.day;};
function defaultParams(skill){
 if(skill==='quality-inspector')return {days:30};
 if(skill==='finance-analyst')return {from:today(),through:today()};
 if(skill==='business-intelligence')return {days:30,from:today(),through:today()};
 return {};
}
const helps={'smart-quote':'Copy the exact calculate parameters from Smart Quote: property_id, property_revision, policy_version, service, frequency, city, crew, travel_minutes, distance_hundredths, extras, proposed_cents.','smart-logistics':'Copy the existing recommend parameters: job_id, start_date, days, context_revision, planning. Obtain the current context in Smart Logistics first.','smart-booking':'Copy the existing preview parameters: quote_id, start_date, start_minute, count, team_ids, state, locality_key, area_revision, route, replace_id.','home-dna':'Use {"id": property ID}. Only revision and room count are returned.','quality-inspector':'Use {"days":30} or {"days":90}.','finance-analyst':'Use {"from":"YYYY-MM-DD","through":"YYYY-MM-DD"} (up to 366 dates).','inventory-manager':'Use {}.','academy-coach':'Use {}.','customer-experience':'Use {"client_id": ID,"after_id":0,"limit":25}. A full page is conservatively treated as partial.','business-intelligence':'Use {"days":30,"from":"YYYY-MM-DD","through":"YYYY-MM-DD"}.'};
function skillHelp(reset=false){const s=$('skill').value;$('param-help').textContent=helps[s]||'';if(reset)$('params').value=JSON.stringify(defaultParams(s),null,2);}
function ruleFields(reset=false){const s=$('rule-skill').value;choices('rule-metric',catalog.rule_metrics[s]||[],$('rule-metric').value);if(reset)$('rule-params').value=JSON.stringify(defaultParams(s),null,2);}
async function loadCatalog(){
 catalog=await call('catalog');const all=catalog.skills,dev=all.filter(x=>x.kind==='development'),biz=all.filter(x=>x.kind==='business');
 empty('metrics');for(const [name,v] of [['Skills',all.length],['Business handlers',biz.length],['Developer guidance',dev.length]]){const a=document.createElement('article');text(a,name,'span');text(a,v,'strong');$('metrics').append(a);}
 empty('catalog');for(const s of all){block($('catalog'),s.id+' · '+s.version,s.description+' · '+(s.handler?'Read/preview handler':'Guidance only'));}
 choices('skill',biz.map(x=>x.id),$('skill').value);choices('rule-skill',Object.keys(catalog.rule_metrics),$('rule-skill').value);skillHelp();ruleFields();
}
function configuration(){return {skill:$('rule-skill').value,metric:$('rule-metric').value,operator:$('rule-op').value,threshold:int('threshold',-1000000000000,1000000000000),params:object('rule-params')};}
async function loadRules(){
 const r=await call('rule-list',{after_id:ruleCursor,limit:50});ruleNext=r.next_after_id;empty('rules');
 for(const v of r.items){
  const a=block($('rules'),'Rule #'+v.id+' · '+v.name,'v'+v.version+' · '+(v.enabled?'Enabled':'Disabled')+' · '+v.skill+' / '+v.metric+' '+v.operator+' '+v.threshold);
  button(a,v.enabled?'Disable rule #'+v.id:'Enable rule #'+v.id,async()=>{if(!window.confirm('Change this internal rule state?')){status('Cancelled.');return;}await write('rule-state',{rule_id:v.id,expected_version:v.version,expected_state_id:v.state_id,enabled:!v.enabled,confirmed:true});await loadRules();status('Rule state saved.');});
  button(a,'Edit rule #'+v.id,async()=>{$('version-id').value=v.id;$('version-number').value=v.version;$('rule-skill').value=v.skill;ruleFields();$('rule-metric').value=v.metric;$('rule-op').value=v.operator;$('threshold').value=v.threshold;$('rule-params').value=JSON.stringify(v.params,null,2);status('Rule version fields loaded.');});
 }
 if(!r.items.length)text($('rules'),'No rules.');
 $('rules-prev').disabled=!ruleHistory.length;$('rules-next').disabled=ruleNext===null;
}
async function loadRuns(){
 const r=await call('run-list',{after_id:runCursor,limit:20});runNext=r.next_after_id;empty('runs');
 for(const v of r.items){const a=block($('runs'),'Run #'+v.id+' · '+v.skill,v.state+(v.task_id===null?'':' · Internal task #'+v.task_id));button(a,'Open run #'+v.id,async()=>{await showRun(v.id);status('Run loaded.');});}
 if(!r.items.length)text($('runs'),'No runs.');$('runs-prev').disabled=!runHistory.length;$('runs-next').disabled=runNext===null;
}
function summary(p,v,prefix=''){
 for(const [k,val] of Object.entries(v)){const key=prefix+k.replaceAll('_',' ');if(val!==null&&typeof val==='object'&&!Array.isArray(val))summary(p,val,key+' · ');else text(p,key+': '+(val===null?'Unavailable':String(val)));}
}
function drawRun(v){
 selected=v;empty('run-detail');const a=block($('run-detail'),'Run #'+v.id+' · '+v.skill,'State: '+v.state+' · '+(v.fresh?'Current evidence window':'Expired or superseded')+' · expires '+v.expires_at);
 summary(a,v.snapshot);for(const e of v.events||[])text(a,e.kind+' · '+e.created_at);
 if(v.task_id!==null)text(a,'Internal review task #'+v.task_id);
 $('transition-form').hidden=false;$('transition-confirm').checked=false;
 $('execute-params').disabled=v.rule_id!==null;
 $('approve').disabled=v.state!=='prepared'||!v.fresh;
 $('execute').disabled=v.state!=='approved'||!v.fresh;
 $('cancel').disabled=!['prepared','approved'].includes(v.state);$('resolve').disabled=v.state!=='executed';
}
async function showRun(id){drawRun(await call('run-get',{run_id:id}));}
async function reload(){await loadCatalog();await loadRules();await loadRuns();if(selected)await showRun(selected.id);}
$('login').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const r=await api('auth/login',{email:$('email').value,password:$('password').value},'');token=r.token;$('password').value='';try{await reload();$('workspace').hidden=false;$('login').hidden=true;status('Automation dashboard loaded.');}catch(e){clear();throw e;}});});
$('logout').addEventListener('click',()=>work(async()=>{try{await api('auth/logout',{});}finally{clear();status('Signed out.');}}));
$('refresh').addEventListener('click',()=>work(async()=>{await reload();status('Automation dashboard loaded.');}));
$('skill').addEventListener('change',()=>skillHelp(true));$('rule-skill').addEventListener('change',()=>ruleFields(true));
$('preview-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const v=await call('preview',{skill:$('skill').value,params:object('params')});empty('preview-result');const a=block($('preview-result'),v.skill+' · dry run',v.summary.partial?'Partial evidence; not eligible for preparation.':'Read-only evidence');summary(a,v.summary);status('Skill preview loaded.');});});
$('prepare').addEventListener('click',()=>work(async()=>{const params=object('params'),v=await write('prepare',{skill:$('skill').value,params});$('execute-params').value=JSON.stringify(params,null,2);await loadRuns();await showRun(v.id);status('Run #'+v.id+' prepared.');}));
$('rule-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const v=await write('rule-create',{name:$('rule-name').value,config:configuration(),confirmed:requireConfirmation('rule-confirm')});$('rule-confirm').checked=false;await loadRules();status('Rule #'+v.id+' created.');});});
$('version-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const v=await write('rule-version',{rule_id:int('version-id'),expected_version:int('version-number',1,999),config:configuration(),confirmed:requireConfirmation('version-confirm')});$('version-confirm').checked=false;await loadRules();status('Rule #'+v.id+' version saved.');});});
$('evaluate-form').addEventListener('submit',e=>{e.preventDefault();work(async()=>{const ids=$('rule-ids').value.split(',').map(x=>{if(!/^\d+$/.test(x.trim())||!Number.isSafeInteger(Number(x))||Number(x)<1)throw Error('Invalid rule ID.');return Number(x);});if(ids.length>5||new Set(ids).size!==ids.length)throw Error('Select up to five unique rules.');const r=await write('evaluate',{rule_ids:ids});empty('evaluation');for(const v of r.items){const a=block($('evaluation'),'Rule #'+v.rule_id,v.status);if(v.run_id)button(a,'Review run #'+v.run_id,async()=>{await showRun(v.run_id);status('Run loaded.');});}await loadRuns();status(r.partial?'Rule evaluation completed with unavailable or deferred evidence.':'Rule evaluation completed.');});});
for(const action of actions)$(action).addEventListener('click',()=>work(async()=>{if(!selected)throw Error('Open a run first.');const id=selected.id,payload={run_id:id,snapshot_hash:selected.snapshot_hash,confirmed:requireConfirmation('transition-confirm')};if(action==='execute')payload.params=selected.rule_id===null?object('execute-params'):null;try{const r=await write(action,payload);drawRun(r);await loadRuns();status('Run #'+id+' '+r.state+'.');}catch(e){if(token)try{await showRun(id);}catch{}throw e;}}));
for(const [key,load] of [['rules',loadRules],['runs',loadRuns]]){const rule=key==='rules';$(key+'-next').addEventListener('click',()=>work(async()=>{const next=rule?ruleNext:runNext;if(next===null)return;if(rule){ruleHistory.push(ruleCursor);ruleCursor=next;}else{runHistory.push(runCursor);runCursor=next;}await load();status('Page loaded.');}));$(key+'-prev').addEventListener('click',()=>work(async()=>{const history=rule?ruleHistory:runHistory;if(!history.length)return;if(rule)ruleCursor=history.pop();else runCursor=history.pop();await load();status('Page loaded.');}));}
window.addEventListener('pagehide',clear);window.addEventListener('offline',()=>{clear();status('Offline. Sign in again when connected.');});
