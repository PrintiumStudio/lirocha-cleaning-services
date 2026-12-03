import {useMemo,useRef,useState} from 'react';
import {CONFIG,ROOM_TYPES,calculate,compact,def} from './model';
import type {Room,RoomType,Size,Service,Frequency} from './model';
import {HouseMark,RoomIcon} from './icons';
import HouseScene from './HouseScene';
import {snapshot} from './quote';
import type {Snapshot} from './quote';
import './estimator.css';
const sizes:Size[]=['S','M','L'];
export default function Estimator({onQuote}:{onQuote:(value:Snapshot)=>void}){
 const [rooms,setRooms]=useState<Room[]>([]),[service,setService]=useState<Service>('residential'),[frequency,setFrequency]=useState<Frequency>('onetime'),[city,setCity]=useState('Manchester');
 const nextId=useRef(1);const input=useMemo(()=>({rooms,service,frequency,city}),[rooms,service,frequency,city]),result=useMemo(()=>calculate(input),[input]);
 const add=(type:RoomType)=>{setRooms(old=>old.length>=CONFIG.MAX_ROOMS?old:[...old,{id:nextId.current++,type,size:'M',heavy:false,position:old.length}]);};
 const change=(id:number,patch:Partial<Pick<Room,'size'|'heavy'>>)=>setRooms(old=>old.map(r=>r.id===id?{...r,...patch}:r));
 return <section id="estimate" className="lr-est" aria-labelledby="lr-est-title"><div className="lr-est-wrap">
  <div className="lr-est-header"><div className="lr-est-brand"><HouseMark/><span>Li Rocha Cleaning Services</span></div><h2 id="lr-est-title">Build your home in 3D</h2><p>Add the rooms you want cleaned, rotate the preview, and see an estimate as you go. We’ll confirm the final price after a walkthrough.</p></div>
  <div className="lr-est-layout">
   <div className="lr-est-main">
    <section className="lr-est-card"><h3>Step 1 — Tap to add your rooms</h3><div className="lr-est-grid">{ROOM_TYPES.map(type=>{
     const count=rooms.filter(r=>r.type===type).length;
     return <button type="button" className="lr-est-room" key={type} aria-label={'Add '+def(type).label} aria-describedby={'lr-est-count-'+type} disabled={rooms.length>=CONFIG.MAX_ROOMS} onClick={()=>add(type)}><span className="lr-est-count" aria-hidden="true">{count}</span><RoomIcon type={type}/><span>{def(type).label}</span><span id={'lr-est-count-'+type} className="lr-est-sr">{count} selected</span></button>;
    })}</div></section>
    <section className="lr-est-card"><h3>Your home in 3D</h3><HouseScene rooms={rooms}/></section>
    <section className="lr-est-card"><h3>Step 2 — Size &amp; condition of each room</h3><div className="lr-est-rows">{rooms.map((r,i)=><div className="lr-est-row" key={r.id} data-room-id={r.id}>
     <span className="lr-est-roomname"><RoomIcon type={r.type}/>{def(r.type).label}</span>
     <div role="group" aria-label={def(r.type).label+' '+(i+1)+' size'} className="lr-est-seg">{sizes.map(size=><button key={size} type="button" aria-pressed={size===r.size} onClick={()=>change(r.id,{size})}>{size}</button>)}</div>
     <button type="button" className="lr-est-heavy" aria-label={'Heavy '+def(r.type).label+' '+(i+1)} aria-pressed={r.heavy} onClick={()=>change(r.id,{heavy:!r.heavy})}>Heavy</button>
     <button type="button" className="lr-est-remove" aria-label={'Remove '+def(r.type).label+' '+(i+1)} onClick={()=>setRooms(old=>compact(old.filter(x=>x.id!==r.id)))}>×</button>
    </div>)}</div></section>
   </div>
   <div className="lr-est-side">
    <section className="lr-est-card"><h3>Step 3 — Service &amp; location</h3><div className="lr-est-selects">
     <label htmlFor="lr-est-service"><span id="lr-est-service-label">Cleaning type</span><select id="lr-est-service" aria-labelledby="lr-est-service-label" value={service} onChange={e=>setService(e.target.value as Service)}>{Object.entries(CONFIG.SERVICE_LABEL).map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label>
     <label htmlFor="lr-est-frequency"><span id="lr-est-frequency-label">Frequency</span><select id="lr-est-frequency" aria-labelledby="lr-est-frequency-label" value={frequency} onChange={e=>setFrequency(e.target.value as Frequency)}>{Object.entries(CONFIG.FREQ_LABEL).map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label>
     <label htmlFor="lr-est-city"><span id="lr-est-city-label">City</span><select id="lr-est-city" aria-labelledby="lr-est-city-label" value={city} onChange={e=>setCity(e.target.value)}>{CONFIG.CITIES.map(c=><option key={c}>{c}</option>)}</select></label>
    </div></section>
    <section className="lr-est-price"><h3>Your estimate</h3><p className="lr-est-context">{CONFIG.SERVICE_LABEL[service]} · {CONFIG.FREQ_LABEL[frequency]} · {city}</p>
     <div className="lr-est-breakdown">{result.groups.map(g=><div key={g.room.type+'|'+g.room.size+'|'+g.room.heavy}><span><RoomIcon type={g.room.type}/>{g.count>1?g.count+'× ':''}{def(g.room.type).label} ({g.room.size}{g.room.heavy?' · Heavy':''})</span><strong>${g.subtotal}</strong></div>)}
      {service!=='residential'&&<div><span>Service adjustment ({CONFIG.SERVICE_LABEL[service]})</span><strong>+${result.adjustment}</strong></div>}
      {frequency!=='onetime'&&<div className="lr-est-discount"><span>Frequency discount ({CONFIG.FREQ_LABEL[frequency]})</span><strong>−${result.discount}</strong></div>}
     </div><div className="lr-est-totals" aria-live="polite" aria-atomic="true"><p>Estimated time on site: {result.time}</p><p className="lr-est-total">Estimated price: ${result.price}</p></div>
     <button className="lr-est-request" type="button" disabled={!rooms.length} onClick={()=>onQuote(snapshot(input))}>Request this quote →</button>
     <p className="lr-est-disclaimer">Instant estimate from the rooms you choose. Final price confirmed after a quick walkthrough. A $120 minimum applies. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua &amp; Salem, NH.</p>
    </section>
   </div>
  </div>
 </div></section>;
}
