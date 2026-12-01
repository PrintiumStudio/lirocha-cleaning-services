'use strict';
const $=id=>document.getElementById(id);let session=null,timer=null,generation=0,loading=false;
let mapSeq=0;function clearPosition(){mapSeq++;$('distance').textContent='';$('position').textContent='';$('map').hidden=true;$('map').getContext('2d').clearRect(0,0,512,320);$('map-note').textContent='Road map unavailable until private map data is configured. No driving ETA.';}
function close(){generation++;session=null;clearInterval(timer);timer=null;loading=false;$('token').value='';$('issued').textContent='';$('owner-tools').hidden=true;$('status').textContent='Not connected';clearPosition();}
async function request(route,body,s){const r=await fetch('/api/v1/tracking/'+route,{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+s.token},cache:'no-store',body:JSON.stringify(body),signal:AbortSignal.timeout(8000)});if(!r.ok)throw new Error('Request unavailable');return r.json();}
function render(data){clearPosition();$('status').textContent=data.approaching?'Approaching':({'scheduled':'Scheduled','en_route':'On the way','arrived':'Arrived near your home','in_progress':'Cleaning in progress','completed':'Service completed','stopped':'Tracking ended'}[data.status]||'Unavailable');if(!data.position)return;const p=data.position;$('distance').textContent='GPS accuracy ±'+Math.round(p.accuracy_m)+' m · straight-line distance '+Math.round(data.straight_line_m)+' m (not road distance)';$('position').textContent='Latest GPS fix: '+p.lat.toFixed(5)+', '+p.lon.toFixed(5)+' · '+p.observed_at;void drawMap(p);}
async function refresh(){if(!session||loading)return;loading=true;const s=session,g=generation;try{const data=await request(s.role,s.role==='owner'?{job_id:s.job}:{},s);if(g===generation)render(data);}catch(e){if(g===generation){clearPosition();$('status').textContent='Tracking unavailable or expired. No current location.';}}finally{if(g===generation)loading=false;}}
$('access').addEventListener('submit',e=>{e.preventDefault();const token=$('token').value,role=$('role').value,job=Number($('job').value);if(role==='owner'&&(!Number.isSafeInteger(job)||job<1))return;close();session={role,token,job};$('owner-tools').hidden=role!=='owner';refresh();timer=setInterval(refresh,5000);});
$('close').addEventListener('click',close);window.addEventListener('pagehide',close);document.addEventListener('visibilitychange',()=>{if(document.hidden)close();});
$('issue').addEventListener('submit',async e=>{e.preventDefault();const s=session,g=generation;if(!s||s.role!=='owner')return;try{const r=await request('issue',{job_id:s.job,dest_lat:Number($('lat').value),dest_lon:Number($('lon').value)},s);if(g===generation){$('issued').textContent='Cleaner: '+r.cleaner_token+' | Customer: '+r.customer_token+' | Share confidentially with intended recipients only.';refresh();}}catch(e){if(g===generation)$('issued').textContent='Could not issue tracking.';}});
$('revoke').addEventListener('click',async()=>{const s=session;if(!s||s.role!=='owner')return;try{await request('revoke',{job_id:s.job},s);if(session===s){generation++;loading=false;clearInterval(timer);timer=null;session=null;$('issued').textContent='';$('owner-tools').hidden=true;clearPosition();$('status').textContent='Tracking revoked';}}catch(e){if(session===s)$('status').textContent='Revocation not confirmed';}});

async function drawMap(p){
 const seq=++mapSeq,z=14,n=2**z;if(Math.abs(p.lat)>85)return;
 const cx=(p.lon+180)/360*n*256,cy=(1-Math.asinh(Math.tan(p.lat*Math.PI/180))/Math.PI)/2*n*256,left=cx-256,top=cy-160,tasks=[];
 for(let ty=Math.floor(top/256);ty<=Math.floor((top+319)/256);ty++)for(let tx=Math.floor(left/256);tx<=Math.floor((left+511)/256);tx++){
   if(ty<0||ty>=n)continue;
   tasks.push((async()=>{const r=await fetch('/tracking-map/'+z+'/'+((tx+n)%n)+'/'+ty+'.png',{cache:'no-store',signal:AbortSignal.timeout(4000)});const attribution=r.headers.get('X-Map-Attribution');if(!r.ok||!attribution)throw Error('Map unavailable');return {bitmap:await createImageBitmap(await r.blob()),x:tx*256-left,y:ty*256-top,attribution};})());
 }
 const results=await Promise.allSettled(tasks);
 if(seq===mapSeq&&session&&results.length&&results.every(r=>r.status==='fulfilled')){
  const c=$('map'),ctx=c.getContext('2d');for(const r of results)ctx.drawImage(r.value.bitmap,r.value.x,r.value.y,256,256);
  ctx.fillStyle='#176348';ctx.strokeStyle='white';ctx.lineWidth=3;ctx.beginPath();ctx.arc(256,160,8,0,Math.PI*2);ctx.fill();ctx.stroke();c.hidden=false;
  $('map-note').textContent=results[0].value.attribution+' · GPS marker only. No driving ETA.';
 }
 for(const r of results)if(r.status==='fulfilled')r.value.bitmap.close();
}
