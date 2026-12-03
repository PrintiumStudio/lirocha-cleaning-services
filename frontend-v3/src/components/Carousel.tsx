import {useEffect,useRef,useState} from 'react';
import type {PointerEvent as ReactPointerEvent} from 'react';
import './CinematicCarousel.css';
import {slides} from '../content';
import {canRotate,ROTATION_MS,wrapSlide} from '../logic';
import {CarouselControl} from './ui';

export default function Carousel(){
 const [index,setIndex]=useState(0),[ready,setReady]=useState(false),[playing,setPlaying]=useState(false);
 const [hovering,setHovering]=useState(false),[focused,setFocused]=useState(false),[hidden,setHidden]=useState(false),[announcement,setAnnouncement]=useState('');
 const gesture=useRef<{id:number;x:number;y:number}|null>(null);
 useEffect(()=>{
  const motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  setPlaying(!motion.matches);setHidden(document.hidden);setReady(true);
  const change=(e:MediaQueryListEvent)=>{if(e.matches)setPlaying(false);};
  const visibility=()=>setHidden(document.hidden);
  motion.addEventListener('change',change);document.addEventListener('visibilitychange',visibility);
  return ()=>{motion.removeEventListener('change',change);document.removeEventListener('visibilitychange',visibility);};
 },[]);
 useEffect(()=>{
  if(!canRotate({ready,playing,hovering,focused,hidden}))return;
  const timer=window.setTimeout(()=>setIndex(n=>wrapSlide(n+1,slides.length)),ROTATION_MS);
  return ()=>window.clearTimeout(timer);
 },[ready,playing,hovering,focused,hidden,index]);
 const manual=(n:number)=>{
  const next=wrapSlide(n,slides.length);setPlaying(false);setIndex(next);
  setAnnouncement('Slide '+(next+1)+' of '+slides.length+': '+slides[next].title);
 };
 const startSwipe=(e:ReactPointerEvent<HTMLElement>)=>{
  if(ready&&e.isPrimary&&e.pointerType==='touch')gesture.current={id:e.pointerId,x:e.clientX,y:e.clientY};
 };
 const endSwipe=(e:ReactPointerEvent<HTMLElement>)=>{
  const start=gesture.current;if(!start||start.id!==e.pointerId)return;gesture.current=null;
  const dx=e.clientX-start.x,dy=e.clientY-start.y;
  if(Math.abs(dx)>=48&&Math.abs(dx)>Math.abs(dy)*1.5)manual(index+(dx<0?1:-1));
 };
 const cancelSwipe=(e:ReactPointerEvent<HTMLElement>)=>{if(gesture.current?.id===e.pointerId)gesture.current=null;};
 return <section className="lr-carousel lr-cinematic" aria-label="Cleaning services slideshow" aria-roledescription="carousel"
 onPointerEnter={()=>setHovering(true)} onPointerLeave={()=>setHovering(false)} onFocus={()=>setFocused(true)}
 onBlur={e=>{if(!(e.relatedTarget instanceof Node)||!e.currentTarget.contains(e.relatedTarget))setFocused(false);}}>
 {slides.map((s,i)=><figure key={s.src} className="lr-carousel__slide" role="group" aria-roledescription="slide" aria-label={(i+1)+' of '+slides.length} hidden={i!==index} onPointerDown={startSwipe} onPointerUp={endSwipe} onPointerCancel={cancelSwipe}>
  <img src={s.src} width={1200} height={500} alt={s.alt} fetchPriority={i===0?'high':'auto'} decoding="async"/>
  <figcaption className="lr-carousel__caption"><strong>{s.title}</strong><small>Illustrative photo</small></figcaption>
 </figure>)}
 <div className="lr-carousel__controls" hidden={!ready} onKeyDown={e=>{if(e.altKey||e.ctrlKey||e.metaKey||e.shiftKey)return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();manual(index+(e.key==='ArrowRight'?1:-1));}}}>
  <CarouselControl type="button" data-lr-rotate onClick={()=>setPlaying(p=>!p)}>{playing?'Pause slideshow':'Play slideshow'}</CarouselControl>
  <CarouselControl type="button" data-lr-prev aria-label="Previous slide" onClick={()=>manual(index-1)}>‹</CarouselControl>
  {slides.map((s,i)=><CarouselControl type="button" key={s.src} data-lr-goto={i} aria-label={s.label} aria-pressed={i===index} onClick={()=>manual(i)}>{i+1}</CarouselControl>)}
  <CarouselControl type="button" data-lr-next aria-label="Next slide" onClick={()=>manual(index+1)}>›</CarouselControl>
 </div><p className="lr-carousel__sr" aria-live="polite" aria-atomic="true">{announcement}</p></section>;
}
