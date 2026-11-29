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
export async function requestQuote(data:FormData,send:typeof fetch=fetch):Promise<void> {
 const response=await send(QUOTE_ENDPOINT,{method:'POST',body:quotePayload(data)});
 const result:unknown=await response.json();
 if(!response.ok || typeof result!=='object' || result===null || !('success' in result) || !result.success) throw new Error('Send failed');
}
