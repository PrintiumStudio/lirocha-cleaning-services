import {calculate,CONFIG} from './model.ts';
import type {Input,Service} from './model.ts';
export type Snapshot=Input&{version:number;estimated_price:number;estimated_time:string};
const DISCLAIMER='Instant estimate from the rooms you choose. Final price confirmed after a quick walkthrough. A $120 minimum applies. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua & Salem, NH.';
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
 return new URLSearchParams({estimate_version:String(s.version),estimate_service:s.service,frequency:s.frequency,rooms:JSON.stringify(s.rooms.map(({id,type,size,heavy,position})=>({id,type,size,heavy,position}))),estimated_price:String(s.estimated_price),estimated_time:s.estimated_time});
}

export function verifiedSummary(s:Snapshot):string{
 return summary(s).replace('--- Interactive estimate ---','--- Verified interactive estimate ---').replace('--- End estimate ---',DISCLAIMER+'\n--- End estimate ---');
}
export function estimateNotes(data:FormData,s:Snapshot):string{
 // Validate the current snapshot and exact prefilled block before extracting.
 estimatePayload(data,s);
 const details=String(data.get('details')??''),block=summary(s);
 const notes=details.replace(block,'').trim();
 if(/---\s*(?:Verified\s+)?Interactive estimate\s*---|---\s*End estimate\s*---/i.test(notes))throw Error('Ambiguous estimate details');
 const message=[notes,verifiedSummary(s)].filter(Boolean).join('\n\n');
 if(new TextEncoder().encode(message).length>3000)throw Error('Estimate details exceed limit');
 return notes;
}
export function verifiedAcknowledgement(result:unknown,s:Snapshot):boolean{
 if(!result||typeof result!=='object')return false;
 const r=result as Record<string,unknown>;
 return r.success===true&&r.estimate_verified===true&&r.estimate_version===s.version&&r.estimated_price===s.estimated_price&&r.estimated_time===s.estimated_time;
}

export class PublicEstimateDetailsError extends Error {}

export function publicEstimateMessage(data:FormData,s:Snapshot):string{
 try{
  const notes=estimateNotes(data,s);
  const unverified=summary(s).replace('--- End estimate ---',
   'Planning reference only. Not verified by the quote service. Final price confirmed after a walkthrough.\n--- End estimate ---');
  return withSummary(notes,'',unverified);
 }catch{
  throw new PublicEstimateDetailsError('Check the estimate details, city, and service. Shorten any long notes, then select Request this quote again.');
 }
}
