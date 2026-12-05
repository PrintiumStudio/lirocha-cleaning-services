import {Card,Metric} from '../components';
import {AccessSummary} from './AccessSummary';
import {ActionCatalog} from './ActionCatalog';
import {JourneyBoard} from './JourneyBoard';
import {sumCounts,type CompanyHomeProps} from './contracts';
export function UnifiedCommand(props:CompanyHomeProps){const {overview}=props;return <section className="unified-home" aria-label="Unified company administration"><Card title="Unified administrative experience" description="Work in the verified company only. Every write uses the existing review and confirmation workflow."><p>Separate company and platform access.</p></Card><div className="metric-grid ws-metrics"><Metric label="Leads" value={sumCounts(overview?.leads)} detail="All lead statuses" icon="grid"/><Metric label="Clients" value={String(overview?.clients??'Not loaded')} detail="Current overview" icon="briefcase"/><Metric label="Estimates" value={sumCounts(overview?.estimates)} detail="All estimate statuses" icon="chart"/><Metric label="Jobs" value={sumCounts(overview?.jobs)} detail="All job statuses" icon="briefcase"/><Metric label="Upcoming" value={String(overview?.upcoming??'Not loaded')} detail="Scheduled jobs" icon="clock"/></div>{props.helena&&<HelenaCard preview={props.helena}/>}<AccessSummary {...props}/><JourneyBoard {...props}/><ActionCatalog {...props}/><p>Quote and booking proposals are not service authorizations. No automatic transactions.</p></section>;}

function HelenaCard({preview}:{preview:NonNullable<CompanyHomeProps['helena']>}){
 return <Card title="HELENA Command Center" description="Read-only pilot · Synthetic data">
  <dl><dt>Sample leads</dt><dd>{preview.summary.leads}</dd><dt>Sample jobs</dt><dd>{preview.summary.jobs}</dd></dl>
  <h3>Alerts</h3><ul>{preview.alerts.map(alert=><li key={alert}>{alert}</li>)}</ul>
  <h3>Source validity</h3><ul>{preview.sources.map(source=><li key={source.name}>
   {source.name}: {source.status==='current'&&source.expires_at?<time dateTime={source.expires_at}>valid until {source.expires_at}</time>:'unavailable'}
  </li>)}</ul>
 </Card>;
}
