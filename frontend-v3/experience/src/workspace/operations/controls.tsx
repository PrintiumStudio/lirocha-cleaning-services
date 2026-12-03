import {useEffect,useMemo,useRef,useState,type FormEvent} from 'react';
import {Badge,Button,Card,EmptyState,Field,Notice,SelectField} from '../../components';
import type {Role} from '../contracts';
import type {ModuleId} from '../navigation';
import {operations,type Operation} from './registry';
import {defaults,prepare,InputError,record,type Data,type RecordData,type FormValues} from './schemas';
export type ModuleProps={role:Role;run:(id:string,values:FormValues,confirmed:boolean)=>Promise<RecordData>};
const title=(s:string)=>s.replaceAll('_',' ').replace(/\b\w/g,x=>x.toUpperCase());
function format(v:Data|undefined,key=''):string{
 if(v===undefined||v===null)return 'Not available';
 if(typeof v==='boolean')return v?'Yes':'No';
 if(typeof v==='number'&&key.endsWith('_cents'))return new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(v/100);
 if(typeof v==='number'&&key.endsWith('_bps'))return (v/100).toFixed(2)+'%';
 if(typeof v==='string'||typeof v==='number')return String(v);
 return Array.isArray(v)?v.length+' records':'Details';
}
function Values({value,depth=0}:{value:Data;depth?:number}){
 if(value===null||typeof value!=='object')return <span>{format(value)}</span>;
 if(depth>=7)return <small className="muted">Nested details retained in the existing administrative interface.</small>;
 if(Array.isArray(value))return value.length?<div className="op-nested-list">{value.map((v,i)=><div key={i} className="op-nested"><Values value={v} depth={depth+1}/></div>)}</div>:<span className="muted">No records.</span>;
 const entries=Object.entries(value);
 if(!entries.length)return <span className="muted">No values.</span>;
 return <dl className="op-values">{entries.map(([k,v])=><div key={k}><dt>{title(k)}</dt><dd>{v!==null&&typeof v==='object'?<details><summary>{format(v,k)}</summary><Values value={v} depth={depth+1}/></details>:format(v,k)}</dd></div>)}</dl>;
}
function Result({op,result}:{op:Operation;result:RecordData}){
 const [filter,setFilter]=useState('');
 const rows=Array.isArray(result.items)?result.items.filter(record):null;
 const shown=useMemo(()=>rows?.filter(row=>Object.values(row).some(v=>v!==null&&typeof v!=='object'&&String(v).toLowerCase().includes(filter.trim().toLowerCase())))??[],[rows,filter]);
 const columns=op.columns??(rows?.length?Object.keys(rows[0]).filter(k=>typeof rows[0][k]!=='object').slice(0,8):[]);
 const summary=Object.fromEntries(Object.entries(result).filter(([k])=>!['items','next_after_id','next_before_revision','has_more'].includes(k)));
 return <Card className="op-result" title="API result" description="Authenticated response from this company. Values reflect the last completed request.">
  <div className="actions"><Badge tone="success">{op.write?'Server confirmed':'Server response verified'}</Badge>{result.partial===true&&<Badge tone="warning">Partial evidence</Badge>}</div>
  {!!Object.keys(summary).length&&<Values value={summary}/>}
  {rows!==null&&<><Field label="Filter loaded records" type="search" value={filter} onChange={e=>setFilter(e.target.value)}/><p className="muted">{shown.length} of {rows.length} loaded records. Search does not query other pages.</p>{shown.length?<div className="table-scroll" tabIndex={0} role="region" aria-label="Operational records"><table><caption className="sr-only">Authenticated company records</caption><thead><tr>{columns.map(c=><th key={c} scope="col">{title(c)}</th>)}<th scope="col">Details</th></tr></thead><tbody>{shown.map((row,i)=><tr key={i}>{columns.map(c=><td key={c}>{format(row[c],c)}</td>)}<td><details><summary>Open record</summary><Values value={row}/></details></td></tr>)}</tbody></table></div>:<EmptyState title="No matching records">The current response contains no matching rows.</EmptyState>}</>}
 </Card>;
}
export function ModuleScreen({module,title:heading,description,role,run}:ModuleProps&{module:ModuleId;title:string;description:string}){
 const options=operations.filter(o=>o.module===module&&o.roles.includes(role));
 const [selected,setSelected]=useState(options[0]?.id??'');
 const op=options.find(o=>o.id===selected)??options[0];
 const [values,setValues]=useState<FormValues>(()=>op?defaults(op):{});
 const [confirmed,setConfirmed]=useState(false),[busy,setBusy]=useState(false),[message,setMessage]=useState(''),[result,setResult]=useState<RecordData|null>(null);
 const seq=useRef(0),lock=useRef(false);
 useEffect(()=>()=>{seq.current++;},[]);
 function choose(id:string){const next=options.find(o=>o.id===id);if(!next||lock.current)return;seq.current++;setSelected(id);setValues(defaults(next));setConfirmed(false);setMessage('');setResult(null);}
 function change(k:string,v:string){setValues(old=>({...old,[k]:v}));setConfirmed(false);setResult(null);setMessage('');}
 async function execute(input=values,confirm=confirmed){
  if(!op||lock.current||op.write&&!confirm)return;
  try{prepare(op,input);}catch(e){setMessage(e instanceof InputError?e.message:'Invalid input.');return;}
  lock.current=true;setBusy(true);setMessage('Verifying access and requesting data…');setResult(null);setConfirmed(false);const g=++seq.current;
  try{const data=await run(op.id,input,confirm);if(g!==seq.current)return;setResult(data);setMessage(op.write?'Operation confirmed by server.':'Data loaded.');}
  catch(e){if(g===seq.current)setMessage(e instanceof Error?e.message:'Request unavailable.');}
  finally{lock.current=false;if(g===seq.current)setBusy(false);}
 }
 function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();void execute();}
 function next(){
  if(!op||!result)return;
  let v:FormValues={...values};
  if(op.page==='offset')v.offset=String(Number(values.offset)+Number(values.limit));
  else if(op.page==='revision')v.before_revision=String(result.next_before_revision);
  else v.after_id=String(result.next_after_id);
  setValues(v);void execute(v,false);
 }
 const more=!!op?.page&&!!result&&(op.page==='offset'?Array.isArray(result.items)&&result.items.length===Number(values.limit)&&Number(values.offset)+Number(values.limit)<=99999:op.page==='revision'?result.next_before_revision!==null&&result.next_before_revision!==undefined:result.has_more!==false&&result.next_after_id!==null&&result.next_after_id!==undefined&&String(result.next_after_id)!==values.after_id);
 return <section className="op-screen" aria-label={heading}>
  <div className="op-hero sy-card"><div><p className="eyebrow">OPERATIONAL EXPERIENCE / 11C</p><h2>{heading}</h2><p>{description}</p></div><Badge tone="info">Company scope</Badge></div>
  {!op?<Card title="Role restricted"><Notice tone="warning" title="Not authorized">Your authenticated role cannot access these operations. The server remains the final authority.</Notice></Card>:<>
  <Card title="Operation center" description="Choose a supported operation. Only the listed contract is sent to the server.">
   <SelectField label="Operation" value={op.id} disabled={busy} onChange={e=>choose(e.target.value)}>{options.map(x=><option key={x.id} value={x.id}>{x.label}</option>)}</SelectField>
   <form className="sy-form" onSubmit={submit}><div className="op-fields">{op.fields.map(f=>f.kind==='choice'?<SelectField key={f.key} label={f.label} value={values[f.key]??''} disabled={busy} onChange={e=>change(f.key,e.target.value)}>{f.options?.map(x=><option key={x} value={x}>{title(x)}</option>)}</SelectField>:<Field key={f.key} label={f.label} type={f.kind==='date'?'date':f.kind==='email'?'email':'text'} inputMode={f.kind==='int'?'numeric':f.kind==='decimal'?'decimal':undefined} maxLength={f.kind==='legs'?8000:f.kind==='ids'?450:f.kind==='text'||f.kind==='email'?f.max:undefined} required={!f.nullable&&!f.optional} value={values[f.key]??''} disabled={busy} onChange={e=>change(f.key,e.target.value)}/>)}</div>
    {op.write&&<div className="op-confirm"><Notice tone="warning" title="Changes company records">Review values before confirming. This action is not automatically retried or rolled back.</Notice><label><input type="checkbox" checked={confirmed} disabled={busy} onChange={e=>setConfirmed(e.target.checked)}/> I confirm this operation.</label></div>}
    <div className="actions"><Button type="submit" icon={op.write?'check':'arrow'} disabled={busy||!!op.write&&!confirmed}>{op.write?'Confirm and submit':'Load data'}</Button><Button variant="secondary" disabled={busy} onClick={()=>{setValues(defaults(op));setConfirmed(false);setResult(null);setMessage('');}}>Reset</Button></div>
   </form><p role="status" className="op-message">{message}</p>
  </Card>
  {result&&<><Result key={seq.current} op={op} result={result}/>{more&&<div className="actions"><Button variant="secondary" disabled={busy} onClick={next}>Next page</Button></div>}</>}
  </>}
 </section>;
}
