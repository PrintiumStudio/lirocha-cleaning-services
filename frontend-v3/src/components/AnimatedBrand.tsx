import {useEffect,useRef,useState} from 'react';
import './AnimatedBrand.css';
const VIDEO='/assets/brand/lirocha_logo_loop_transparent.webm';
const POSTER='/assets/brand/lirocha_logo_poster.webp';
export default function AnimatedBrand(){
 const video=useRef<HTMLVideoElement>(null);
 const [enabled,setEnabled]=useState(false),[playing,setPlaying]=useState(false),[failed,setFailed]=useState(false);
 useEffect(()=>{
  const motion=window.matchMedia('(prefers-reduced-motion: reduce)');
  // Use static fallback until transparent playback is verified on other engines.
  const ua=navigator.userAgent;
  const compatible=/Chrome\//.test(ua)&&!/iPhone|iPad|iPod|CriOS/.test(ua)&&!!video.current?.canPlayType('video/webm; codecs="vp9"');
  let loaded=document.readyState==='complete';
  const update=()=>setEnabled(loaded&&compatible&&!motion.matches);
  const onLoad=()=>{loaded=true;update();};
  window.addEventListener('load',onLoad,{once:true}); motion.addEventListener('change',update);update();
  return ()=>{window.removeEventListener('load',onLoad);motion.removeEventListener('change',update);};
 },[]);
 useEffect(()=>{if(!enabled){video.current?.pause();setPlaying(false);}},[enabled]);
 const toggle=()=>{const v=video.current;if(!v)return;if(!v.paused)v.pause();else void v.play().catch(()=>setPlaying(false));};
 return <span className="lr-brand">
  <a className="lr-brand__link" href="#home" aria-label="Li Rocha Cleaning Services — Home">
   <img className="lr-brand__poster" src={POSTER} width={480} height={230} alt="Li Rocha Cleaning Services" style={{visibility:enabled&&playing?'hidden':'visible'}}/>
   <video ref={video} className="lr-brand__video" width={480} height={230} autoPlay loop muted playsInline preload="none" aria-hidden="true" tabIndex={-1} style={{visibility:enabled&&playing?'visible':'hidden'}}
    onPlaying={()=>setPlaying(true)} onPause={()=>setPlaying(false)} onError={()=>{setFailed(true);setPlaying(false);}} src={enabled&&!failed?VIDEO:undefined}/>
  </a>
  <button type="button" className="lr-brand__motion" style={{visibility:enabled&&!failed?'visible':'hidden'}} aria-label={playing?'Pause logo animation':'Play logo animation'} onClick={toggle}>{playing?'Ⅱ':'▶'}</button>
 </span>;
}
