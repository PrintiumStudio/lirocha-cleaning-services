import {estimatePayload} from './estimator/quote.ts';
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
export async function requestQuote(data:FormData,send:typeof fetch=fetch,estimate?:Snapshot):Promise<void> {
 const body=quotePayload(data);
 if(estimate){
  // 7A: no real endpoint integration. Only an explicitly injected mock on the
  // isolated Playwright loopback origin can accept the structured estimate.
  const lab=typeof window!=='undefined'&&window.location.origin==='http://127.0.0.1:4173'?(window as Window&{__LR_ESTIMATE_LAB__?:typeof fetch}).__LR_ESTIMATE_LAB__:undefined;
  if(typeof lab!=='function')throw Error('Estimator submission is not enabled');
  for(const [k,v] of estimatePayload(data,estimate))body.set(k,v);
  send=lab;
 }
 const response=await send(QUOTE_ENDPOINT,{method:'POST',body});
 const result:unknown=await response.json();
 if(!response.ok || typeof result!=='object' || result===null || !('success' in result) || !result.success) throw new Error('Send failed');
}
