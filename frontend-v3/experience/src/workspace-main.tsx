import {StrictMode} from 'react';
import {createRoot} from 'react-dom/client';
import {Workspace} from './workspace/Workspace';
import './theme.css';
import './workspace/workspace.css';
const root=document.getElementById('root');
if(!root)throw Error('Missing workspace root');
createRoot(root).render(<StrictMode><Workspace/></StrictMode>);
