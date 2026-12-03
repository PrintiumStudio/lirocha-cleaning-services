import test from 'node:test';
import assert from 'node:assert/strict';
import {CONFIG,calculate,compact,layout,exterior,ROOM_TYPES} from '../src/estimator/model.ts';
import {houseParts} from '../src/estimator/furniture.ts';
import {snapshot,formService,summary,withSummary,estimatePayload,estimateNotes,verifiedSummary,verifiedAcknowledgement} from '../src/estimator/quote.ts';
import {requestQuote,estimateIntegrationEnabled} from '../src/logic.ts';
import vectors from './estimator-vectors.json' with {type:'json'};
test('exact normative catalogue and prices',()=>{
 assert.deepEqual(CONFIG.ROOMS.map(r=>[r.type,r.label,r.color,r.minM]),[
 ['bedroom','Bedroom','#8FB7F0',25],['bath','Bathroom','#7FD7C4',40],['kitchen','Kitchen','#F3C969',45],['living','Living','#A6D97A',30],['dining','Dining','#C9A6E8',20],['office','Office','#9AA7B8',20],['laundry','Laundry','#7FC0E8',15],['hall','Hall','#D7B89A',10]]);
 assert.equal(CONFIG.RATE_PER_MIN,.8);assert.equal(CONFIG.MIN_PRICE,120);assert.deepEqual(CONFIG.SIZE_MULT,{S:.75,M:1,L:1.4});assert.equal(CONFIG.HEAVY_MULT,1.5);
 assert.deepEqual(CONFIG.SERVICE_MULT,{residential:1,deep:1.5,move:1.8,commercial:1.2});assert.deepEqual(CONFIG.FREQ_MULT,{onetime:1,monthly:.95,biweekly:.9,weekly:.85});
 assert.deepEqual(CONFIG.CITIES,['Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem','Other']);
});
for(const vector of vectors)test('canonical vector: '+vector.name,()=>{
 const actual=calculate(vector.input);for(const [key,value] of Object.entries(vector.expected))assert.equal(actual[key],value,key);
});
const all=ROOM_TYPES.map((type,position)=>({id:position+1,type,size:'M',heavy:false,position}));
const input={rooms:all,service:'residential',frequency:'onetime',city:'Manchester'};
test('canonical original totals independent controls',()=>{
 assert.equal(calculate(input).price,164);
 const mock=vectors.find(v=>v.name==='original mockup').input;assert.equal(calculate(mock).price,194);assert.equal(calculate(mock).laborMin,242);
 const deep=calculate({...input,service:'deep',frequency:'weekly'});assert.equal(deep.price,209);assert.equal(deep.time,'5h 8m');assert.equal(deep.adjustment,82);assert.equal(deep.discount,37);
 const dup=calculate({...input,rooms:[{...all[1],id:1,position:0},{...all[1],id:2,position:1}]});assert.equal(dup.groups.length,1);assert.equal(dup.groups[0].count,2);assert.equal(dup.groups[0].subtotal,64);
});
test('strict schema and cap',()=>{
 for(const x of [{...input,extra:1},{...input,city:'Boston'},{...input,service:'unknown'},{...input,frequency:'unknown'},{...input,rooms:[{...all[0],heavy:'false'}]},{...input,rooms:[{...all[0],size:'XL'}]},{...input,rooms:[{...all[0],id:0}]},{...input,rooms:[{...all[0],position:1}]},{...input,rooms:[all[0],{...all[0],position:1}]},{...input,rooms:Array.from({length:41},(_,i)=>({...all[0],id:i+1,position:i}))}])assert.throws(()=>calculate(x));
 assert.deepEqual(compact(all.slice(2)).map(r=>r.position),[0,1,2,3,4,5]);
});
test('connected grid, actual width and height changes, contour edges',()=>{
 const t=layout(all);assert.equal(t.length,8);assert.equal(t[4].z,t[0].d);assert.equal(t[1].x,t[0].w);
 const small=layout([{...all[0],size:'S'}])[0],large=layout([{...all[0],size:'L'}])[0];assert.ok(large.w*large.d>small.w*small.d&&large.height>small.height);
 const es=exterior(t);assert.equal(es.reduce((sum,e)=>sum+e.end-e.start,0),48);
 const irregular=layout(all.map((r,i)=>({...r,size:i%2?'L':'S'})));
 for(let i=0;i<irregular.length;i++)for(let j=i+1;j<irregular.length;j++){const a=irregular[i],b=irregular[j];assert.ok(a.x+a.w<=b.x+1e-8||b.x+b.w<=a.x+1e-8||a.z+a.d<=b.z+1e-8||b.z+b.d<=a.z+1e-8);}
});
test('all eight furniture recipes and one open-top exterior',()=>{
 const h=houseParts(all);const tags=h.parts.map(p=>p.tag);
 for(const tag of ['bed-frame','nightstand','lampshade','shower-tray','toilet-bowl','sink','mirror','fridge','stove','hood','counter','upper-cabinet','sofa-base','tv','coffee-table','rug','art','plant-pot','round-table','chair-seat','desk','monitor','bookshelf-back','washer','dryer','laundry-basket','shelf','console-table','coat-rack','entrance-door','window-lintel'])assert.ok(tags.includes(tag),tag);
 assert.equal(tags.filter(t=>t==='floor').length,8);assert.equal(tags.filter(t=>t==='entrance-door').length,1);assert.equal(tags.filter(t=>t==='entrance-pot').length,2);assert.ok(!tags.includes('roof'));
 assert.equal(h.parts.filter(p=>p.tag==='chair-seat'&&p.roomId===all[4].id).length,4);
 for(const t of h.tiles){for(const p of h.parts.filter(p=>p.roomId===t.room.id&&!['wall','window-sill','window-lintel','window-mullion','entrance-door'].includes(p.tag))){assert.ok(p.x-p.w/2>=t.x-1e-7&&p.x+p.w/2<=t.x+t.w+1e-7&&p.z-p.d/2>=t.z-1e-7&&p.z+p.d/2<=t.z+t.d+1e-7,p.tag);}}
});
test('existing form handoff preserves notes and blocks non-lab transport',async()=>{
 const s=snapshot(input),text=summary(s);assert.equal(formService('move'),'Move In / Move Out');assert.equal(s.estimated_price,164);
 const details=withSummary('Original notes','',text);assert.ok(details.includes('Original notes'));assert.equal(withSummary(details,text,text),details);assert.throws(()=>withSummary('x'.repeat(3001),'',text));
 const fd=new FormData();fd.set('city','Manchester');fd.set('service',formService(s.service));fd.set('details',details);
 const payload=estimatePayload(fd,s);assert.equal(payload.get('estimated_price'),'164');assert.equal(JSON.parse(payload.get('rooms')).length,8);
 assert.throws(()=>estimatePayload(fd,{...s,estimated_price:1}));
 let called=false;await assert.rejects(requestQuote(fd,async()=>{called=true;return new Response('{"success":true}');},s));assert.equal(called,false);
});

