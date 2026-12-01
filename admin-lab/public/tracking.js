'use strict';
const $=id=>document.getElementById(id);let session=null,timer=null,generation=0,loading=false;
let etaTimer=null;function clearETA(){clearTimeout(etaTimer);etaTimer=null;$('eta').textContent='';}
let mapSeq=0;function clearPosition(){clearETA();mapSeq++;$('distance').textContent='';$('position').textContent='';$('map').hidden=true;$('map').getContext('2d').clearRect(0,0,512,320);$('map-note').textContent='Local road map unavailable or no fresh GPS fix.';}
function close(){generation++;session=null;clearInterval(timer);timer=null;loading=false;$('token').value='';$('issued').textContent='';$('owner-tools').hidden=true;$('status').textContent='Not connected';clearPosition();}
async function request(route,body,s){const r=await fetch('/api/v1/tracking/'+route,{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+s.token},cache:'no-store',body:JSON.stringify(body),signal:AbortSignal.timeout(8000)});if(!r.ok)throw new Error('Request unavailable');return r.json();}
function renderETA(data,requestMs){
 const valid=data.eta_valid_for_seconds*1000-requestMs;
 if(data.eta_source!=='local_osrm_car_profile'||data.eta_traffic_live!==false||!Number.isInteger(data.eta_minutes)||data.eta_minutes<1||!Number.isFinite(data.eta_road_miles)||data.eta_road_miles<0||!Number.isFinite(valid)||valid<=0||valid>10000||typeof data.eta_arrival_at!=='string'||!Number.isFinite(Date.parse(data.eta_arrival_at))){
  $('eta').textContent='Driving ETA currently unavailable.';return;
 }
 const clock=new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',hour:'numeric',minute:'2-digit',timeZoneName:'short'}).format(new Date(data.eta_arrival_at));
 $('eta').textContent='Estimated arrival: '+clock+' · '+data.eta_minutes+' min · '+data.eta_road_miles.toFixed(1)+' road mi. OSRM / © OpenStreetMap contributors; no live traffic.';
 etaTimer=setTimeout(clearETA,valid);
}
function render(data,requestMs){clearPosition();$('status').textContent=data.approaching?'Approaching':({'scheduled':'Scheduled','en_route':'On the way','arrived':'Arrived near your home','in_progress':'Cleaning in progress','completed':'Service completed','stopped':'Tracking ended'}[data.status]||'Unavailable');if(!data.position)return;renderETA(data,requestMs);const p=data.position;$('distance').textContent='GPS accuracy ±'+Math.round(p.accuracy_m)+' m · straight-line distance '+Math.round(data.straight_line_m)+' m (not road distance)';$('position').textContent='Latest GPS fix: '+p.lat.toFixed(5)+', '+p.lon.toFixed(5)+' · '+p.observed_at;void drawMap(p);}
async function refresh(){if(!session||loading)return;loading=true;const s=session,g=generation,started=performance.now();try{const data=await request(s.role,s.role==='owner'?{job_id:s.job}:{},s);if(g===generation)render(data,performance.now()-started);}catch(e){if(g===generation){clearPosition();$('status').textContent='Tracking unavailable or expired. No current location.';}}finally{if(g===generation)loading=false;}}
$('access').addEventListener('submit',e=>{e.preventDefault();const token=$('token').value,role=$('role').value,job=Number($('job').value);if(role==='owner'&&(!Number.isSafeInteger(job)||job<1))return;close();session={role,token,job};$('owner-tools').hidden=role!=='owner';refresh();timer=setInterval(refresh,5000);});
$('close').addEventListener('click',close);window.addEventListener('pagehide',close);document.addEventListener('visibilitychange',()=>{if(document.hidden)close();});
$('issue').addEventListener('submit',async e=>{e.preventDefault();const s=session,g=generation;if(!s||s.role!=='owner')return;try{const r=await request('issue',{job_id:s.job,dest_lat:Number($('lat').value),dest_lon:Number($('lon').value)},s);if(g===generation){$('issued').textContent='Cleaner: '+r.cleaner_token+' | Customer: '+r.customer_token+' | Share confidentially with intended recipients only.';refresh();}}catch(e){if(g===generation)$('issued').textContent='Could not issue tracking.';}});
$('revoke').addEventListener('click',async()=>{const s=session;if(!s||s.role!=='owner')return;try{await request('revoke',{job_id:s.job},s);if(session===s){generation++;loading=false;clearInterval(timer);timer=null;session=null;$('issued').textContent='';$('owner-tools').hidden=true;clearPosition();$('status').textContent='Tracking revoked';}}catch(e){if(session===s)$('status').textContent='Revocation not confirmed';}});

async function drawMap(p){
 const seq=++mapSeq,z=14,n=2**z;if(Math.abs(p.lat)>85)return;
 const cx=(p.lon+180)/360*n*256,cy=(1-Math.asinh(Math.tan(p.lat*Math.PI/180))/Math.PI)/2*n*256,left=cx-256,top=cy-160,tasks=[];
 const centerX=Math.floor(cx/256),centerY=Math.floor(cy/256);
 for(let ty=Math.floor(top/256);ty<=Math.floor((top+319)/256);ty++)for(let tx=Math.floor(left/256);tx<=Math.floor((left+511)/256);tx++){
   if(ty<0||ty>=n)continue;
   tasks.push((async()=>{const r=await fetch('/tracking-map/'+z+'/'+((tx+n)%n)+'/'+ty+'.png',{cache:'no-store',signal:AbortSignal.timeout(4000)});const attribution=r.headers.get('X-Map-Attribution');if(!r.ok||!attribution)throw Error('Map unavailable');return {bitmap:await createImageBitmap(await r.blob()),x:tx*256-left,y:ty*256-top,attribution,center:tx===centerX&&ty===centerY};})());
 }
 const results=await Promise.allSettled(tasks);
 const available=results.filter(r=>r.status==='fulfilled');const central=available.find(r=>r.value.center);
 if(seq===mapSeq&&session&&central){
  const c=$('map'),ctx=c.getContext('2d');ctx.fillStyle='#dce2e7';ctx.fillRect(0,0,512,320);for(const r of available)ctx.drawImage(r.value.bitmap,r.value.x,r.value.y,256,256);
  const metersPerPixel=40075016.686*Math.cos(p.lat*Math.PI/180)/(n*256);const radius=Math.min(150,Math.max(2,p.accuracy_m/metersPerPixel));ctx.fillStyle='rgba(23,99,72,.15)';ctx.beginPath();ctx.arc(256,160,radius,0,Math.PI*2);ctx.fill();
  ctx.fillStyle='#176348';ctx.strokeStyle='white';ctx.lineWidth=3;ctx.beginPath();ctx.arc(256,160,8,0,Math.PI*2);ctx.fill();ctx.stroke();c.hidden=false;
  $('map-note').textContent=central.value.attribution+' · '+(available.length<results.length?'Partial road coverage. ':'')+'Road geometry and GPS marker only; no street labels or route overlay.';
 }
 for(const r of results)if(r.status==='fulfilled')r.value.bitmap.close();
}
