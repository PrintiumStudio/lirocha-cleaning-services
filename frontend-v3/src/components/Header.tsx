import {useEffect,useId,useRef,useState} from 'react';
import {Cta} from './ui';
import AnimatedBrand from './AnimatedBrand';
import {tokens} from '../design-system/tokens';
import './Navbar.css';
export default function Header(){
 const [expanded,setExpanded]=useState(false),menuId=useId(),toggle=useRef<HTMLButtonElement>(null),nav=useRef<HTMLElement>(null);
 useEffect(()=>{const mq=window.matchMedia('(min-width: 64rem)');const reset=()=>{if(mq.matches)setExpanded(false);};mq.addEventListener('change',reset);return()=>mq.removeEventListener('change',reset);},[]);
 return <header className="lr-navbar" style={{color:tokens.color.ink}}><nav ref={nav} aria-label="Main navigation" className="lr-navbar__inner" onKeyDown={e=>{if(e.key==='Escape'&&expanded){e.preventDefault();setExpanded(false);toggle.current?.focus();}}}>
 <AnimatedBrand/>
 <button ref={toggle} className="lr-navbar__toggle" type="button" aria-expanded={expanded} aria-controls={menuId} onClick={()=>setExpanded(v=>!v)}>{expanded?'Close menu':'Menu'}</button>
 <div id={menuId} className="lr-navbar__links" data-expanded={expanded}>
 <a href="#services" onClick={()=>setExpanded(false)}>Services</a><a href="#about" onClick={()=>setExpanded(false)}>About</a><a href="#areas" onClick={()=>setExpanded(false)}>Service Areas</a>
 </div>
 <Cta className="btn lr-navbar__quote" href="#quote" onClick={()=>setExpanded(false)}>Free Quote</Cta>
 </nav></header>;
}
