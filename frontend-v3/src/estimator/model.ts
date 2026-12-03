import config from './config.json' with {type:'json'};
// Authoritative CONFIG: exact original TXT constants, shared with PHP in the isolated lab.
// Integer scales: minutes × 10,000, then service × 100; round only for presentation.
export const CONFIG=config;
export type RoomType='bedroom'|'bath'|'kitchen'|'living'|'dining'|'office'|'laundry'|'hall';
export type Size='S'|'M'|'L';
export type Service=keyof typeof CONFIG.SERVICE_MULT;
export type Frequency=keyof typeof CONFIG.FREQ_MULT;
export type Room={id:number;type:RoomType;size:Size;heavy:boolean;position:number};
export type Input={rooms:Room[];service:Service;frequency:Frequency;city:string};
export type Tile={room:Room;x:number;z:number;w:number;d:number;height:number};
export type Edge={axis:'x'|'z';fixed:number;start:number;end:number;outward:-1|1;tile:Tile};
export const ROOM_TYPES=CONFIG.ROOMS.map(r=>r.type as RoomType);
export const def=(type:RoomType)=>{const r=CONFIG.ROOMS.find(r=>r.type===type);if(!r)throw Error('Unknown room');return r;};
export const keys=(o:object)=>Object.keys(o);
const own=(o:object,k:unknown)=>typeof k==='string'&&Object.hasOwn(o,k);
export function compact(rooms:Room[]):Room[]{return rooms.map((r,position)=>({...r,position}));}
export function validate(input:unknown):asserts input is Input{
 if(!input||typeof input!=='object'||Array.isArray(input))throw Error('Invalid estimate');
 const a=input as Record<string,unknown>;
 if(Object.keys(a).sort().join(',')!=='city,frequency,rooms,service'||!own(CONFIG.SERVICE_MULT,a.service)||!own(CONFIG.FREQ_MULT,a.frequency)||typeof a.city!=='string'||!CONFIG.CITIES.includes(a.city)||!Array.isArray(a.rooms)||a.rooms.length>CONFIG.MAX_ROOMS)throw Error('Invalid estimate');
 const ids=new Set<number>();
 for(let i=0;i<a.rooms.length;i++){
  const r=a.rooms[i];if(!r||typeof r!=='object'||Array.isArray(r)||Object.keys(r).sort().join(',')!=='heavy,id,position,size,type'||!Number.isSafeInteger(r.id)||r.id<=0||r.id>2147483647||ids.has(r.id)||!ROOM_TYPES.includes(r.type)||!own(CONFIG.SIZE_MULT,r.size)||typeof r.heavy!=='boolean'||r.position!==i)throw Error('Invalid room');
  ids.add(r.id);
 }
}
const pct=(x:number)=>Math.round(x*100);
const moneyRate=pct(CONFIG.RATE_PER_MIN);
export function calculate(input:Input){
 validate(input);
 const groups=new Map<string,{room:Room;count:number;units:number}>();
 let base=0;
 for(const room of input.rooms){
  const units=def(room.type).minM*pct(CONFIG.SIZE_MULT[room.size])*(room.heavy?pct(CONFIG.HEAVY_MULT):100);
  base+=units;const key=room.type+'|'+room.size+'|'+room.heavy;
  const old=groups.get(key);if(old){old.count++;old.units+=units;}else groups.set(key,{room,count:1,units});
 }
 const labor=base*pct(CONFIG.SERVICE_MULT[input.service]);
 const beforeDiscount=labor*moneyRate;
 const gross=beforeDiscount*pct(CONFIG.FREQ_MULT[input.frequency]);
 const price=Math.max(CONFIG.MIN_PRICE,Math.floor((gross+5000000000)/10000000000));
 // labor units are minutes × 1,000,000; money rate is cents/minute.
 const roundedMinutes=Math.floor((labor+500000)/1000000);
 return {baseMin:base/10000,laborMin:labor/1000000,price,roundedMinutes,
  time:Math.floor(roundedMinutes/60)+'h '+roundedMinutes%60+'m',
  groups:[...groups.values()].map(g=>({...g,subtotal:Math.floor((g.units*moneyRate+500000)/1000000)})),
  adjustment:Math.floor(((labor-base*100)*moneyRate+50000000)/100000000),
  discount:Math.floor((beforeDiscount*(100-pct(CONFIG.FREQ_MULT[input.frequency]))+5000000000)/10000000000)};
}
// A four-column sequential strip grid. Width varies by room size, row depth is fixed;
// intervals are clipped at shared edges so only exterior walls remain.
export function layout(rooms:Room[]):Tile[]{
 let x=0;return rooms.map((room,i)=>{
  if(i%4===0)x=0;
  const w=({S:3,M:4,L:5.6})[room.size],d=4;
  const tile={room,x,z:Math.floor(i/4)*d,w,d,height:({S:.82,M:1,L:1.22})[room.size]};x+=w;return tile;
 });
}
export function exterior(tiles:Tile[]):Edge[]{
 const all:Edge[]=[];
 for(const t of tiles){
  const edges:Edge[]=[{axis:'x',fixed:t.z,start:t.x,end:t.x+t.w,outward:-1,tile:t},{axis:'x',fixed:t.z+t.d,start:t.x,end:t.x+t.w,outward:1,tile:t},{axis:'z',fixed:t.x,start:t.z,end:t.z+t.d,outward:-1,tile:t},{axis:'z',fixed:t.x+t.w,start:t.z,end:t.z+t.d,outward:1,tile:t}];
  for(const e of edges){
   let segments=[[e.start,e.end]];
   for(const n of tiles){if(n===t)continue;
    const adjacent=e.axis==='x'?(e.outward===1?n.z:n.z+n.d):(e.outward===1?n.x:n.x+n.w);
    if(Math.abs(adjacent-e.fixed)>1e-8)continue;
    const a=e.axis==='x'?n.x:n.z,b=a+(e.axis==='x'?n.w:n.d);
    segments=segments.flatMap(([lo,hi])=>a>=hi-1e-8||b<=lo+1e-8?[[lo,hi]]:[[lo,Math.max(lo,a)],[Math.min(hi,b),hi]].filter(([u,v])=>v-u>1e-8));
   }
   for(const [start,end] of segments)all.push({...e,start,end});
  }
 }return all;
}
