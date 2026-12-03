import {Button,Card,Notice} from '../../components';
import type {RecordData} from '../operations/schemas';
import type {AdvancedOperation} from './registry';
export function QuoteBooking({op,preview,busy,review}:{op:AdvancedOperation;preview:RecordData|null;busy:boolean;review:()=>void}){
 if(!op.preview)return null;
 return <Card title="Server review required" description="Review the calculation before enabling confirmation. Any field change clears the review. The same inputs are checked again before saving.">
 <Notice title={op.module==='booking'?'Proposal only':'Quote snapshot only'}>This does not authorize a booking, payment, live traffic or customer notification.</Notice>
 <Button variant="secondary" disabled={busy} onClick={review}>Review server preview</Button>
 {preview&&<div className="adv-review" data-testid="review-evidence"><strong>Current server preview reviewed</strong><p className="muted">The returned values appear in the review result below. Review is bound to these exact inputs.</p></div>}
 </Card>;
}
