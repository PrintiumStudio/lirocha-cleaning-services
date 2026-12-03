import type {ModuleId} from '../navigation';
import {Card,Notice} from '../../components';
import type {ModuleProps} from './controls';
import {CRM} from './modules/CRM';
import {HomeDNA} from './modules/HomeDNA';
import {SmartQuote} from './modules/SmartQuote';
import {SmartBooking} from './modules/SmartBooking';
import {Logistics} from './modules/Logistics';
import {Coverage} from './modules/Coverage';
import {Tracking} from './modules/Tracking';
import {Quality} from './modules/Quality';
import {Finance} from './modules/Finance';
import {Governance} from './modules/Governance';
import {Inventory} from './modules/Inventory';
import {Academy} from './modules/Academy';
import {Airbnb} from './modules/Airbnb';
import {Enterprise} from './modules/Enterprise';
import {Automation} from './modules/Automation';
import {SmartAI} from './modules/SmartAI';
const screens={crm:CRM,'home-dna':HomeDNA,quote:SmartQuote,booking:SmartBooking,logistics:Logistics,coverage:Coverage,tracking:Tracking,quality:Quality,finance:Finance,governance:Governance,inventory:Inventory,academy:Academy,airbnb:Airbnb,enterprise:Enterprise,automation:Automation,'smart-ai':SmartAI} as const;
export function ModulePanel({module,...props}:ModuleProps&{module:ModuleId}){
 if(module==='customer-portal'||module==='professional-portal')return <Card title="Portal workspace"><Notice title="Reserved for 11D">Separate portal credentials and interfaces are not enabled in this administrative workspace.</Notice></Card>;
 const Screen=screens[module];return <Screen key={module} {...props}/>;
}
