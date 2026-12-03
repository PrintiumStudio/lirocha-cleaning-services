import {estimatePayload,estimateNotes,publicEstimateMessage,verifiedAcknowledgement} from './estimator/quote.ts';
import type {Snapshot} from './estimator/quote.ts';
export function wrapSlide(index:number,count:number):number {return ((index%count)+count)%count;}
export function canRotate(state:{ready:boolean;playing:boolean;hovering:boolean;focused:boolean;hidden:boolean}):boolean {
 return state.ready && state.playing && !state.hovering && !state.focused && !state.hidden;
}
export const ROTATION_MS=6000;
export const QUOTE_ENDPOINT='/send-quote.php';
export const SUCCESS='Thank you! Your quote request was sent successfully. We will contact you soon.';
export const FAILURE='Unable to send your request. Please try again or call (603) 406-3799.';
export function quotePayload(data:FormData):URLSearchParams {
 const v=(key:string)=>String(data.get(key)??'').trim();
 return new URLSearchParams({name:v('name'),phone:v('phone'),email:v('email'),city:v('city'),service:v('service'),message:v('details')});
}
// The build flag is not a secret or authorization. Restrict enabled client
// transport to the exact disposable TLS lab; backend validates independently.
export function estimateIntegrationEnabled():boolean{
 return import.meta.env?.VITE_LR_ESTIMATE_INTEGRATION==='1'&&typeof window!=='undefined'&&window.location.origin==='https://127.0.0.1:8443';
}
// Public site uses the original form contract, never the lab's structured POST.
export function publicEstimateEnabled(origin=typeof window==='undefined'?'':window.location.origin):boolean{
 return origin==='https://lirochacleaningservices.com'||origin==='https://www.lirochacleaningservices.com';
}
export const UNCONFIRMED='Unable to confirm your estimate was received. Please call (603) 406-3799 before submitting again.';
export class UnconfirmedEstimateError extends Error {}
export async function requestQuote(data:FormData,send:typeof fetch=fetch,estimate?:Snapshot):Promise<void> {
 const body=quotePayload(data),integrated=!!estimate&&estimateIntegrationEnabled(),publicEstimate=!!estimate&&publicEstimateEnabled();
 if(publicEstimate&&estimate)body.set('message',publicEstimateMessage(data,estimate));
 else if(estimate){
  const lab=typeof window!=='undefined'&&window.location.origin==='http://127.0.0.1:4173'?(window as Window&{__LR_ESTIMATE_LAB__?:typeof fetch}).__LR_ESTIMATE_LAB__:undefined;
  if(!integrated&&typeof lab!=='function')throw Error('Estimator submission is not enabled');
  for(const [k,v] of estimatePayload(data,estimate))body.set(k,v);
  body.set('message',estimateNotes(data,estimate));
  if(new TextEncoder().encode(body.toString()).length>16384)throw Error('Estimate request too large');
  if(!integrated&&lab)send=lab;
 }
 let response:Response,result:unknown;
 try{response=await send(QUOTE_ENDPOINT,{method:'POST',body,...(publicEstimate?{redirect:'error' as const}:{})});result=await response.json();}
 catch(error){if(integrated||publicEstimate)throw new UnconfirmedEstimateError(UNCONFIRMED);throw error;}
 if(publicEstimate){
  if(result&&typeof result==='object'&&'success' in result){
   if(response.ok&&result.success===true)return;
   if(result.success===false)throw Error('Quote rejected');
  }
  throw new UnconfirmedEstimateError(UNCONFIRMED);
 }
 if(integrated&&estimate){
  if(response.ok&&verifiedAcknowledgement(result,estimate))return;
  if([400,413,503].includes(response.status)&&result&&typeof result==='object'&&'success' in result&&result.success===false)throw Error('Estimate rejected');
  throw new UnconfirmedEstimateError(UNCONFIRMED);
 }
 if(!response.ok || typeof result!=='object' || result===null || !('success' in result) || !result.success) throw new Error('Send failed');
}
