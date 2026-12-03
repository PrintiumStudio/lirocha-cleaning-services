import {useEffect,useRef,useState,type FormEvent} from 'react';
import {Button,Card,Field,Notice,SelectField,Badge} from '../../components';
import type {ModuleId} from '../navigation';
import type {Role,TenantContext} from '../contracts';
import {ModulePanel} from '../operations/ModulePanel';
import type {ModuleProps} from '../operations/controls';
import {record,InputError,type RecordData,type FormValues,type Data} from '../operations/schemas';
import {operations} from '../operations/registry';
import {advancedOperations,advancedOperation,resolveOperation,type AdvancedOperation} from './registry';
import {advancedDefaults,prepareAdvanced,previewValues,reviewEvidence} from './contracts';
import {RoomEditor,Choices} from './RoomEditor';
import {ScheduleBoard} from './ScheduleBoard';
import {QuoteBooking} from './QuoteBooking';
import {TeamQuality} from './TeamQuality';
import {InventoryMaster} from './InventoryMaster';
import {ServiceFlow,type Jump} from './ServiceFlow';
export type Selection={id:string;values:FormValues;seq:number};
export type AdvancedProps=ModuleProps&{module:ModuleId;context:TenantContext;selection:Selection|null;go:Jump};
const pretty=(s:string)=>s.replaceAll('_',' ').replace(/\b\w/g,x=>x.toUpperCase());
function show(value:Data|undefined,key=''):string{if(value===null||value===undefined)return 'Not available';if(typeof value==='boolean')return value?'Yes':'No';if(typeof value==='number'&&key.endsWith('_cents'))return new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(value/100);if(typeof value==='object')return Array.isArray(value)?value.length+' records':'Details';return String(value);}
function Values({value,depth=0}:{value:Data;depth?:number}){
 if(value===null||typeof value!=='object')return <span>{show(value)}</span>;
 if(depth>=8)return <small className="muted">Further nested data available in the existing interface.</small>;
 if(Array.isArray(value))return <div className="adv-array">{value.length?value.map((v,i)=><div key={i}><Values value={v} depth={depth+1}/></div>):<small>No records.</small>}</div>;
 return <dl>{Object.entries(value).map(([k,v])=><div key={k}><dt>{pretty(k)}</dt><dd>{v!==null&&typeof v==='object'?<details><summary>{show(v,k)}</summary><Values value={v} depth={depth+1}/></details>:show(v,k)}</dd></div>)}</dl>;
}
function Result({data,label}:{data:RecordData;label:string}){
 const [filter,setFilter]=useState('');
 const rows=Array.isArray(data.items)?data.items.filter(record):null;
 const shown=rows?.filter(row=>Object.values(row).some(v=>v!==null&&typeof v!=='object'&&String(v).toLowerCase().includes(filter.toLowerCase())));
 const columns=rows?.length?Object.keys(rows[0]).filter(k=>typeof rows[0][k]!=='object').slice(0,8):[];
 const rest=Object.fromEntries(Object.entries(data).filter(([k])=>k!=='items'));
 return <Card className="adv-result" title={label}><Badge tone="success">Authenticated server response</Badge>{Object.keys(rest).length>0&&<Values value={rest}/>}
 {rows&&<><Field label="Filter loaded records" type="search" value={filter} onChange={e=>setFilter(e.target.value)}/><p className="muted">{shown?.length??0} of {rows.length} loaded records</p>{shown?.length?<div className="table-scroll" role="region" aria-label="Advanced records" tabIndex={0}><table><caption className="sr-only">Authenticated records</caption><thead><tr>{columns.map(k=><th key={k} scope="col">{pretty(k)}</th>)}</tr></thead><tbody>{shown.map((r,i)=><tr key={i}>{columns.map(k=><td key={k}>{show(r[k],k)}</td>)}</tr>)}</tbody></table></div>:<p>No matching records.</p>}</>}
 </Card>;
}
function Editor({op,role,initial,run,go,context}:{op:AdvancedOperation;role:Role;initial:FormValues;run:ModuleProps['run'];go:Jump;context:TenantContext}){
 const [values,setValues]=useState<FormValues>(()=>({...advancedDefaults(op),...initial}));
 const [confirmed,setConfirmed]=useState(false),[busy,setBusy]=useState(false),[message,setMessage]=useState(''),[result,setResult]=useState<RecordData|null>(null),[preview,setPreview]=useState<RecordData|null>(null);
 const [evidence,setEvidence]=useState(''),[loadedProperty,setLoadedProperty]=useState('');const [lastValues,setLastValues]=useState<FormValues>({});
 const lock=useRef(false),epoch=useRef(0);
 useEffect(()=>()=>{epoch.current++;},[]);
 const change=(k:string,v:string)=>{if(lock.current)return;setValues(old=>({...old,[k]:v}));setConfirmed(false);setPreview(null);setEvidence('');setResult(null);setMessage('');};
 async function execute(review=false,override?:FormValues){
  if(lock.current||!review&&op.write&&(!confirmed||!!op.preview&&!evidence||op.id==='home-dna.revise'&&loadedProperty!==values.id+':'+values.expected_revision))return;
  const v=override??values;
  try{prepareAdvanced(op,v);}catch(e){setMessage(e instanceof InputError?e.message:'Invalid input.');return;}
  const g=++epoch.current;lock.current=true;setBusy(true);setResult(null);setMessage(review?'Checking server preview…':'Verifying access and requesting data…');setConfirmed(false);
  if(review){setPreview(null);setEvidence('');}
  try{
   if(review&&op.preview){const data=await run(op.preview,previewValues(op,v),false);if(g!==epoch.current)return;setEvidence(reviewEvidence(op,v,data));setPreview(data);setMessage('Review the preview before confirming.');}
   else{const data=await run(op.id,{...v,...(op.preview?{__review:evidence}:{})},confirmed);if(g!==epoch.current)return;setResult(data);setLastValues(v);setPreview(null);setEvidence('');setMessage(op.write?'Operation confirmed by server.':'Data loaded.');}
  }catch(e){if(g===epoch.current){setEvidence('');setPreview(null);setMessage(e instanceof Error?e.message:'Request unavailable.');}}
  finally{lock.current=false;if(g===epoch.current)setBusy(false);}
 }
 function submit(e:FormEvent){e.preventDefault();void execute();}
 function jump(module:ModuleId,id:string,input?:FormValues){const next=resolveOperation(id,true);if(next.module===module&&context.effective_modules.includes(module)&&next.roles.includes(role))go(module,id,input);}
 async function loadProperty(){
  if(lock.current)return;setLoadedProperty('');const id=values.id;if(!/^[1-9]\d{0,15}$/.test(id??'')){setMessage('Enter a property ID first.');return;}
  const g=++epoch.current;lock.current=true;setBusy(true);setResult(null);setConfirmed(false);setMessage('Loading current property…');
  try{const data=await run('home-dna.get',{id},false);if(g!==epoch.current)return;const p=data.profile;if(!record(p)||!Array.isArray(p.rooms)||!p.rooms.every(record)||!Array.isArray(p.pets)||!Array.isArray(p.restrictions)||!Array.isArray(p.preferences))throw Error('Property profile unavailable.');
   setValues({...advancedDefaults(op),id,expected_revision:String(data.revision),'profile.label':String(p.label),'profile.sqft':String(p.sqft),rooms:JSON.stringify(p.rooms.map(r=>({...r,sqft:String(r.sqft)}))),pets:JSON.stringify(p.pets),restrictions:JSON.stringify(p.restrictions),preferences:JSON.stringify(p.preferences)});setLoadedProperty(id+':'+String(data.revision));setMessage('Current property loaded. Review before saving.');
  }catch(e){if(g===epoch.current)setMessage(e instanceof Error?e.message:'Unavailable.');}finally{lock.current=false;if(g===epoch.current)setBusy(false);}
 }
 return <div className="adv-panel"><Card title={op.label} description="Server validates every request. Confirm only after reviewing the current data.">
 <TeamQuality op={op}/><InventoryMaster op={op}/>
 {op.id==='crm.schedule'&&<Notice title="New York local time">Enter the full timestamp with the actual UTC offset, e.g. 2030-01-15T09:00:00-05:00. Nonexistent daylight-saving times are rejected. A repeated local time needs the explicit valid offset. Overlap checks are performed by the server.</Notice>}
 {op.id==='home-dna.revise'&&<Button variant="secondary" disabled={busy} onClick={()=>void loadProperty()}>Load current property</Button>}
 <form className="sy-form" onSubmit={submit}><div className="op-fields">{op.fields.map(f=>f.kind==='choice'?<SelectField key={f.key} label={f.label} value={values[f.key]??''} disabled={busy} onChange={e=>change(f.key,e.target.value)}>{f.options?.map(v=><option key={v} value={v}>{pretty(v)}</option>)}</SelectField>:<Field key={f.key} label={f.label} type={f.kind==='date'?'date':'text'} inputMode={f.kind==='int'?'numeric':f.kind==='decimal'?'decimal':undefined} maxLength={f.kind==='text'?f.max:undefined} required={!f.nullable&&!f.optional} disabled={busy} value={values[f.key]??''} onChange={e=>change(f.key,e.target.value)}/>)}</div>
 {(op.structured==='property'||op.structured==='estimate')&&<RoomEditor mode={op.structured} values={values} change={change} busy={busy}/>}
 {op.structured==='weekdays'&&<Choices label="Weekdays (1 Monday — 7 Sunday)" options={['1','2','3','4','5','6','7']} value={(JSON.parse(values.weekdays??'[]') as number[]).map(String)} onChange={v=>change('weekdays',JSON.stringify(v.map(Number)))} disabled={busy}/>}
 <QuoteBooking op={op} preview={preview} busy={busy} review={()=>void execute(true)}/>
 {preview&&<Result data={preview} label="Review result"/>}
 {op.write&&<div className="adv-confirm"><Notice tone="warning" title="Explicit confirmation">Changes are not automatically retried or undone. Verify the current record if the outcome is uncertain.</Notice><label><input type="checkbox" checked={confirmed} disabled={busy||!!op.preview&&!evidence||op.id==='home-dna.revise'&&loadedProperty!==values.id+':'+values.expected_revision} onChange={e=>setConfirmed(e.target.checked)}/> I confirm this administrative operation.</label></div>}
 <div className="actions"><Button type="submit" icon={op.write?'check':'arrow'} disabled={busy||!!op.write&&(!confirmed||!!op.preview&&!evidence||op.id==='home-dna.revise'&&loadedProperty!==values.id+':'+values.expected_revision)}>{op.write?'Confirm administrative operation':'Load advanced data'}</Button><Button variant="secondary" disabled={busy} onClick={()=>{setValues(advancedDefaults(op));setLoadedProperty('');setConfirmed(false);setResult(null);setPreview(null);setEvidence('');setMessage('');}}>Reset advanced form</Button></div>
 </form><p role="status" className="adv-message">{message}</p></Card>
 {result&&<><Result data={result} label="Advanced API result"/><ServiceFlow id={op.id} result={result} values={lastValues} go={jump} allowed={(m,id)=>context.effective_modules.includes(m)&&resolveOperation(id,true).roles.includes(role)}/>{op.page==='offset'&&Array.isArray(result.items)&&result.items.length===Number(values.limit)&&Number(values.offset)+Number(values.limit)<=99999&&<Button variant="secondary" disabled={busy} onClick={()=>{const v={...values,offset:String(Number(values.offset)+Number(values.limit))};setValues(v);void execute(false,v);}}>Next audit page</Button>}</>}
 </div>;
}
export function AdvancedPanel(props:AdvancedProps){
 const {module,role,context,selection,go,run}=props;
 const available=advancedOperations.filter(o=>o.module===module&&o.roles.includes(role));
 const old=selection&&operations.find(x=>x.id===selection.id&&x.module===module&&x.roles.includes(role));
 const selected=selection&&(available.find(x=>x.id===selection.id)??old);
 const [legacy,setLegacy]=useState(!selected);
 // A selection change remounts this component through the parent key.
 if(!available.length&&!selected)return <ModulePanel module={module} role={role} run={run}/>;
 return <section className="adv-panel"><Card title="Advanced administrative actions" description="Choose an approved action or use the existing operational interface."><div className="adv-action-grid">{available.map(o=><Button key={o.id} variant={selected?.id===o.id?'primary':'secondary'} onClick={()=>go(module,o.id)}>{o.label}</Button>)}</div><Button variant="secondary" onClick={()=>setLegacy(v=>!v)}>{legacy?'Hide existing operations':'Show existing operations'}</Button></Card>
 {module==='crm'&&!selected&&<ScheduleBoard canWrite={role!=='viewer'} run={run} go={(m,id,v)=>{const o=advancedOperation(id);if(o&&o.roles.includes(role))go(m,id,v);}}/>}
 {selected&&<Editor key={selection?.seq} op={selected} role={role} initial={selection?.values??{}} run={run} go={go} context={context}/>}
 {legacy&&<ModulePanel module={module} role={role} run={run}/>}
 </section>;
}
