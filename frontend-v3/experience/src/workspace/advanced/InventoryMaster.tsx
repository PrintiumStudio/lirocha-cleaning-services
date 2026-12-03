import {Notice} from '../../components';
import type {AdvancedOperation} from './registry';
export function InventoryMaster({op}:{op:AdvancedOperation}){
 return op.module==='inventory'?<Notice title="Inventory master data only">Register catalog metadata, storage locations and suppliers. No stock movements, financial postings, purchasing or chemical-use instructions. Chemical records require an existing SDS reference.</Notice>:null;
}
