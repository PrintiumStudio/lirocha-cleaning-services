import {useEffect,useState,useRef,type FormEvent} from 'react';
import {brand,scale,segments,plans,moduleNames,type Theme} from './tokens';
import {Badge,Button,Card,Dialog,EmptyState,Field,Icon,Metric,Notice,SelectField,type Glyph} from './components';

const sections=[{id:'overview',name:'Overview',icon:'grid'},{id:'foundation',name:'Foundations',icon:'layers'},{id:'components',name:'Components',icon:'settings'},{id:'catalog',name:'Module catalog',icon:'briefcase'}] as const satisfies readonly {id:string;name:string;icon:Glyph}[];
type Section=typeof sections[number]['id'];
const sampleRows=[{id:'DEMO-104',name:'Sample cleaning visit',module:'Smart Booking',status:'Scheduled',tone:'info'},{id:'DEMO-105',name:'Sample quote review',module:'Smart Quote',status:'Review',tone:'warning'},{id:'DEMO-106',name:'Sample quality check',module:'Quality',status:'Complete',tone:'success'}] as const;
function TablePreview(){
 const [query,setQuery]=useState('');
 const rows=sampleRows.filter(r=>Object.values(r).join(' ').toLowerCase().includes(query.toLowerCase().trim()));
 return <Card title="Operations table" description="Synthetic rows for component review. No live company data.">
  <Field label="Filter sample records" value={query} onChange={e=>setQuery(e.target.value)} placeholder="Search by name or module" type="search"/>
  <div className="table-scroll" tabIndex={0} role="region" aria-label="Sample operations table">
   <table><caption className="sr-only">Illustrative operations</caption><thead><tr><th scope="col">Record</th><th scope="col">Module</th><th scope="col">Status</th></tr></thead>
   <tbody>{rows.map(row=><tr key={row.id}><td><strong>{row.name}</strong><small>{row.id}</small></td><td>{row.module}</td><td><Badge tone={row.tone}>{row.status}</Badge></td></tr>)}</tbody></table>
  </div>
  {!rows.length&&<EmptyState title="No matching samples" action={<Button variant="secondary" onClick={()=>setQuery('')}>Clear filter</Button>}>Change the filter to review the sample rows.</EmptyState>}
  <p className="muted table-count" role="status">{rows.length} of {sampleRows.length} sample records</p>
 </Card>;
}
function FormPreview(){
 const [name,setName]=useState(''),[segment,setSegment]=useState('cleaning'),[error,setError]=useState(''),[message,setMessage]=useState('');
 function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();setMessage('');if(name.trim().length<2){setError('Enter at least two characters.');return;}setError('');setMessage('Preview validated locally. Nothing was sent or saved.');}
 function clear(){setName('');setSegment('cleaning');setError('');setMessage('');}
 return <Card title="Form controls" description="Validation and selection in a local-only example."><form noValidate onSubmit={submit} className="sy-form">
  <Field label="Sample workspace name" required maxLength={80} value={name} error={error} hint="Use a fictional name." onChange={e=>{setName(e.target.value);setError('');setMessage('');}} placeholder="Example workspace"/>
  <SelectField label="Example segment" value={segment} onChange={e=>{setSegment(e.target.value);setMessage('');}}>{segments.map(s=><option key={s.id} value={s.id} disabled={!s.available}>{s.name}{!s.available?' — planned':''}</option>)}</SelectField>
  <div className="actions"><Button type="submit">Validate preview</Button><Button variant="secondary" onClick={clear}>Reset</Button></div>
  <div role="status">{message&&<Notice tone="success" title="Local validation passed">{message}</Notice>}</div>
 </form></Card>;
}
function Foundation(){
 return <><div className="section-heading"><div><p className="eyebrow">01 / Foundation</p><h2>Visual foundations</h2><p className="muted">Brand direction and semantic design tokens for web and future native adapters.</p></div></div>
  <div className="section-grid"><Card title="Brand palette" description="Approved direction; original artwork remains separate."><div className="swatches">{Object.entries(brand).map(([key,value])=><div className="swatch" key={key}><div className={'sample-color color-'+key} aria-hidden="true"/><strong>{key}</strong><code>{value}</code></div>)}</div></Card>
  <Card title="Typography & spacing" description="System typefaces. No remote fonts."><div className="type-sample"><strong className="type-display">Infinite possibilities.</strong><span className="type-section">Section heading</span><p>Body text for clear operational workflows and dense information.</p><small className="muted">Supporting label / metadata</small></div><div className="space-labels" aria-label="Spacing scale">{scale.space.map(v=><span key={v}>{v}px</span>)}</div></Card></div>
 </>;
}
function Components({onDialog}:{onDialog:()=>void}){
 return <><div className="section-heading"><div><p className="eyebrow">02 / Components</p><h2>Component library</h2><p className="muted">Accessible states, controls, responsive data and feedback.</p></div></div>
 <div className="section-grid"><Card title="Actions & states" description="Hierarchy, accessible labels and non-color status indicators."><div className="actions"><Button onClick={onDialog} icon="arrow">Open preview</Button><Button variant="secondary" onClick={onDialog}>Secondary</Button><Button variant="ghost" onClick={onDialog}>Ghost</Button><Button variant="danger" onClick={onDialog}>Destructive example</Button><Button disabled>Unavailable</Button></div><div className="badge-row"><Badge tone="success">Ready</Badge><Badge tone="warning">Pending</Badge><Badge tone="danger">Blocked</Badge><Badge tone="info">Information</Badge></div><Notice tone="warning" title="Review required">Demonstration only. No action affects a company.</Notice></Card><FormPreview/></div>
 <TablePreview/></>;
}
function Catalog(){
 return <><div className="section-heading"><div><p className="eyebrow">03 / Catalog</p><h2>Modular platform</h2><p className="muted">Reference catalog from the 10O design. No organization is connected.</p></div><Badge>Reference only</Badge></div>
 <div className="segment-grid">{segments.map(s=><Card key={s.id} className="segment-card"><div className="metric-head"><span className="metric-icon"><Icon name="briefcase"/></span><Badge tone={s.available?'success':'neutral'}>{s.available?'10O lab vertical':'Planned'}</Badge></div><h3>{s.name}</h3><p className="muted">{s.description}</p></Card>)}</div>
 <Card title="Module reference" description="18 homologated module families. Entitlements will be read from Tenant Guard in 11B."><div className="module-grid">{moduleNames.map(n=><span key={n} className="module-chip"><Icon name="layers" size={16}/>{n}</span>)}</div></Card>
 <Card title="Plan reference" description="Seat limits from the seeded 10O catalog; no live billing or enrollment."><div className="plan-grid">{plans.map(p=><div className="plan" key={p.name}><strong>{p.name}</strong><span className="plan-number">{p.seats}</span><small className="muted">Administrative seats</small></div>)}</div></Card>
 </>;
}
function Overview({navigate}:{navigate:(id:Section)=>void}){
 return <><section className="hero sy-card"><div><div className="eyebrow hero-label"><span className="status-dot"/> EXPERIENCE / 11A</div><h2>One platform.<br/>Infinite possibilities.</h2><p>A unified visual language for modular service operations. Review the foundations, interactive components and platform catalog before connecting any data.</p><div className="actions"><Button icon="arrow" onClick={()=>navigate('components')}>Explore components</Button><Button variant="secondary" onClick={()=>navigate('foundation')}>View foundations</Button></div></div><div className="hero-art" aria-hidden="true"><div className="art-ring art-outer"/><div className="art-ring art-inner"/><div className="art-center"><Icon name="layers" size={48}/></div><span className="art-node node-a"><Icon name="grid"/></span><span className="art-node node-b"><Icon name="chart"/></span><span className="art-node node-c"><Icon name="shield"/></span><span className="art-node node-d"><Icon name="briefcase"/></span></div></section>
 <div className="section-heading"><div><p className="eyebrow">DESIGN SYSTEM / AT A GLANCE</p><h2>Platform foundations</h2></div></div>
 <div className="metric-grid"><Metric label="Module families" value="18" detail="10O catalog reference" icon="layers"/><Metric label="Industry segments" value="6" detail="1 lab vertical · 5 planned" icon="briefcase"/><Metric label="Initial plans" value="4" detail="Reference seat limits" icon="chart"/><Metric label="Data connections" value="0" detail="Isolated design laboratory" icon="shield"/></div>
 <div className="section-grid overview-bottom"><Card title="A system built to scale" description="Reusable visual primitives, separated from the existing working applications."><div className="feature-lines">{[{title:'Semantic themes',detail:'Dark and light, with explicit contrast targets.',icon:'sun' as const},{title:'Responsive components',detail:'Keyboard accessible across viewport sizes.',icon:'grid' as const},{title:'Protected Core',detail:'No API calls, accounts, database access or deployments.',icon:'shield' as const}].map(x=><div key={x.title} className="feature-line"><span className="metric-icon"><Icon name={x.icon}/></span><div><strong>{x.title}</strong><p className="muted">{x.detail}</p></div></div>)}</div></Card>
 <Card title="Phase boundaries" description="Current scope and future work"><Notice title="11A · Design only" tone="info">Theme, typography, buttons, cards, forms, dialog, tables and layout primitives.</Notice><Notice title="11B+ · Not connected" tone="warning">Authentication, live modules, tenant licensing, native Android and commercial release require separate integration and approval.</Notice></Card></div></>;
}
export function App(){
 const [theme,setTheme]=useState<Theme>('dark'),[section,setSection]=useState<Section>('overview'),[navOpen,setNavOpen]=useState(false),[dialogOpen,setDialogOpen]=useState(false);
 const heading=useRef<HTMLHeadingElement>(null),menu=useRef<HTMLButtonElement>(null),firstNav=useRef<HTMLButtonElement>(null),pendingFocus=useRef(false);
 useEffect(()=>{document.documentElement.dataset.theme=theme;},[theme]);
 useEffect(()=>{if(pendingFocus.current){heading.current?.focus();pendingFocus.current=false;}},[section]);
 useEffect(()=>{if(navOpen)firstNav.current?.focus();},[navOpen]);
 function navigate(id:Section){setNavOpen(false);if(id===section){heading.current?.focus();return;}pendingFocus.current=true;setSection(id);}
 function closeNav(){setNavOpen(false);menu.current?.focus();}
 return <div className="app-shell" data-theme={theme} onKeyDown={e=>{if(e.key==='Escape'&&navOpen&&!dialogOpen){e.preventDefault();closeNav();}}}>
 <a href="#main" className="skip-link">Skip to content</a>
 <aside className={'sidebar'+(navOpen?' sidebar-open':'')} aria-label="Design workspace navigation">
  <div className="brand-lockup"><span className="brand-wordmark">SYNMERON<span>.</span></span><span className="brand-tagline">One Platform. Infinite Possibilities.</span></div>
  <div className="workspace-label"><div className="workspace-symbol"><Icon name="layers"/></div><div><strong>Experience</strong><small>Design system / 11A</small></div></div>
  <nav aria-label="Design sections" className="nav-items"><p className="nav-caption">DESIGN LAB</p>{sections.map((s,i)=><button key={s.id} ref={i===0?firstNav:undefined} type="button" aria-current={section===s.id?'page':undefined} className={'nav-button'+(section===s.id?' active':'')} onClick={()=>navigate(s.id)}><Icon name={s.icon}/><span>{s.name}</span>{section===s.id&&<span className="nav-active-dot" aria-hidden="true"/>}</button>)}</nav>
  <div className="sidebar-bottom"><Badge tone="info">Private design lab</Badge><p>No tenant or production connection.</p><span className="muted">SYNMERON / 11A</span></div>
 </aside>
 <div className="main-shell">
  <header className="topbar"><div className="topbar-start"><button type="button" className="icon-button mobile-menu" ref={menu} aria-label={navOpen?'Close navigation':'Open navigation'} aria-expanded={navOpen} onClick={()=>navOpen?closeNav():setNavOpen(true)}><Icon name={navOpen?'close':'menu'}/></button><span className="crumb">Experience <Icon name="chevron" size={14}/> <strong>{sections.find(s=>s.id===section)?.name}</strong></span></div><div className="topbar-actions"><span className="private-label"><Icon name="shield" size={16}/> LAB ONLY</span><Button variant="secondary" icon={theme==='dark'?'sun':'moon'} onClick={()=>setTheme(t=>t==='dark'?'light':'dark')} aria-label={theme==='dark'?'Switch to light theme':'Switch to dark theme'}>{theme==='dark'?'Light':'Dark'}</Button></div></header>
  <main id="main" className="main-content" tabIndex={-1}><div className="page-heading"><div><p className="eyebrow">SYNMERON EXPERIENCE</p><h1 ref={heading} tabIndex={-1}>{sections.find(s=>s.id===section)?.name}</h1></div><Badge tone="neutral">Design preview</Badge></div>
  {section==='overview'?<Overview navigate={navigate}/>:section==='foundation'?<Foundation/>:section==='components'?<Components onDialog={()=>setDialogOpen(true)}/>:<Catalog/>}
  <footer className="footer"><span>SYNMERON · One Platform. Infinite Possibilities.</span><span>Private design candidate · 11A</span></footer></main>
 </div>
 <Dialog title="Component dialog preview" open={dialogOpen} onClose={()=>setDialogOpen(false)}><Notice tone="info" title="No operation will run">This modal demonstrates keyboard focus, Escape and confirmation patterns only.</Notice><div className="actions dialog-actions"><Button variant="secondary" onClick={()=>setDialogOpen(false)}>Cancel</Button><Button onClick={()=>setDialogOpen(false)}>Close preview</Button></div></Dialog>
 </div>;
}
