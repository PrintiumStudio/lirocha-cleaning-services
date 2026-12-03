import type {Glyph} from '../components';
export const navigation=[
 {id:'crm',name:'CRM',group:'Workspace',icon:'grid'},
 {id:'home-dna',name:'Home DNA',group:'Workspace',icon:'layers'},
 {id:'quote',name:'Smart Quote',group:'Operations',icon:'chart'},
 {id:'booking',name:'Smart Booking',group:'Operations',icon:'clock'},
 {id:'logistics',name:'Smart Logistics',group:'Operations',icon:'arrow'},
 {id:'coverage',name:'Service Coverage',group:'Operations',icon:'grid'},
 {id:'tracking',name:'Live Tracking',group:'Operations',icon:'clock'},
 {id:'customer-portal',name:'Customer Portal',group:'People & Quality',icon:'briefcase'},
 {id:'professional-portal',name:'Professional Portal',group:'People & Quality',icon:'briefcase'},
 {id:'quality',name:'Quality',group:'People & Quality',icon:'check'},
 {id:'academy',name:'Academy',group:'People & Quality',icon:'layers'},
 {id:'finance',name:'Finance',group:'Business',icon:'chart'},
 {id:'governance',name:'Governance',group:'Business',icon:'shield'},
 {id:'inventory',name:'Inventory',group:'Business',icon:'layers'},
 {id:'airbnb',name:'Airbnb',group:'Business',icon:'briefcase'},
 {id:'enterprise',name:'Enterprise',group:'Business',icon:'briefcase'},
 {id:'automation',name:'Automation',group:'Intelligence',icon:'settings'},
 {id:'smart-ai',name:'Smart AI',group:'Intelligence',icon:'spark'},
] as const satisfies readonly {id:string;name:string;group:string;icon:Glyph}[];
export type ModuleId=typeof navigation[number]['id'];
export type Destination='dashboard'|ModuleId;
export const moduleIds:readonly ModuleId[]=navigation.map(n=>n.id);
export const groups=[...new Set(navigation.map(n=>n.group))];
export function isModule(v:unknown):v is ModuleId{return typeof v==='string'&&moduleIds.includes(v as ModuleId);}
export function allowedDestination(id:Destination,active:boolean,modules:readonly ModuleId[]):boolean{return active&&(id==='dashboard'||modules.includes(id));}
