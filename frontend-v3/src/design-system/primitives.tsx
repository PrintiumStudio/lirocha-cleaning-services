import {useEffect,useId,useRef,useState} from 'react';
import type {ButtonHTMLAttributes,AnchorHTMLAttributes,InputHTMLAttributes,SelectHTMLAttributes,ReactNode} from 'react';

type Variant='primary'|'secondary'|'danger';
export function Button({variant='primary',className='',type='button',...props}:ButtonHTMLAttributes<HTMLButtonElement>&{variant?:Variant}){
 return <button {...props} type={type} className={'lrds-button lrds-'+variant+' '+className}/>;
}
export function Link({className='',...props}:AnchorHTMLAttributes<HTMLAnchorElement>){
 return <a {...props} className={'lrds-link '+className}/>;
}
export function Card({title,children}:{title:string;children:ReactNode}){
 const id=useId();return <section className="lrds-card" aria-labelledby={id}><h2 id={id}>{title}</h2>{children}</section>;
}
type Field={label:string;hint?:string;error?:string};
export function Input({label,hint,error,id,...props}:InputHTMLAttributes<HTMLInputElement>&Field){
 const generated=useId(),field=id??generated,description=[hint?field+'-hint':'',error?field+'-error':'',props['aria-describedby']??''].filter(Boolean).join(' ');
 return <div className="lrds-field"><label htmlFor={field}>{label}</label><input {...props} id={field} aria-invalid={error?true:props['aria-invalid']} aria-describedby={description||undefined}/>{hint&&<small id={field+'-hint'}>{hint}</small>}{error&&<span className="lrds-error" id={field+'-error'}>{error}</span>}</div>;
}
export function Select({label,hint,error,id,children,...props}:SelectHTMLAttributes<HTMLSelectElement>&Field){
 const generated=useId(),field=id??generated,description=[hint?field+'-hint':'',error?field+'-error':'',props['aria-describedby']??''].filter(Boolean).join(' ');
 return <div className="lrds-field"><label htmlFor={field}>{label}</label><select {...props} id={field} aria-invalid={error?true:props['aria-invalid']} aria-describedby={description||undefined}>{children}</select>{hint&&<small id={field+'-hint'}>{hint}</small>}{error&&<span className="lrds-error" id={field+'-error'}>{error}</span>}</div>;
}
export function Toggle({label,checked,onChange,disabled=false}:{label:string;checked:boolean;onChange:(value:boolean)=>void;disabled?:boolean}){
 return <label className="lrds-toggle"><input type="checkbox" role="switch" checked={checked} disabled={disabled} onChange={e=>onChange(e.currentTarget.checked)}/><span>{label}</span><span aria-hidden="true">{checked?'On':'Off'}</span></label>;
}
export function Badge({children}:{children:ReactNode}){return <span className="lrds-badge">{children}</span>}
export function SegmentedControl({label,options,value,onChange}:{label:string;options:readonly string[];value:string;onChange:(value:string)=>void}){
 const name=useId();return <fieldset className="lrds-segment"><legend>{label}</legend><div>{options.map(option=><label key={option}><input type="radio" name={name} value={option} checked={value===option} onChange={()=>onChange(option)}/><span>{option}</span></label>)}</div></fieldset>;
}
export function Dialog({title,trigger,children}:{title:string;trigger:string;children:ReactNode}){
 const [open,setOpen]=useState(false),ref=useRef<HTMLDialogElement>(null),button=useRef<HTMLButtonElement>(null),id=useId();
 useEffect(()=>{const el=ref.current;if(open&&el&&!el.open)el.showModal();},[open]);
 return <><button ref={button} type="button" className="lrds-button lrds-secondary" onClick={()=>setOpen(true)}>{trigger}</button><dialog ref={ref} aria-labelledby={id} className="lrds-dialog" onClose={()=>{setOpen(false);button.current?.focus();}}><h2 id={id}>{title}</h2>{children}<Button onClick={()=>ref.current?.close()}>Close</Button></dialog></>;
}
export function Status({children,error=false}:{children:ReactNode;error?:boolean}){return <p className={error?'lrds-status lrds-error':'lrds-status'} role={error?'alert':'status'}>{children}</p>}
