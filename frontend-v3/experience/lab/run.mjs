import {spawn} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import {createHash} from 'node:crypto';
import {readFile,readdir} from 'node:fs/promises';
import {join} from 'node:path';
import {startGateway,loopback} from './gateway.mjs';
import {startPlatformGateway} from './platform-gateway.mjs';
const cwd=fileURLToPath(new URL('../..',import.meta.url));
const dist=join(cwd,'experience/dist');
const E=process.env;
function run(args,env=E){return new Promise((resolve,reject)=>{const child=spawn(process.execPath,args,{cwd,env,stdio:'inherit'});child.once('error',reject);child.once('exit',(code,signal)=>code===0&&!signal?resolve():reject(Error('Mandatory workspace command failed')));});}
const sources=['LR_TENANT_A_URL','LR_TENANT_B_URL','LR_PLATFORM_URL'].map(k=>loopback(E[k]));
if(new Set(sources).size!==3)throw Error('Distinct tenant and platform gateways required');
for(const k of ['LR_OWNER_PW','LR_STAFF_PW','LR_VIEWER_PW','LR_TENANT_B_PW','LR_PLATFORM_PW','LR_TENANT_A_ID','LR_TENANT_A_LICENSE'])if(!E[k])throw Error('Missing disposable fixture configuration: '+k);
let a,b,p;
try{
 await run(['node_modules/typescript/bin/tsc','-p','experience/tsconfig.json']);
 await run(['node_modules/vite/bin/vite.js','build','--config','experience/vite.config.ts']);
 const files=['index.html','workspace.html','operational.html','advanced.html','platform.html','unified-company.html','unified-platform.html',...(await readdir(join(dist,'assets'))).sort().map(n=>'assets/'+n)];
 for(const name of files){const hash=createHash('sha256').update(await readFile(join(dist,name))).digest('hex');console.log('11B build SHA256 '+hash+' '+name);}
 a=await startGateway(sources[0],dist);b=await startGateway(sources[1],dist);
 if(new Set([...sources,a.origin,b.origin]).size!==5)throw Error('Workspace origins must be distinct');
 await run(['node_modules/@playwright/test/cli.js','test','--config=experience/playwright.workspace.config.ts','--reporter=line'],{...E,SYNMERON_WORKSPACE_A:a.origin,SYNMERON_WORKSPACE_B:b.origin});
 console.log('SYNMERON Experience 11B real tenant workspace: PASS');
 await Promise.all([a.close(),b.close()]);a=undefined;b=undefined;
 a=await startGateway(sources[0],dist,true);b=await startGateway(sources[1],dist,true);
 if(new Set([...sources,a.origin,b.origin]).size!==5)throw Error('Operational origins must be distinct');
 await run(['node_modules/@playwright/test/cli.js','test','--config=experience/playwright.operations.config.ts','--reporter=line'],{...E,SYNMERON_WORKSPACE_A:a.origin,SYNMERON_WORKSPACE_B:b.origin});
 console.log('SYNMERON Experience 11C real tenant operations: PASS');
 await Promise.all([a.close(),b.close()]);a=undefined;b=undefined;
 a=await startGateway(sources[0],dist,'advanced');b=await startGateway(sources[1],dist,'advanced');
 if(new Set([...sources,a.origin,b.origin]).size!==5)throw Error('Advanced origins must be distinct');
 await run(['node_modules/@playwright/test/cli.js','test','--config=experience/playwright.advanced.config.ts','--reporter=line'],{...E,SYNMERON_WORKSPACE_A:a.origin,SYNMERON_WORKSPACE_B:b.origin});
 console.log('SYNMERON Experience 11D real tenant advanced administration: PASS');
 await Promise.all([a.close(),b.close()]);a=undefined;b=undefined;
 p=await startPlatformGateway(sources[2],dist);
 if(new Set([...sources,p.origin]).size!==4)throw Error('Platform origin must be distinct');
 await run(['node_modules/@playwright/test/cli.js','test','--config=experience/playwright.platform.config.ts','--reporter=line'],{...E,SYNMERON_PLATFORM:p.origin});
 console.log('SYNMERON Experience 11E real control plane: PASS');
 await p.close();p=undefined;
 a=await startGateway(sources[0],dist,'unified');b=await startGateway(sources[1],dist,'unified');p=await startPlatformGateway(sources[2],dist,true);
 if(new Set([...sources,a.origin,b.origin,p.origin]).size!==6)throw Error('Unified origins must be distinct');
 await run(['node_modules/@playwright/test/cli.js','test','--config=experience/playwright.unified.config.ts','--reporter=line'],{...E,SYNMERON_WORKSPACE_A:a.origin,SYNMERON_WORKSPACE_B:b.origin,SYNMERON_PLATFORM:p.origin});
 console.log('SYNMERON Experience 11F unified administration: PASS');

}finally{await Promise.all([a?.close(),b?.close(),p?.close()]);}
