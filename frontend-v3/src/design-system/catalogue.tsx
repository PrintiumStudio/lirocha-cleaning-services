import {useState} from 'react';
import {createRoot} from 'react-dom/client';
import {tokens} from './tokens';
import {Button,Link,Card,Input,Select,Toggle,Badge,SegmentedControl,Dialog,Status} from './primitives';
import './catalogue.css';

function Catalogue(){
 const [heavy,setHeavy]=useState(false),[size,setSize]=useState('M'),[email,setEmail]=useState(''),[actionStatus,setActionStatus]=useState('Ready for local preview.'),[actionError,setActionError]=useState(false),[formStatus,setFormStatus]=useState('Ready for form validation.'),[formError,setFormError]=useState(false);
 return <main className="lrds" id="catalogue">
 <header className="lrds-hero"><p>LI ROCHA CLEANING SERVICES / DESIGN SYSTEM</p><h1>Care for the spaces you call home.</h1><p>Component catalogue · isolated development preview</p><Badge>Stage 02</Badge></header>
 <div className="lrds-grid">
 <Card title="Brand palette"><div className="lrds-swatches">{Object.entries(tokens.color).map(([name,color])=><div key={name}><span style={{backgroundColor:color}} aria-hidden="true"/><strong>{name}</strong><code>{color}</code></div>)}</div></Card>
 <Card title="Actions"><div className="lrds-actions"><Button onClick={()=>{setActionError(false);setActionStatus('Primary action selected.')}}>Primary action</Button><Button variant="secondary" onClick={()=>{setActionError(false);setActionStatus('Secondary action selected.')}}>Secondary action</Button><Button variant="danger" onClick={()=>{setActionError(true);setActionStatus('Example error state.')}}>Error example</Button><Button disabled>Disabled</Button></div><Link href="#form-example">Explore form controls</Link><Status error={actionError}>{actionStatus}</Status></Card>
 <Card title="Room controls"><SegmentedControl label="Room size" options={['S','M','L']} value={size} onChange={setSize}/><Toggle label="Heavy" checked={heavy} onChange={setHeavy}/><Toggle label="Disabled switch" checked={false} onChange={()=>{}} disabled/><Status>Selected size: {size}; condition: {heavy?'Heavy':'Normal'}</Status></Card>
 <Card title="Form controls"><form id="form-example" noValidate onSubmit={e=>{e.preventDefault();const valid=/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);setFormError(!valid);setFormStatus(valid?'Example validated locally. No request sent.':'Enter a valid example email.');}}><Input label="Email address" type="email" value={email} onChange={e=>setEmail(e.currentTarget.value)} hint="Use fictional data only." error={formError?'Check the email address.':undefined}/><Select label="Cleaning type" defaultValue="Residential">{['Residential','Deep','Move in/out','Commercial'].map(s=><option key={s}>{s}</option>)}</Select><Input label="Disabled field" disabled value="Unavailable" readOnly/><Button type="submit">Validate example</Button><Status error={formError}>{formStatus}</Status></form></Card>
 <Card title="Dialog and status"><Dialog title="Preview details" trigger="Open dialog"><p>This is a local component example. No data is transmitted.</p></Dialog><p><Badge>Ready</Badge></p><Status>Example status message.</Status></Card>
 </div><footer>Internal development catalogue — not a public website release.</footer>
 </main>;
}
const root=document.getElementById('root');if(!root)throw new Error('Missing catalogue root');createRoot(root).render(<Catalogue/>);
