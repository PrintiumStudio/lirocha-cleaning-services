import {useEffect,useRef,useState} from 'react';
import type {FormEvent} from 'react';
import {cities,services} from '../content';
import {requestQuote,SUCCESS,FAILURE} from '../logic';
import {Submit} from './ui';

export default function QuoteForm(){
 const [ready,setReady]=useState(false),[busy,setBusy]=useState(false),[status,setStatus]=useState(''),[failed,setFailed]=useState(false);
 const lock=useRef(false);
 useEffect(()=>setReady(true),[]);
 async function submit(e:FormEvent<HTMLFormElement>){
  e.preventDefault();if(!ready||lock.current)return;
  const form=e.currentTarget;lock.current=true;setBusy(true);setStatus('');
  try{await requestQuote(new FormData(form));setFailed(false);setStatus(SUCCESS);form.reset();}
  catch{setFailed(true);setStatus(FAILURE);}
  finally{lock.current=false;setBusy(false);}
 }
 return <section id="quote" className="quote"><div className="wrap"><div><p className="eyebrow" style={{color:'#a9efae'}}>Get in touch</p><h2>Ready for a fresh start?</h2><p>Tell us what you need and request your free quote.</p><h3><a href="tel:+16034063799">(603) 406-3799</a></h3><p>Call us directly or request your free quote online.</p></div>
 <form id="request" method="post" action="/send-quote.php" onSubmit={submit}>
 <label htmlFor="name">Full name</label><input id="name" name="name" autoComplete="name" required/>
 <label htmlFor="phone">Phone number</label><input id="phone" name="phone" type="tel" autoComplete="tel" required/>
 <label htmlFor="email">Email address</label><input id="email" name="email" type="email" autoComplete="email" required/>
 <label htmlFor="city">City</label><select id="city" name="city" required defaultValue=""><option value="">Select your city</option>{[...cities,'Other'].map(c=><option key={c}>{c}</option>)}</select>
 <label htmlFor="service">Cleaning service</label><select id="service" name="service">{services.map(s=><option key={s.title}>{s.title}</option>)}</select>
 <label htmlFor="details">Tell us about your space</label><textarea id="details" name="details"/>
 <Submit className="btn" type="submit" disabled={!ready||busy}>{busy?'Sending...':'Request Free Quote'}</Submit>
 <noscript>Please enable JavaScript to request a quote online or call (603) 406-3799.</noscript>
 <small>Submit your request and our team will contact you soon.</small><p id="quote-status" role="status" aria-live="polite" style={{fontWeight:600,marginTop:15,color:failed?'#b91c1c':'#087c16'}}>{status}</p></form></div></section>;
}
