import {Card,Button} from '../../components';
import type {FormValues,RecordData} from '../operations/schemas';
import type {ModuleId} from '../navigation';
export type Jump=(module:ModuleId,id:string,values?:FormValues)=>void;
export function ServiceFlow({id,result,values,go,allowed}:{id:string;result:RecordData;values:FormValues;go:Jump;allowed:(m:ModuleId,id:string)=>boolean}){
 const next:string=String(result.id??values.id??'');
 const links:{label:string;module:ModuleId;id:string;values:FormValues}[]=[];
 if(id==='crm.create')links.push({label:'Prepare lead contact',module:'crm',id:'crm.transition',values:{id:next,expected_status:'new',status:'contacted'}});
 if(id==='crm.transition'&&result.status==='contacted')links.push({label:'Prepare client conversion',module:'crm',id:'crm.convert',values:{id:next}});
 if(id==='crm.convert'&&result.client_id)links.push({label:'Prepare property profile',module:'home-dna',id:'home-dna.create',values:{client_id:String(result.client_id)}});
 if(id==='crm.estimate-create')links.push({label:'Review estimate status',module:'crm',id:'crm.estimate-transition',values:{id:next,expected_status:'draft',status:'requested'}});
 if(id==='crm.estimate-transition'&&result.status==='requested')links.push({label:'Review estimate acceptance',module:'crm',id:'crm.estimate-transition',values:{id:next,expected_status:'requested',status:'accepted'}});
 if(id==='crm.estimate-transition'&&result.status==='accepted')links.push({label:'Prepare service job',module:'crm',id:'crm.job-create',values:{estimate_id:next}});
 if(id==='crm.job-create')links.push({label:'Prepare schedule',module:'crm',id:'crm.schedule',values:{id:next,expected_status:'pending'}});
 if(id==='crm.schedule'){links.push({label:'Prepare team assignment',module:'governance',id:'governance.assign',values:{job_id:next}});links.push({label:'Review service status',module:'crm',id:'crm.job-transition',values:{id:next,expected_status:'scheduled',status:'active'}});}
 if(id==='home-dna.create'||id==='home-dna.revise')links.push({label:'Prepare quote',module:'quote',id:'quote.save',values:{property_id:next,property_revision:String(result.revision)}});
 if(id==='quote.save')links.push({label:'Prepare booking proposal',module:'booking',id:'booking.save',values:{quote_id:next}});
 if(id==='booking.save')links.push({label:'Review cancellation',module:'booking',id:'booking.cancel',values:{id:next}});
 if(id==='quality.create')links.push({label:'Prepare assessment',module:'quality',id:'quality.event',values:{inspection_id:next}});
 const permitted=links.filter(x=>allowed(x.module,x.id));if(!permitted.length)return null;
 return <Card title="Continue workflow" description="Prepare the next step from the confirmed record. Nothing is submitted automatically."><div className="actions">{permitted.map(x=><Button key={x.id} variant="secondary" onClick={()=>go(x.module,x.id,x.values)}>{x.label}</Button>)}</div></Card>;
}
