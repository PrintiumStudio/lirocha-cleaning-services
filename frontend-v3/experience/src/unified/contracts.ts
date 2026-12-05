import type {Actor,TenantContext,Overview} from '../workspace/contracts';
import type {HelenaPreview} from '../workspace/api';
import type {Jump} from '../workspace/advanced/ServiceFlow';
import type {Identity} from '../platform/session';
import type {Spec} from '../platform/registry';
export type CompanyHomeProps={context:TenantContext;actor:Actor;overview:Overview|null;helena:HelenaPreview|null;go:Jump};
export type PlatformHomeProps={identity:Identity;busy:boolean;select:(spec:Spec)=>void};
export function sumCounts(v:Record<string,number>|undefined):string{return v?String(Object.values(v).reduce((a,b)=>a+b,0)):'Not loaded';}
