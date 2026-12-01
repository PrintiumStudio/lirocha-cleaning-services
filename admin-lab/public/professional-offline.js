'use strict';
// Only minimal enumerated event data, never credentials, GPS, names, addresses or instructions.
window.ProfessionalQueue=(()=>{
 const NAME='lirocha-professional-queue-v1',STORE='events',MAX=100,TTL=86400;
 const keys=['request_key','kind','job_id','assignment_version','observed_at','code','available_from','available_until'];
 const allowed=['check_in','pause','resume','check_out','checklist','incident','availability'];
 const codes=['supplies_ready','rooms_cleaned','final_review','access_problem','safety_issue','supply_shortage','damage_report','other','available','unavailable'];
 const date=v=>v===null||(typeof v==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(v));
 function valid(e){return !!e&&typeof e==='object'&&Object.keys(e).length===keys.length&&keys.every(k=>Object.hasOwn(e,k))&&typeof e.request_key==='string'&&/^[a-f0-9-]{36}$/.test(e.request_key)&&allowed.includes(e.kind)&&(e.job_id===null||Number.isSafeInteger(e.job_id)&&e.job_id>0)&&(e.assignment_version===null||typeof e.assignment_version==='string'&&/^[a-f0-9]{64}$/.test(e.assignment_version))&&Number.isSafeInteger(e.observed_at)&&e.observed_at>0&&(e.code===null||codes.includes(e.code))&&date(e.available_from)&&date(e.available_until);}
 function db(){return new Promise((resolve,reject)=>{const r=indexedDB.open(NAME,1);r.onupgradeneeded=()=>r.result.createObjectStore(STORE,{keyPath:'seq',autoIncrement:true});r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(Error('Offline storage unavailable.'));r.onblocked=()=>reject(Error('Offline storage blocked.'));});}
 async function tx(mode,work){const d=await db();try{return await new Promise((resolve,reject)=>{const t=d.transaction(STORE,mode),s=t.objectStore(STORE);let out;try{work(s,v=>{out=v;});}catch(e){t.abort();reject(e);}t.oncomplete=()=>resolve(out);t.onerror=()=>reject(Error('Offline storage failed.'));t.onabort=()=>reject(Error('Offline storage cancelled.'));});}finally{d.close();}}
 async function prepare(account){return tx('readwrite',(s,set)=>{const q=s.getAll();q.onsuccess=()=>{let removed=0;for(const r of q.result){if(r.account!==account||!valid(r.event)||r.event.observed_at<Math.floor(Date.now()/1000)-TTL){s.delete(r.seq);removed++;}}set(removed);};});}
 async function list(account){return tx('readonly',(s,set)=>{const q=s.getAll();q.onsuccess=()=>set(q.result.filter(r=>r.account===account&&valid(r.event)));});}
 async function add(account,event){if(!Number.isSafeInteger(account)||account<1||!valid(event))throw Error('Invalid offline event.');return tx('readwrite',(s,set)=>{const q=s.getAll();q.onsuccess=()=>{if(q.result.some(r=>r.account!==account)||q.result.length>=MAX){set(false);return;}s.add({account,event});set(true);};}).then(ok=>{if(!ok)throw Error('Queue is full or belongs to a different account.');});}
 async function remove(account,seq){return tx('readwrite',(s,set)=>{const q=s.get(seq);q.onsuccess=()=>{if(q.result?.account===account)s.delete(seq);set(true);};});}
 async function clear(account){return tx('readwrite',(s,set)=>{const q=s.getAll();q.onsuccess=()=>{for(const r of q.result)if(r.account===account)s.delete(r.seq);set(true);};});}
 return {prepare,list,add,remove,clear};
})();