test('structured estimate notes and byte limits, exact verified acknowledgement',()=>{
 const s=snapshot(input),block=summary(s),fd=new FormData();
 fd.set('city','Manchester');fd.set('service',formService(s.service));fd.set('details','Original notes\n\n'+block);
 assert.equal(estimateNotes(fd,s),'Original notes');assert.equal(estimateIntegrationEnabled(),false);
 assert.ok(verifiedSummary(s).includes('Final price confirmed after a quick walkthrough.'));
 const limit=3000-new TextEncoder().encode(verifiedSummary(s)).length-2;
 fd.set('details','x'.repeat(limit)+'\n\n'+block);assert.equal(estimateNotes(fd,s).length,limit);
 fd.set('details','x'.repeat(limit+1)+'\n\n'+block);assert.throws(()=>estimateNotes(fd,s));
 fd.set('details','--- Verified interactive estimate ---\n\n'+block);assert.throws(()=>estimateNotes(fd,s));
 fd.set('details',block);fd.set('city','Nashua');assert.throws(()=>estimateNotes(fd,s));
 const ack={success:true,estimate_verified:true,estimate_version:s.version,estimated_price:s.estimated_price,estimated_time:s.estimated_time};
 assert.equal(verifiedAcknowledgement(ack,s),true);
 for(const bad of [null,{success:true},{...ack,estimated_price:1},{...ack,estimate_verified:'true'},{...ack,estimated_time:'0h 0m'},{...ack,estimate_version:2}])assert.equal(verifiedAcknowledgement(bad,s),false);
});
