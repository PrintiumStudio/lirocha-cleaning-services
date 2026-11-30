import {calculate,CONFIG} from './model.ts';
import type {Input,Service} from './model.ts';
export type Snapshot=Input&{version:number;estimated_price:number;estimated_time:string};
const SERVICE_MAP:Record<Service,string>={residential:'Residential Cleaning',deep:'Deep Cleaning',move:'Move In / Move Out',commercial:'Commercial Cleaning'};
export function formService(service:Service){return SERVICE_MAP[service];}
export function snapshot(input:Input):Snapshot{
 const result=calculate(input);if(!input.rooms.length)throw Error('Add a room first');
 return {...input,rooms:input.rooms.map(r=>({...r})),version:CONFIG.version,estimated_price:result.price,estimated_time:result.time};
}
export function summary(s:Snapshot):string{
 const result=calculate({rooms:s.rooms,service:s.service,frequency:s.frequency,city:s.city});
 return ['--- Interactive estimate ---',CONFIG.SERVICE_LABEL[s.service]+' · '+CONFIG.FREQ_LABEL[s.frequency]+' · '+s.city,...result.groups.map(g=>{
 const r=g.room;return g.count+'× '+CONFIG.ROOMS.find(d=>d.type===r.type)!.label+' ('+r.size+(r.heavy?', Heavy':'')+')';
 }),'Estimated time on site: '+result.time,'Estimated price: $'+result.price,'--- End estimate ---'].join('\n');
}
export function withSummary(notes:string,old:string,next:string):string{
 // Remove only the exact previously appended block; preserve any other user text.
 const remaining=old&&notes.includes(old)?notes.replace(old,''):notes;
 const text=[remaining.trim(),next].filter(Boolean).join('\n\n');
 if(new TextEncoder().encode(text).length>3000)throw Error('Quote details exceed limit');
 return text;
}
export function estimatePayload(data:FormData,s:Snapshot):URLSearchParams{
 const expected=snapshot({rooms:s.rooms,service:s.service,frequency:s.frequency,city:s.city});
 if(s.version!==expected.version||s.estimated_price!==expected.estimated_price||s.estimated_time!==expected.estimated_time||data.get('city')!==s.city||data.get('service')!==formService(s.service))throw Error('Estimate mismatch');
 const notes=String(data.get('details')??'');if(!notes.includes(summary(s))||new TextEncoder().encode(notes).length>3000)throw Error('Estimate details mismatch');
 return new URLSearchParams({estimate_version:String(s.version),estimate_service:s.service,frequency:s.frequency,rooms:JSON.stringify(s.rooms),estimated_price:String(s.estimated_price),estimated_time:s.estimated_time});
}
