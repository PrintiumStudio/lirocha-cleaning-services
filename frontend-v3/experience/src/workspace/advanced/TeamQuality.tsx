import {Notice} from '../../components';
import type {AdvancedOperation} from './registry';
export function TeamQuality({op}:{op:AdvancedOperation}){
 if(op.module==='quality')return <Notice title="Inspection controls">Use the existing inspection checklist and item keys. Assess, verify and finalize only. A correction must already be claimed by the authorized professional before verification. No publication or evidence upload.</Notice>;
 if(op.module==='governance')return <Notice title="Team controls">Check current team details and assignments before changing records. The server rejects inactive teams and conflicting assignments. The active-state check does not detect every simultaneous edit to names or roles.</Notice>;
 return null;
}
