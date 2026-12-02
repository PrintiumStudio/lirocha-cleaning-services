// Approved direction, from feature/synmeron-branding-v1 tokens.json.
// Original raster logo is not in the accepted 10O tree. Text wordmark only;
// do not recreate the custom emblem or imply final artwork approval.
export const brand = Object.freeze({
 navy:'#071426',deep:'#020B19',teal:'#00DCC0',emerald:'#00B49A',
 slate:'#315878',white:'#F7F9FC',
} as const);
export const scale=Object.freeze({
 space:[4,8,12,16,24,32,48,64] as const,
 radius:{control:10,card:16,dialog:20,pill:999},
 type:{caption:12,body:14,section:20,title:32},
 motion:{fast:120,normal:200},target:44,
});
export const themes=Object.freeze({
 dark:{canvas:'#020B19',surface:'#071426',raised:'#102238',text:'#F7F9FC',muted:'#ADC1D5',border:'#607A94',accent:'#00DCC0',onAccent:'#071426',focus:'#00DCC0',success:'#80E6B3',warning:'#FFD180',danger:'#FFB1B6',info:'#A6D4FF'},
 light:{canvas:'#F1F5F9',surface:'#FFFFFF',raised:'#E8EFF5',text:'#071426',muted:'#405A72',border:'#647D94',accent:'#00675A',onAccent:'#FFFFFF',focus:'#00675A',success:'#17663D',warning:'#8A4B06',danger:'#A32032',info:'#174E86'},
} as const);
export type Theme=keyof typeof themes;
export const segments=[
 {id:'cleaning',name:'Cleaning',description:'Residential and commercial operations',available:true},
 {id:'painting',name:'Painting',description:'Future vertical adapter',available:false},
 {id:'construction',name:'Construction',description:'Future vertical adapter',available:false},
 {id:'framing',name:'Framing',description:'Future vertical adapter',available:false},
 {id:'epoxy',name:'Epoxy Services',description:'Future vertical adapter',available:false},
 {id:'landscape',name:'Landscape',description:'Future vertical adapter',available:false},
] as const;
export const plans=[{name:'Starter',seats:5},{name:'Professional',seats:20},{name:'Business',seats:100},{name:'Enterprise',seats:250}] as const;
export const moduleNames=['CRM','Home DNA','Smart Quote','Smart Booking','Smart Logistics','Service Coverage','Live Tracking','Customer Portal','Professional Portal','Quality','Finance','Governance','Inventory','Academy','Airbnb','Enterprise','Automation','Smart AI'] as const;
export function contrast(a:string,b:string):number{
 const L=(hex:string)=>{if(!/^#[a-f0-9]{6}$/i.test(hex))throw Error('Invalid color');const [r,g,b]=[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)/255).map(c=>c<=.04045?c/12.92:((c+.055)/1.055)**2.4);return .2126*r+.7152*g+.0722*b;};
 const x=L(a),y=L(b);return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
}
