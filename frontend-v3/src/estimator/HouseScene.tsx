import {useEffect,useMemo,useRef,useState} from 'react';
import type {KeyboardEvent,PointerEvent} from 'react';
import {houseParts} from './furniture';
import {loadRuntime} from './runtime-types';
import type {Runtime,Render,Object3D,Camera,Mesh} from './runtime-types';
import type {Room} from './model';
import FallbackHouse from './FallbackHouse';
type SceneState={rt:Runtime;renderer:Render;scene:Object3D;camera:Camera;root:Object3D;meshes:Mesh[];light:InstanceType<Runtime['DirectionalLight']>;growing:Map<Object3D,number>;seen:Set<number>};
const initialYaw=Math.PI/4;
export default function HouseScene({rooms}:{rooms:Room[]}){
 const house=useMemo(()=>houseParts(rooms),[rooms]);
 const wrapper=useRef<HTMLDivElement>(null),canvas=useRef<HTMLCanvasElement>(null),state=useRef<SceneState|null>(null);
 const [near,setNear]=useState(false),[renderer,setRenderer]=useState<'2d'|'webgl'>('2d'),[fallbackYaw,setFallbackYaw]=useState(initialYaw);
 const [paused,setPaused]=useState(false);
 const visible=useRef(false),yaw=useRef(initialYaw),last=useRef(0),drag=useRef<{id:number;x:number;y:number;horizontal:boolean}|null>(null);
 const reduced=useRef(false),focused=useRef(false),pauseRef=useRef(false),frame=useRef(0),size=useRef({w:1,h:1});
 const current=useRef(house);current.current=house;
 const repaint=useRef<()=>void>(()=>{});
 const disposeMeshes=(s:SceneState)=>{for(const m of s.meshes){m.geometry.dispose();m.material.dispose();}s.meshes=[];for(const child of [...s.root.children])s.root.remove(child);s.growing.clear();};
 const rebuild=(s:SceneState)=>{
  const h=current.current;disposeMeshes(s);
  const groups=new Map<number,Object3D>();
  for(const part of h.parts){
   const geo=part.kind==='box'?new s.rt.BoxGeometry(part.w,part.h,part.d):part.kind==='cylinder'?new s.rt.CylinderGeometry(.5,.5,1,16):new s.rt.SphereGeometry(.5,12,8);
   const mat=new s.rt.MeshStandardMaterial({color:part.color,roughness:.88,metalness:0});
   const mesh=new s.rt.Mesh(geo,mat);if(part.kind!=='box')mesh.scale.set(part.w,part.h,part.d);
   mesh.position.set(part.x-h.width/2,part.y,part.z-h.depth/2);mesh.castShadow=part.tag!=='floor';mesh.receiveShadow=true;s.meshes.push(mesh);
   if(part.roomId!==undefined){
    let g=groups.get(part.roomId);if(!g){g=new s.rt.Group();groups.set(part.roomId,g);s.root.add(g);
     if(!reduced.current&&!s.seen.has(part.roomId)){g.scale.set(1,.025,1);s.growing.set(g,performance.now());}}
    g.add(mesh);
   }else s.root.add(mesh);
  }
  s.seen=new Set(h.tiles.map(t=>t.room.id));const radius=Math.hypot(h.width,h.depth)/2+2;
  Object.assign(s.light.shadow.camera,{left:-radius,right:radius,top:radius,bottom:-radius,far:radius*6,near:.1});
  (s.light.shadow.camera as unknown as {updateProjectionMatrix?:()=>void}).updateProjectionMatrix?.();
  s.light.position.set(-radius*1.4,radius*2.6,radius*1.3);
  repaint.current();
 };
 useEffect(()=>{
  const el=wrapper.current;if(!el)return;
  if(!('IntersectionObserver'in window)){visible.current=true;setNear(true);return;}
  const observer=new IntersectionObserver(entries=>{for(const e of entries){visible.current=e.isIntersecting;if(e.isIntersecting)setNear(true);}}, {rootMargin:'180px'});
  observer.observe(el);return()=>observer.disconnect();
 },[]);
 useEffect(()=>{
  const media=window.matchMedia('(prefers-reduced-motion: reduce)');
  const sync=()=>{
   reduced.current=media.matches;
   if(media.matches&&state.current){
    for(const g of state.current.growing.keys())g.scale.set(1,1,1);
    state.current.growing.clear();repaint.current();
   }
  };sync();media.addEventListener('change',sync);
  return()=>media.removeEventListener('change',sync);
 },[]);
 useEffect(()=>{
  if(!near||!rooms.length||!canvas.current||!wrapper.current)return;
  let cancelled=false,ro:ResizeObserver|undefined,local:SceneState|undefined;
  const el=canvas.current,host=wrapper.current;
  function cleanup(){cancelAnimationFrame(frame.current);ro?.disconnect();if(local){disposeMeshes(local);local.light.shadow&&((local.light.shadow as unknown as {map?:{dispose:()=>void}}).map?.dispose());local.renderer.dispose();local=undefined;}state.current=null;repaint.current=()=>{};}
  const lost=(event:Event)=>{event.preventDefault();cancelled=true;cleanup();setRenderer('2d');};
  el.addEventListener('webglcontextlost',lost);
  async function init(){
   try{
    const rt=await loadRuntime();if(cancelled)return;
    // Context attributes are fixed by the FIRST getContext call. The reviewed
    // r187 helper obtains this same context; renderer options alone cannot
    // change its drawing-buffer preservation setting.
    const gl=el.getContext('webgl2',{antialias:true,alpha:true,preserveDrawingBuffer:true});
    if(!gl||gl.isContextLost())return;
    const r=rt.createRenderer(el,{antialias:true,alpha:true,preserveDrawingBuffer:true});if(!r)return;
    const scene=new rt.Scene(),root=new rt.Group(),camera=new rt.OrthographicCamera(-5,5,5,-5,.1,300);
    scene.add(root,new rt.AmbientLight('#fff8eb',1.65));
    const light=new rt.DirectionalLight('#ffffff',2.1);light.castShadow=true;light.shadow.mapSize.width=1024;light.shadow.mapSize.height=1024;light.shadow.bias=-.0001;light.shadow.normalBias=.02;scene.add(light);
    r.setPixelRatio(Math.min(window.devicePixelRatio||1,1.7));r.setClearColor('#EEF2F8',1);r.shadowMap.enabled=true;r.shadowMap.type=rt.PCFSoftShadowMap;
    local={rt,renderer:r,scene,root,camera,meshes:[],light,growing:new Map(),seen:new Set()};state.current=local;
    function draw(){
     if(!local||cancelled)return;
     const h=current.current,aspect=size.current.w/Math.max(1,size.current.h),radius=Math.hypot(h.width,h.depth)/2+1.8;
     const v=radius*1.04*Math.max(1,1/aspect);
     camera.left=-v*aspect;camera.right=v*aspect;camera.top=v;camera.bottom=-v;
     camera.position.set(0,radius*2.45,radius*1.7);camera.lookAt(0,.2,0);camera.updateProjectionMatrix();
     root.rotation.y=yaw.current;local.renderer.render(scene,camera);
    }
    repaint.current=draw;
    const resize=()=>{const rect=host.getBoundingClientRect();size.current={w:Math.max(1,Math.floor(rect.width)),h:Math.max(1,Math.floor(rect.height))};r.setSize(size.current.w,size.current.h,false);draw();};
    ro=new ResizeObserver(resize);ro.observe(host);resize();rebuild(local);setRenderer('webgl');
    let previous=0;
    const loop=(now:number)=>{if(cancelled||!local)return;const dt=previous?Math.min(.05,(now-previous)/1000):0;previous=now;
     if(visible.current&&!document.hidden){
      // Keep keyboard focus protection, but derive focus from the actual DOM
      // as well so a completed pointer interaction cannot leave stale focus.
      const hasFocus=focused.current&&host.contains(document.activeElement);
      const moving=!reduced.current&&!pauseRef.current&&!drag.current&&!hasFocus&&now-last.current>=3500;
      if(moving)yaw.current=(yaw.current+dt*.14)%(Math.PI*2);
      let growing=false;for(const [g,start] of local.growing){const t=reduced.current?1:Math.min(1,(now-start)/380);g.scale.set(1,.025+.975*(1-(1-t)**3),1);if(t===1)local.growing.delete(g);growing=true;}
      if(moving||growing)draw();
     }
     frame.current=requestAnimationFrame(loop);
    };frame.current=requestAnimationFrame(loop);
   }catch{cleanup();if(!cancelled)setRenderer('2d');}
  }
  void init();return()=>{cancelled=true;el.removeEventListener('webglcontextlost',lost);cleanup();};
 // One renderer per nonempty model. Geometry changes are rebuilt in the next effect.
 // eslint-disable-next-line react-hooks/exhaustive-deps
 },[near,rooms.length>0]);
 useEffect(()=>{if(state.current)rebuild(state.current);if(!rooms.length)setRenderer('2d');},[house]);
 const turn=(amount:number)=>{yaw.current+=amount;last.current=performance.now();setFallbackYaw(yaw.current);repaint.current();};
 const down=(e:PointerEvent<HTMLDivElement>)=>{if(!e.isPrimary||e.button!==0)return;drag.current={id:e.pointerId,x:e.clientX,y:e.clientY,horizontal:false};last.current=performance.now();};
 const move=(e:PointerEvent<HTMLDivElement>)=>{const d=drag.current;if(!d||d.id!==e.pointerId)return;
  const dx=e.clientX-d.x,dy=e.clientY-d.y;
  if(!d.horizontal){if(Math.abs(dy)>8&&Math.abs(dy)>Math.abs(dx)){drag.current=null;return;}if(Math.abs(dx)<5)return;d.horizontal=true;try{e.currentTarget.setPointerCapture?.(e.pointerId);}catch{/* synthetic or ended pointer */}}
  turn(dx*.009);d.x=e.clientX;d.y=e.clientY;
 };
 const end=(e:PointerEvent<HTMLDivElement>)=>{if(drag.current?.id===e.pointerId){drag.current=null;last.current=performance.now();}};
 const toggle=()=>{pauseRef.current=!pauseRef.current;setPaused(pauseRef.current);last.current=performance.now();};
 const keyboard=(e:KeyboardEvent<HTMLDivElement>)=>{if(e.target!==e.currentTarget)return;if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();turn(e.key==='ArrowLeft'?-.16:.16);}else if(e.key===' '){e.preventDefault();toggle();}};
 return <><div ref={wrapper} className="lr-est-scene" tabIndex={0} role="region" aria-label="House model. Left and right arrows rotate; space pauses or resumes automatic rotation." onKeyDown={keyboard} onFocus={()=>{focused.current=true;}} onBlur={()=>{focused.current=false;last.current=performance.now();}} onPointerDown={down} onPointerMove={move} onPointerUp={end} onPointerCancel={end} onPointerLeave={e=>{if(!drag.current?.horizontal)end(e);}} onLostPointerCapture={end} data-room-count={rooms.length} data-renderer={rooms.length?renderer:'empty'}>
 <canvas ref={canvas} className={rooms.length&&renderer==='webgl'?'lr-est-canvas':'lr-est-canvas lr-est-hidden'} aria-hidden="true"/>
 {rooms.length>0&&renderer==='2d'&&<FallbackHouse parts={house.parts} width={house.width} depth={house.depth} yaw={fallbackYaw}/>}
 {!rooms.length&&<div className="lr-est-empty">Tap a room above to start building</div>}
 <span className="lr-est-seal">Open-top 3D · no roof</span><span className="lr-est-hint">drag to spin</span>
 {rooms.length>0&&renderer==='webgl'&&<button type="button" className="lr-est-pause" aria-label={paused?'Resume automatic rotation':'Pause automatic rotation'} aria-pressed={paused} onClick={toggle}>{paused?'▶':'Ⅱ'}</button>}
 </div><span className="lr-est-sr" role="status">{rooms.length} rooms in {renderer==='webgl'?'3D':'2D'} layout.</span></>;
}
