import type {Part} from './furniture';
type Props={parts:Part[];width:number;depth:number;yaw:number};
const shade=(c:string,k:number)=>'#'+[1,3,5].map(i=>Math.round(parseInt(c.slice(i,i+2),16)*k).toString(16).padStart(2,'0')).join('');
export default function FallbackHouse({parts,width,depth,yaw}:Props){
 const a=yaw,scale=320/Math.max(5,width+depth),cx=230,cy=160;
 const project=(x:number,y:number,z:number)=>{const X=x-width/2,Z=z-depth/2;return [cx+(X*Math.cos(a)-Z*Math.sin(a))*scale,cy+(X*Math.sin(a)+Z*Math.cos(a))*scale*.62-y*scale*.78];};
 const points=(v:number[][])=>v.map(p=>project(p[0],p[1],p[2]).map(x=>x.toFixed(2)).join(',')).join(' ');
 const sorted=[...parts].sort((p,q)=>(p.x*Math.sin(a)+p.z*Math.cos(a))-(q.x*Math.sin(a)+q.z*Math.cos(a))||p.y-q.y);
 return <svg viewBox="0 0 460 320" role="img" aria-label="Isometric 2D room layout" className="lr-est-fallback" data-renderer="2d"><defs><linearGradient id="lr-est-background" x1="0" y1="0" x2="1" y2="1"><stop stopColor="#f6f8fc"/><stop offset="1" stopColor="#e2e9f4"/></linearGradient></defs><rect width="460" height="320" fill="url(#lr-est-background)"/>{sorted.map((p,i)=>{
  const l=p.x-p.w/2,r=p.x+p.w/2,n=p.z-p.d/2,s=p.z+p.d/2,b=p.y-p.h/2,t=p.y+p.h/2;
  if(p.kind==='sphere'){const q=project(p.x,p.y,p.z);return <ellipse key={i} cx={q[0]} cy={q[1]} rx={p.w*scale/2} ry={p.h*scale*.39} fill={p.color} data-part={p.tag}/>;}
  const top=[[l,t,n],[r,t,n],[r,t,s],[l,t,s]],sideX=Math.sin(a)>=0?r:l,sideZ=Math.cos(a)>=0?s:n;
  return <g key={i} data-part={p.tag}><polygon points={points([[sideX,b,n],[sideX,b,s],[sideX,t,s],[sideX,t,n]])} fill={shade(p.color,.78)}/><polygon points={points([[l,b,sideZ],[r,b,sideZ],[r,t,sideZ],[l,t,sideZ]])} fill={shade(p.color,.88)}/><polygon points={points(top)} fill={p.color} stroke={shade(p.color,.94)} strokeWidth=".35"/></g>;
 })}</svg>;
}
