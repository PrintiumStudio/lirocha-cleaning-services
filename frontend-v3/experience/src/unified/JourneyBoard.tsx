import {Card,Button} from '../components';
import {journeys,companyCatalog} from './registry';
import type {CompanyHomeProps} from './contracts';
export function JourneyBoard({context,actor,go}:CompanyHomeProps){const allowed=companyCatalog(context,actor);return <section aria-label="Administrative journeys" className="unified-grid">{journeys.map(j=>{const ops=allowed.filter(o=>j.modules.includes(o.module));return ops.length?<Card key={j.title} title={j.title} description={j.description}><p>{ops.length} permitted actions</p><div className="unified-grid">{ops.filter(o=>j.title!=='Intelligence'||!o.write).slice(0,4).map(o=><Button key={o.id} variant="secondary" onClick={()=>go(o.module,o.id)}>{o.label}</Button>)}</div></Card>:null;})}</section>;}
