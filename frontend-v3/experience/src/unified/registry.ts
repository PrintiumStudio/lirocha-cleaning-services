import {allOperations} from '../workspace/advanced/registry';
import {navigation,type ModuleId} from '../workspace/navigation';
import {specs} from '../platform/registry';
import type {Actor,TenantContext} from '../workspace/contracts';
import type {Identity} from '../platform/session';
export const journeys:readonly {title:string;description:string;modules:readonly ModuleId[]}[]=[
 {title:'Sales and property',description:'Review leads, property profiles, quotes and booking proposals.',modules:['crm','home-dna','quote','booking']},
 {title:'Service and quality',description:'Plan service, review coverage, dispatch and quality records.',modules:['crm','logistics','coverage','tracking','governance','quality']},
 {title:'Business and learning',description:'Review finance, inventory and academy information.',modules:['finance','inventory','academy']},
 {title:'Enterprise and rentals',description:'Review enterprise accounts and rental readiness.',modules:['enterprise','airbnb']},
 {title:'Intelligence',description:'Read and preview only. No autonomous execution.',modules:['automation','smart-ai']}
];
export function companyCatalog(context:TenantContext,actor:Actor,query=''){
 const q=query.trim().toLowerCase();
 return context.active?allOperations.filter(o=>context.effective_modules.includes(o.module)&&o.roles.includes(actor.role)&&((navigation.find(n=>n.id===o.module)?.name??'')+' '+o.label).toLowerCase().includes(q)):[];
}
export function platformCatalog(identity:Identity){return specs.filter(s=>!s.write||identity.role==='admin');}
