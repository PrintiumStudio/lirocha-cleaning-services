import {useEffect,useRef,useState} from 'react';
import type {FormEvent} from 'react';
import {cities,services} from '../content';
import {requestQuote,SUCCESS,FAILURE,estimateIntegrationEnabled,publicEstimateEnabled,UnconfirmedEstimateError,UNCONFIRMED} from '../logic';
import {formService,summary,withSummary,PublicEstimateDetailsError} from '../estimator/quote';
import type {Snapshot} from '../estimator/quote';
import {Submit} from './ui';

export default function QuoteForm({estimate=null,onEstimateCleared}:{estimate?:Snapshot|null;onEstimateCleared?:()=>void}={}){
 const [ready,setReady]=useState(false),[busy,setBusy]=useState(false),[status,setStatus]=useState(''),[failed,setFailed]=useState(false);
 const lock=useRef(false),formRef=useRef<HTMLFormElement>(null),oldSummary=useRef(''),applied=useRef<Snapshot|null>(null);
 useEffect(()=>setReady(true),[]);
 useEffect(()=>{
  if(!estimate||!formRef.current)return;
  const form=formRef.current,details=form.elements.namedItem('details') as HTMLTextAreaElement;
  try{
   const next=summary(estimate),text=withSummary(details.value,oldSummary.current,next);
   (form.elements.namedItem('city') as HTMLSelectElement).value=estimate.city;
   (form.elements.namedItem('service') as HTMLSelectElement).value=formService(estimate.service);
   details.value=text;oldSummary.current=next;applied.current=estimate;setStatus('');setFailed(false);
   form.scrollIntoView({block:'start'});const name=form.elements.namedItem('name') as HTMLInputElement;(name.value?details:name).focus({preventScroll:true});
  }catch{applied.current=null;setFailed(true);setStatus('Estimate details exceed the allowed length. Shorten your notes and request the estimate again.');details.focus();}
 },[estimate]);
 async function submit(e:FormEvent<HTMLFormElement>){
  e.preventDefault();if(!ready||lock.current)return;
  const form=e.currentTarget;lock.current=true;setBusy(true);setStatus('');
  try{if(estimate&&applied.current!==estimate)throw Error('Estimate prefill not ready');await requestQuote(new FormData(form),undefined,estimate??undefined);setFailed(false);setStatus(estimate&&!estimateIntegrationEnabled()&&!publicEstimateEnabled()?'Estimate test request accepted.':SUCCESS);form.reset();if(estimate){oldSummary.current='';applied.current=null;onEstimateCleared?.();}}
  catch(error){setFailed(true);setStatus(error instanceof PublicEstimateDetailsError?error.message:error instanceof UnconfirmedEstimateError?UNCONFIRMED:FAILURE);}
  finally{lock.current=false;setBusy(false);}
 }
 return <section id="quote" className="quote"><div className="wrap"><div><p className="eyebrow" style={{color:'#a9efae'}}>Get in touch</p><h2>Ready for a fresh start?</h2><p>Tell us what you need and request your free quote.</p><h3><a href="tel:+16034063799">(603) 406-3799</a></h3><p>Call us directly or request your free quote online.</p></div>
 <form ref={formRef} id="request" method="post" action="/send-quote.php" onSubmit={submit}>
 <label htmlFor="name">Full name</label><input id="name" name="name" autoComplete="name" required/>
 <label htmlFor="phone">Phone number</label><input id="phone" name="phone" type="tel" autoComplete="tel" required/>
 <label htmlFor="email">Email address</label><input id="email" name="email" type="email" autoComplete="email" required/>
 <label htmlFor="city">City</label><select id="city" name="city" required defaultValue=""><option value="">Select your city</option>{[...cities,'Other'].map(c=><option key={c}>{c}</option>)}</select>
 <label htmlFor="service">Cleaning service</label><select id="service" name="service">{services.map(s=><option key={s.title}>{s.title}</option>)}</select>
 <label htmlFor="details">Tell us about your space</label><textarea id="details" name="details"/>
 <Submit className="btn" type="submit" disabled={!ready||busy}>{busy?'Sending...':'Request Free Quote'}</Submit>
 <noscript>Please enable JavaScript to request a quote online or call (603) 406-3799.</noscript>
 {estimate&&<p><small>Your room summary is for reference only. We’ll confirm the final price after a walkthrough.</small></p>}
 <small>Submit your request and our team will contact you soon.</small><p id="quote-status" role="status" aria-live="polite" style={{fontWeight:600,marginTop:15,color:failed?'#b91c1c':'#087c16'}}>{status}</p></form></div></section>;
}
