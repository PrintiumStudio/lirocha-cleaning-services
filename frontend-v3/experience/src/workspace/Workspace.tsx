import {useEffect,useRef,useState,useSyncExternalStore,type FormEvent,type ReactNode} from 'react';
import {Badge,Button,Card,Field,Icon,Notice} from '../components';
import type {Theme} from '../tokens';
import {Session} from './session';
import type {HelenaPreview} from './api';
import {navigation,groups,type Destination,type ModuleId} from './navigation';
import {Dashboard} from './Dashboard';

import type {ModuleProps} from './operations/controls';
import type {AdvancedProps,Selection} from './advanced/AdvancedPanel';
import type {Actor,TenantContext,Overview} from './contracts';
import type {Jump} from './advanced/ServiceFlow';
import {resolveOperation} from './advanced/registry';
export function Workspace({operational=false,advanced=false,unified=false,renderModule,renderAdvanced,renderCommand}:{operational?:boolean;advanced?:boolean;unified?:boolean;renderModule?:(props:ModuleProps&{module:ModuleId})=>ReactNode;renderAdvanced?:(props:AdvancedProps)=>ReactNode;renderCommand?:(props:{context:TenantContext;actor:Actor;overview:Overview|null;helena:HelenaPreview|null;go:Jump})=>ReactNode}={}){
 const [session]=useState(()=>new Session(operational,advanced,unified)),state=useSyncExternalStore(session.subscribe,session.getSnapshot);
 const [selection,setSelection]=useState<Selection|null>(null),selectionCounter=useRef(0);
 const [theme,setTheme]=useState<Theme>('dark'),[navOpen,setNavOpen]=useState(false);
 const [email,setEmail]=useState(''),[password,setPassword]=useState('');
 const heading=useRef<HTMLHeadingElement>(null),menu=useRef<HTMLButtonElement>(null),first=useRef<HTMLButtonElement>(null),pending=useRef(false);
 useEffect(()=>{document.documentElement.dataset.theme=theme;},[theme]);
 useEffect(()=>{
  session.start();
  const check=()=>{void session.refresh();};
  const visible=()=>{if(document.visibilityState==='visible')check();};
  const offline=()=>session.offline();
  window.addEventListener('focus',check);window.addEventListener('online',check);window.addEventListener('offline',offline);
  document.addEventListener('visibilitychange',visible);
  const timer=window.setInterval(check,30000);
  return ()=>{window.clearInterval(timer);window.removeEventListener('focus',check);window.removeEventListener('online',check);window.removeEventListener('offline',offline);document.removeEventListener('visibilitychange',visible);session.stop();};
 },[session]);
 useEffect(()=>{if(!state.busy&&pending.current){heading.current?.focus();pending.current=false;}},[state.busy,state.destination]);
 useEffect(()=>{if(navOpen)first.current?.focus();},[navOpen]);
 useEffect(()=>{if(state.phase!=='ready'){setNavOpen(false);pending.current=false;setPassword('');setSelection(null);}},[state.phase]);
 const context=state.context,actor=state.actor;
 const ready=state.phase==='ready'&&context&&actor;
 const identityScope=unified&&ready?context.organization_id+':'+actor.id+':'+actor.role+':'+context.effective_modules.join(','):'';
 useEffect(()=>{if(unified)setSelection(null);},[identityScope,unified]);
 const destination=navigation.find(n=>n.id===state.destination);
 const label=state.destination==='dashboard'?(unified?'Unified Workspace':advanced?'Command Center':'Dashboard'):destination?.name??'Dashboard';
 function changePage(id:Destination){if(advanced&&!session.canNavigate())return;setSelection(null);pending.current=true;setNavOpen(false);session.navigate(id);}
 const go:Jump=(module,id,values={})=>{if(!advanced||!context||!actor||!session.canNavigate()||!context.effective_modules.includes(module))return;const op=resolveOperation(id,true);if(op.module!==module||!op.roles.includes(actor.role))return;setSelection({id,values,seq:++selectionCounter.current});if(state.destination!==module){pending.current=true;setNavOpen(false);session.navigate(module);}};
 function closeNav(){setNavOpen(false);menu.current?.focus();}
 function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();const secret=password;setPassword('');void session.login(email.trim(),secret);}
 const themeButton=<Button variant="secondary" icon={theme==='dark'?'sun':'moon'} aria-label={theme==='dark'?'Switch to light theme':'Switch to dark theme'} onClick={()=>setTheme(t=>t==='dark'?'light':'dark')}>{theme==='dark'?'Light':'Dark'}</Button>;
 const wordmark=<div className="brand-lockup"><span className="brand-wordmark">SYNMERON<span>.</span></span><span className="brand-tagline">One Platform. Infinite Possibilities.</span></div>;
 if(!ready)return <div className="ws-login-page" data-theme={theme}>
  <a className="skip-link" href="#main">Skip to content</a><header className="ws-login-top">{wordmark}{themeButton}</header>
  <main id="main" tabIndex={-1} className="ws-login-main"><section className="ws-login-copy"><p className="eyebrow">PRIVATE WORKSPACE / {unified?'11F':advanced?'11D':operational?'11C':'11B'}</p><h1>Connect to your company.</h1><p className="muted">One independent workspace per company. Access is verified against the existing SYNMERON tenant guard.</p><div className="ws-login-features"><span><Icon name="shield"/> Independent tenant access</span><span><Icon name="clock"/> Temporary session</span><span><Icon name="layers"/> Licensed module navigation</span></div></section>
  <Card className="ws-signin" title={context?.branding.name??'Company sign in'} description="Private laboratory only. No production connection.">
   {context&&<div className="ws-identity-preview"><span className="ws-monogram">{context.branding.monogram}</span><div><strong>{context.branding.name}</strong><p className="muted">{context.branding.tagline}</p></div></div>}
   <div role="status" className="ws-message">{state.message}</div>
   {(state.phase==='signed-out'||state.phase==='authenticating')&&context?.active?<form onSubmit={submit} className="sy-form">
    <Field label="Email" type="email" required autoComplete="username" maxLength={254} value={email} onChange={e=>setEmail(e.target.value)} disabled={state.busy}/>
    <Field label="Password" type="password" required autoComplete="current-password" maxLength={72} value={password} onChange={e=>setPassword(e.target.value)} disabled={state.busy}/>
    <Button type="submit" icon="arrow" disabled={state.busy}>Sign in</Button>
   </form>:<Notice tone={state.phase==='blocked'?'warning':'info'} title={state.phase==='blocked'?'Access blocked':state.busy?'Checking connection':'Connection unavailable'}>Private operational values are never displayed without a verified session.</Notice>}
   <Button variant="secondary" icon="shield" disabled={state.busy} onClick={()=>void session.refresh(true)}>Check access</Button>
  </Card></main><footer className="ws-login-footer">SYNMERON · Private integration laboratory · {unified?'11F':advanced?'11D':operational?'11C':'11B'}</footer></div>;
 return <div className="app-shell ws-app" data-theme={theme} onKeyDown={e=>{if(e.key==='Escape'&&navOpen){e.preventDefault();closeNav();}}}>
  <a href="#main" className="skip-link">Skip to content</a>
  <aside className={'sidebar ws-sidebar'+(navOpen?' sidebar-open':'')} aria-label="Company workspace navigation">
   {wordmark}<div className="workspace-label"><span className="ws-monogram">{context.branding.monogram}</span><div><strong>{context.branding.name}</strong><small>Plan: {context.plan_id}</small></div></div>
   <nav aria-label="Module navigation" className="nav-items">
    <button type="button" ref={first} className={'nav-button'+(state.destination==='dashboard'?' active':'')} aria-current={state.destination==='dashboard'?'page':undefined} disabled={state.busy} onClick={()=>changePage('dashboard')}><Icon name="grid"/> {unified?'Unified Workspace':advanced?'Command Center':'Dashboard'}</button>
    {groups.map(group=>{const items=navigation.filter(n=>n.group===group&&context.effective_modules.includes(n.id));return items.length?<div className="ws-nav-group" key={group}><p className="nav-caption">{group}</p>{items.map(n=><button key={n.id} type="button" className={'nav-button'+(state.destination===n.id?' active':'')} aria-current={state.destination===n.id?'page':undefined} disabled={state.busy} onClick={()=>changePage(n.id)}><Icon name={n.icon}/><span>{n.name}</span></button>)}</div>:null;})}
   </nav><div className="sidebar-bottom"><Badge tone="info">Private lab</Badge><p>{context.effective_modules.length} licensed modules</p></div>
  </aside>
  <div className="main-shell">
   <header className="topbar ws-topbar"><div className="topbar-start"><button type="button" className="icon-button mobile-menu" ref={menu} aria-label={navOpen?'Close navigation':'Open navigation'} aria-expanded={navOpen} onClick={()=>navOpen?closeNav():setNavOpen(true)}><Icon name={navOpen?'close':'menu'}/></button><span className="crumb">Workspace <Icon name="chevron" size={14}/> <strong>{label}</strong></span></div><div className="topbar-actions">{themeButton}<Button variant="secondary" icon="close" onClick={()=>void session.logout()}>Sign out</Button></div></header>
   <main id="main" className="main-content" tabIndex={-1}><div className="page-heading"><div><p className="eyebrow">SYNMERON EXPERIENCE</p><h1 ref={heading} tabIndex={-1}>{label}</h1></div><div className="actions"><Badge tone={state.busy?'warning':'success'}>{state.busy?'Checking':'Verified session'}</Badge><Button variant="secondary" icon="shield" disabled={state.busy} onClick={()=>void session.refresh(true)}>Refresh access</Button></div></div>
    <div role="status" className="sr-only">{state.message}</div>
    {state.busy?<Notice tone="info" title="Verifying access">Operational values are hidden while access is checked.</Notice>:state.destination==='dashboard'?(advanced&&renderCommand?renderCommand({context,actor,overview:state.overview,helena:state.helena,go}):<Dashboard context={context} actor={actor} overview={state.overview} updated={state.updated} busy={state.busy}/>):advanced&&renderAdvanced?renderAdvanced({module:state.destination,role:actor.role,context,selection,go,run:(id,values,confirmed)=>session.runOperation(id,values,confirmed)}):operational&&renderModule?renderModule({module:state.destination,role:actor.role,run:(id,values,confirmed)=>session.runOperation(id,values,confirmed)}):<Card title={label} description="Module is licensed for this organization."><Notice tone="info" title="Module workspace pending">The operational interface will be implemented in a later approved stage. No module actions are enabled here.</Notice><Button variant="secondary" onClick={()=>changePage('dashboard')}>Back to dashboard</Button></Card>}
    <footer className="footer"><span>SYNMERON · One Platform. Infinite Possibilities.</span><span>Private integration laboratory · {unified?'11F':advanced?'11D':operational?'11C':'11B'}</span></footer>
   </main>
  </div>
 </div>;
}
