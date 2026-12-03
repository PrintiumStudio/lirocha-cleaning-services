export const tokens = Object.freeze({
  color: Object.freeze({navy:'#081D70',green:'#087C13',white:'#FFFFFF',ink:'#24324B',border:'#CDD5E5',surface:'#F4F7F5',controlBorder:'#68758A',focus:'#081D70',danger:'#B91C1C',navyLight:'#1A3BBF'}),
  space: Object.freeze([4,8,12,16,24,32,48,64] as const),
  radius: Object.freeze({control:14,card:16}),
  typography: Object.freeze({family:'system-ui, sans-serif',body:'1rem',large:'1.125rem',lineHeight:1.6}),
  motion: Object.freeze({fast:120,normal:240}),
  target:44
} as const);
export function contrast(a:string,b:string):number {
  const luminance=(hex:string)=>{
    if(!/^#[0-9a-f]{6}$/i.test(hex)) throw new Error('Expected six-digit hex');
    const channels=[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)/255).map(v=>v<=0.04045?v/12.92:((v+0.055)/1.055)**2.4);
    return channels[0]*0.2126+channels[1]*0.7152+channels[2]*0.0722;
  };
  const x=luminance(a),y=luminance(b);
  return (Math.max(x,y)+0.05)/(Math.min(x,y)+0.05);
}
