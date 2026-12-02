import {useEffect,useId,useRef,type ReactNode,type ButtonHTMLAttributes,type InputHTMLAttributes,type SelectHTMLAttributes} from 'react';
export type Glyph='grid'|'layers'|'spark'|'sun'|'moon'|'menu'|'close'|'check'|'arrow'|'shield'|'search'|'briefcase'|'chart'|'clock'|'alert'|'info'|'chevron'|'settings';
const paths:Record<Glyph,string>={
 grid:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
 layers:'m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5',
 spark:'M12 2l2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4L12 2Z',
 sun:'M12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2M12 7a5 5 0 1 0 0 10 5 5 0 1 0 0-10',
 moon:'M20 15a8 8 0 0 1-11-11 9 9 0 1 0 11 11Z',
 menu:'M3 6h18M3 12h18M3 18h18',close:'m6 6 12 12M18 6 6 18',check:'m5 12 4 4L19 6',
 arrow:'M4 12h16m-7-7 7 7-7 7',shield:'M12 3 21 7v5c0 5-5 8-9 10-4-2-9-5-9-10V7l9-4Zm-4 9 3 3 5-6',
 search:'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14Zm5 12 6 6',
 briefcase:'M3 7h18v14H3zM8 7V3h8v4M3 12h18',
 chart:'M4 3v18h17M8 16v-4m5 4V7m5 9V4',
 clock:'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18Zm0 4v5l3 2',
 alert:'m12 3 10 18H2L12 3Zm0 6v5m0 3v1',
 info:'M12 3a9 9 0 1 0 0 18 9 9 0 1 0 0-18Zm0 8v6m0-10v1',
 chevron:'m9 5 7 7-7 7',settings:'M4 6h16M4 12h16M4 18h16M8 3v6m8 0v6M9 15v6'
};
export function Icon({name,size=20}:{name:Glyph;size?:number}){return <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]}/></svg>;}
export function Button({children,variant='primary',icon,...props}:ButtonHTMLAttributes<HTMLButtonElement>&{variant?:'primary'|'secondary'|'ghost'|'danger';icon?:Glyph}){return <button type="button" {...props} className={'sy-button sy-'+variant+(props.className?' '+props.className:'')}>{icon&&<Icon name={icon}/>}<span>{children}</span></button>;}
export type Tone='success'|'warning'|'danger'|'info'|'neutral';
const toneIcon:Record<Tone,Glyph>={success:'check',warning:'clock',danger:'alert',info:'info',neutral:'layers'};
export function Badge({tone='neutral',children}:{tone?:Tone;children:ReactNode}){return <span className={'sy-badge tone-'+tone}><Icon name={toneIcon[tone]} size={14}/>{children}</span>;}
export function Card({children,className='',title,description}:{children:ReactNode;className?:string;title?:string;description?:string}){return <section className={'sy-card '+className}>{title&&<h3>{title}</h3>}{description&&<p className="muted">{description}</p>}{children}</section>;}
export function Field({label,hint,error,...input}:InputHTMLAttributes<HTMLInputElement>&{label:string;hint?:string;error?:string}){
 const id=useId();const description=error||hint;
 return <div className="sy-field"><label htmlFor={id}>{label}{input.required?' *':''}</label><input {...input} id={id} aria-invalid={!!error} aria-describedby={description?id+'-description':undefined}/>{description&&<small id={id+'-description'} className={error?'tone-danger':'muted'}>{description}</small>}</div>;
}
export function SelectField({label,children,...props}:SelectHTMLAttributes<HTMLSelectElement>&{label:string;children:ReactNode}){const id=useId();return <div className="sy-field"><label htmlFor={id}>{label}</label><select {...props} id={id}>{children}</select></div>;}
export function Notice({tone='info',title,children}:{tone?:Tone;title:string;children:ReactNode}){return <div className={'sy-notice tone-'+tone}><Icon name={toneIcon[tone]}/><div><strong>{title}</strong><p>{children}</p></div></div>;}
export function Metric({label,value,detail,icon}:{label:string;value:string;detail:string;icon:Glyph}){return <Card className="metric"><div className="metric-head"><span className="muted">{label}</span><span className="metric-icon"><Icon name={icon}/></span></div><strong className="metric-value">{value}</strong><small className="muted">{detail}</small></Card>;}
export function Dialog({open,title,children,onClose}:{open:boolean;title:string;children:ReactNode;onClose:()=>void}){
 const ref=useRef<HTMLDialogElement>(null),heading=useId(),previous=useRef<HTMLElement|null>(null);
 useEffect(()=>{const d=ref.current;if(!d)return;if(open&&!d.open){previous.current=document.activeElement as HTMLElement;d.showModal();}else if(!open&&d.open){d.close();previous.current?.focus();}},[open]);
 return <dialog ref={ref} className="sy-dialog" aria-labelledby={heading} onCancel={e=>{e.preventDefault();onClose();}} onClose={()=>{previous.current?.focus();}}><div className="dialog-head"><h2 id={heading}>{title}</h2><Button variant="ghost" aria-label="Close dialog" icon="close" onClick={onClose}>Close</Button></div>{children}</dialog>;
}
export function EmptyState({title,children,action}:{title:string;children:ReactNode;action?:ReactNode}){return <div className="empty"><Icon name="layers" size={32}/><h3>{title}</h3><p className="muted">{children}</p>{action}</div>;}
