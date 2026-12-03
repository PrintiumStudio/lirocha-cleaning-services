import {useEffect,useId,useRef,useState} from 'react';
import {flushSync} from 'react-dom';
import {Cta} from './ui';
import AnimatedBrand from './AnimatedBrand';
import './Navbar.css';
const links=[['services','Services'],['about','About'],['areas','Service Areas']] as const;
export default function Header(){
 const [expanded,setExpanded]=useState(false),[scrolled,setScrolled]=useState(false),[current,setCurrent]=useState<string|null>(null);
 const menuId=useId(),toggle=useRef<HTMLButtonElement>(null),header=useRef<HTMLElement>(null);
 useEffect(()=>{const mq=window.matchMedia('(min-width: 64rem)');const reset=()=>{if(mq.matches)setExpanded(false);};mq.addEventListener('change',reset);return()=>mq.removeEventListener('change',reset);},[]);
 useEffect(()=>{
  const update=()=>{
   setScrolled(window.scrollY>24);
   const sections=Array.from(document.querySelectorAll<HTMLElement>('main > section[id]'));
   const headerBottom=header.current?.getBoundingClientRect().bottom??0;
   const line=Math.max(headerBottom+12,window.innerHeight*.4);
   let best:string|null=null;
   for(const section of sections){const rect=section.getBoundingClientRect();if(rect.top<=line&&rect.bottom>line)best=section.id;}
   if(window.innerHeight+window.scrollY>=document.documentElement.scrollHeight-2&&sections.length)best=sections[sections.length-1].id;
   setCurrent(best);
  };
  window.addEventListener('scroll',update,{passive:true});window.addEventListener('resize',update);update();
  return()=>{window.removeEventListener('scroll',update);window.removeEventListener('resize',update);};
 },[]);
 useEffect(()=>{
  const el=header.current;if(!el)return;
  const root=document.documentElement;
  const measure=()=>{if(!expanded)root.style.setProperty('--lr-header-offset',Math.ceil(el.getBoundingClientRect().height+12)+'px');};
  measure();const observer=new ResizeObserver(measure);observer.observe(el);
  return()=>observer.disconnect();
 },[expanded]);
 useEffect(()=>()=>{document.documentElement.style.removeProperty('--lr-header-offset');},[]);
 const closeBeforeNavigation=()=>{if(expanded)flushSync(()=>setExpanded(false));};
 return <header ref={header} className="lr-navbar" data-scrolled={scrolled}><nav aria-label="Main navigation" className="lr-navbar__inner" onKeyDown={e=>{if(e.key==='Escape'&&expanded){e.preventDefault();setExpanded(false);toggle.current?.focus();}}}>
 <AnimatedBrand/>
 <button ref={toggle} className="lr-navbar__toggle" type="button" aria-label={expanded?'Close menu':'Menu'} aria-expanded={expanded} aria-controls={menuId} onClick={()=>setExpanded(v=>!v)}><span aria-hidden="true">{expanded?'✕':'Menu'}</span></button>
 <div id={menuId} className="lr-navbar__links" data-expanded={expanded}>
 {links.map(([id,label])=><a key={id} href={'#'+id} aria-current={current===id?'true':undefined} onClick={closeBeforeNavigation}>{label}</a>)}
 </div>
 <Cta className="btn lr-navbar__quote" href="#quote" onClick={closeBeforeNavigation}>Free Quote</Cta>
 </nav></header>;
}
