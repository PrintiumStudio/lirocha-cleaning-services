import {useMemo,useState} from 'react';
import {Button,Card,Field,Metric} from '../../components';
import type {Actor,TenantContext,Overview} from '../contracts';
import {navigation} from '../navigation';
import {advancedOperations,allOperations} from './registry';
import type {Jump} from './ServiceFlow';
export function CommandCenter({context,actor,overview,go}:{context:TenantContext;actor:Actor;overview:Overview|null;go:Jump}){
 const [query,setQuery]=useState('');
 const matches=useMemo(()=>allOperations.filter(o=>context.effective_modules.includes(o.module)&&o.roles.includes(actor.role)&&((navigation.find(n=>n.id===o.module)?.name??'')+' '+o.label).toLowerCase().includes(query.trim().toLowerCase())),[context.effective_modules,actor.role,query]);
 const allowed=advancedOperations.filter(o=>context.effective_modules.includes(o.module)&&o.roles.includes(actor.role));
 const count=(r:Record<string,number>|undefined)=>r?Object.values(r).reduce((a,b)=>a+b,0):null;
 return <section className="adv-command"><div className="op-hero sy-card"><div><p className="eyebrow">ADVANCED ADMIN / 11D</p><h2>Command Center</h2><p>Search available actions, review company data and continue administrative work.</p></div></div>
 <div className="metric-grid ws-metrics"><Metric label="Leads" value={String(count(overview?.leads)??'—')} detail="All lead statuses" icon="grid"/><Metric label="Estimates" value={String(count(overview?.estimates)??'—')} detail="All estimate statuses" icon="chart"/><Metric label="Jobs" value={String(count(overview?.jobs)??'—')} detail="All job statuses" icon="briefcase"/><Metric label="Upcoming" value={String(overview?.upcoming??'—')} detail="Upcoming scheduled jobs" icon="clock"/></div>
 <Card title="Quick actions" description="Only licensed, role-appropriate actions appear. Each write requires its own confirmation."><div className="adv-action-grid">{allowed.filter(o=>['crm.estimate-create','crm.job-create','crm.schedule','governance.assign','quality.create','home-dna.create'].includes(o.id)).map(o=><Button key={o.id} variant="secondary" onClick={()=>go(o.module,o.id)}>{o.label}</Button>)}</div></Card>
 <Card title="Search modules and actions" description="Searches only the local action catalog, never records in other companies or unloaded pages."><Field label="Search authorized actions" type="search" value={query} onChange={e=>setQuery(e.target.value)}/><p className="muted">{matches.length} matching authorized actions</p><div className="adv-action-grid">{matches.map(o=><Button key={o.id} variant="secondary" onClick={()=>go(o.module,o.id)}>{navigation.find(n=>n.id===o.module)?.name} · {o.label}</Button>)}</div></Card>
 </section>;
}
