import {def,exterior,layout} from './model.ts';
import type {Room,Tile} from './model';
export type Part={kind:'box'|'cylinder'|'sphere';x:number;y:number;z:number;w:number;h:number;d:number;color:string;tag:string;roomId?:number};
type Builder={box:(tag:string,x:number,z:number,w:number,d:number,h:number,color:string,y?:number)=>void;round:(tag:string,x:number,z:number,w:number,d:number,h:number,color:string,y?:number)=>void;sphere:(tag:string,x:number,z:number,w:number,d:number,h:number,color:string,y?:number)=>void;plant:(x:number,z:number)=>void};
const wood='#B88B62',dark='#705747',linen='#F7F2E8',white='#F8F8F2',metal='#AEBAC1',ink='#34465A',green='#719B67',soft='#E2D6C0',blue='#7396AF';
function furniture(tile:Tile,parts:Part[]){
 const add=(kind:Part['kind'],tag:string,x:number,z:number,w:number,d:number,h:number,color:string,y=0)=>{
  parts.push({kind,tag,x:tile.x+x*tile.w,z:tile.z+z*tile.d,y:(y+h/2)*tile.height,w:w*tile.w,d:d*tile.d,h:h*tile.height,color,roomId:tile.room.id});
 };
 const b:Builder={box:(...a)=>add('box',...a),round:(...a)=>add('cylinder',...a),sphere:(...a)=>add('sphere',...a),plant:(x,z)=>{add('cylinder','plant-pot',x,z,.075,.075,.22,wood);add('sphere','plant-leaves',x,z,.11,.11,.34,green,.18);}};
 const {box,round,sphere,plant}=b;
 const rug=(x:number,z:number,w:number,d:number)=>box('rug',x,z,w,d,.025,soft);
 const art=(x:number,z:number)=>{box('art-frame',x,z,.16,.035,.23,dark,.65);box('art',x,z+.02,.13,.01,.19,blue,.67);};
 const chair=(x:number,z:number,backZ:number)=>{box('chair-seat',x,z,.105,.105,.12,wood,.17);box('chair-back',x,backZ,.105,.035,.33,wood,.25);box('chair-base',x,z,.075,.075,.17,dark);};
 switch(tile.room.type){
 case 'bedroom':
  box('bed-frame',.5,.31,.38,.47,.24,wood);box('mattress',.5,.31,.36,.44,.15,white,.24);box('headboard',.5,.085,.41,.05,.66,wood);
  box('duvet',.5,.39,.36,.27,.07,blue,.39);
  for(const x of [.415,.585])box('pillow',x,.15,.135,.11,.08,linen,.39);
  for(const x of [.23,.77]){box('nightstand',x,.15,.12,.14,.42,wood);round('lamp-stem',x,.15,.022,.022,.17,dark,.42);round('lampshade',x,.15,.075,.075,.13,linen,.56);}
  rug(.5,.69,.42,.19);art(.5,.047);plant(.87,.76);break;
 case 'bath':
  box('shower-tray',.23,.25,.34,.35,.12,white);box('shower-glass',.055,.25,.025,.35,.83,'#B6D7DA',.12);box('shower-glass',.23,.075,.34,.025,.83,'#B6D7DA',.12);box('shower-fixture',.075,.25,.04,.08,.1,metal,.63);
  box('toilet-tank',.75,.16,.13,.09,.54,white);round('toilet-bowl',.75,.29,.16,.19,.32,white);round('toilet-seat',.75,.29,.145,.17,.04,metal,.32);
  box('vanity',.77,.68,.26,.15,.53,wood);box('sink',.77,.68,.27,.16,.09,white,.53);round('tap',.77,.63,.025,.025,.15,metal,.62);box('mirror',.77,.59,.23,.028,.36,'#C5DFE6',.8);break;
 case 'kitchen':
  box('fridge',.13,.17,.19,.24,1.15,metal);box('fridge-handle',.2,.3,.025,.025,.4,dark,.48);
  box('counter',.53,.15,.56,.21,.66,wood);box('countertop',.53,.15,.57,.22,.07,white,.66);box('counter',.84,.43,.19,.37,.66,wood);box('countertop',.84,.43,.2,.38,.07,white,.66);
  box('stove',.45,.15,.19,.22,.085,ink,.73);for(const x of [.41,.49])for(const z of [.11,.19])round('burner',x,z,.05,.05,.015,metal,.82);
  box('hood',.45,.1,.22,.19,.12,metal,1.14);box('hood-flue',.45,.075,.09,.075,.17,metal,1.25);
  box('sink',.84,.44,.13,.17,.04,metal,.74);round('tap',.84,.35,.026,.026,.16,metal,.74);
  for(const x of [.65,.81])box('upper-cabinet',x,.055,.14,.1,.37,linen,.94);break;
 case 'living':
  rug(.5,.52,.56,.47);box('sofa-base',.5,.19,.58,.22,.22,blue);box('sofa-back',.5,.09,.58,.065,.45,blue,.22);
  for(const x of [.25,.75])box('sofa-arm',x,.19,.07,.22,.35,blue,.17);
  for(const x of [.37,.62])box('seat-cushion',x,.2,.21,.16,.12,linen,.22);
  box('coffee-table',.5,.49,.3,.19,.07,wood,.35);box('coffee-table-base',.5,.49,.15,.1,.35,dark);
  box('tv-console',.5,.83,.44,.14,.35,wood);box('tv',.5,.86,.33,.04,.36,ink,.36);art(.5,.038);plant(.87,.72);break;
 case 'dining':
  round('table-pedestal',.5,.5,.1,.1,.55,wood);round('round-table',.5,.5,.33,.33,.09,wood,.55);
  chair(.5,.2,.145);chair(.5,.8,.855);chair(.22,.5,.55);chair(.78,.5,.55);plant(.86,.14);art(.5,.04);break;
 case 'office':
  box('desk',.5,.18,.54,.22,.09,wood,.67);box('desk-legs',.5,.18,.43,.14,.67,dark);
  box('monitor-stand',.5,.15,.08,.075,.14,ink,.76);box('monitor',.5,.12,.25,.045,.29,ink,.88);box('screen',.5,.148,.225,.015,.26,blue,.89);
  chair(.5,.46,.52);box('bookshelf-back',.85,.65,.17,.27,1.05,wood);
  for(const y of [.13,.43,.73]){box('shelf',.85,.65,.19,.29,.06,linen,y);box('books',.85,.65,.12,.19,.19,blue,y+.06);}
  plant(.15,.77);break;
 case 'laundry':
  for(const [x,tag] of [[.29,'washer'],[.57,'dryer']] as const){box(tag,x,.21,.24,.29,.74,white);box('control-panel',x,.36,.2,.02,.09,metal,.61);box('drum-window',x,.37,.15,.025,.27,ink,.25);}
  round('laundry-basket',.8,.68,.17,.17,.35,wood);box('shelf',.43,.095,.56,.14,.08,wood,1.04);box('folded-linens',.43,.095,.25,.1,.12,linen,1.12);break;
 case 'hall':
  box('console-table',.45,.17,.48,.17,.075,wood,.61);box('console-legs',.45,.17,.38,.12,.61,dark);round('coat-rack-base',.85,.23,.12,.12,.07,dark);round('coat-rack',.85,.23,.036,.036,1.25,wood);box('coat-hooks',.85,.23,.16,.035,.04,wood,1.12);rug(.5,.58,.27,.56);break;
 }
}
export function houseParts(rooms:Room[]):{tiles:Tile[];parts:Part[];width:number;depth:number}{
 const tiles=layout(rooms),parts:Part[]=[];
 const width=Math.max(1,...tiles.map(t=>t.x+t.w)),depth=Math.max(1,...tiles.map(t=>t.z+t.d));
 for(const t of tiles){parts.push({kind:'box',x:t.x+t.w/2,y:-.12,z:t.z+t.d/2,w:t.w,h:.24,d:t.d,color:def(t.room.type).color,tag:'floor',roomId:t.room.id});furniture(t,parts);}
 const edges=exterior(tiles);
 const entrance=edges.filter(e=>e.axis==='x'&&e.outward===1&&Math.abs(e.fixed-depth)<1e-8&&e.end-e.start>=2).sort((a,b)=>Math.abs((a.start+a.end)/2-width/2)-Math.abs((b.start+b.end)/2-width/2))[0];
 for(const e of edges){
  const length=e.end-e.start,h=.92*e.tile.height,mid=(e.start+e.end)/2;
  const wall=(start:number,end:number,bottom:number,top:number,color:string,tag:string)=>{
   if(end-start<.001||top-bottom<.001)return;
   const along=(start+end)/2;parts.push({kind:'box',x:e.axis==='x'?along:e.fixed,y:(top+bottom)/2,z:e.axis==='z'?along:e.fixed,w:e.axis==='x'?end-start:.13,h:top-bottom,d:e.axis==='z'?end-start:.13,color,tag,roomId:e.tile.room.id});
  };
  const beige='#E6D5BC';
  if(e===entrance){const gap=.96;wall(e.start,mid-gap/2,0,h,beige,'wall');wall(mid+gap/2,e.end,0,h,beige,'wall');wall(mid-gap/2,mid+gap/2,0,h,wood,'entrance-door');
   for(const dx of [-.82,.82]){parts.push({kind:'cylinder',x:mid+dx,y:.15,z:e.fixed+.42,w:.32,h:.3,d:.32,color:wood,tag:'entrance-pot'});parts.push({kind:'sphere',x:mid+dx,y:.48,z:e.fixed+.42,w:.48,h:.5,d:.48,color:green,tag:'entrance-plant'});}
  }else if(length>=1.5){const gap=Math.min(1,length*.46);const lo=mid-gap/2,hi=mid+gap/2;wall(e.start,lo,0,h,beige,'wall');wall(hi,e.end,0,h,beige,'wall');wall(lo,hi,0,h*.32,beige,'window-sill');wall(lo,hi,h*.83,h,beige,'window-lintel');wall(mid-.025,mid+.025,h*.32,h*.83,white,'window-mullion');}
  else wall(e.start,e.end,0,h,beige,'wall');
 }
 return {tiles,parts,width,depth};
}
