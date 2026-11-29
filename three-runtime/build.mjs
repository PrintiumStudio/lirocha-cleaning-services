import { build } from '../frontend-v3/node_modules/vite/dist/node/index.js';
import { readFile, mkdir, copyFile, rm, stat } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';
import { REVISION } from 'three';
const root = fileURLToPath(new URL('.', import.meta.url));
const out = resolve(root,'out/public/assets/three/r187');
const pkg = JSON.parse(await readFile(resolve(root,'node_modules/three/package.json'),'utf8'));
if (pkg.version !== '0.187.0' || REVISION !== '187') throw Error('Unexpected Three revision');
await rm(resolve(root,'out'),{recursive:true,force:true});
await build({root,configFile:false,publicDir:false,build:{
  outDir:out,emptyOutDir:true,sourcemap:false,minify:'esbuild',
  lib:{entry:resolve(root,'src/runtime.js'),formats:['es'],fileName:()=> 'runtime.js'},
  rollupOptions:{output:{inlineDynamicImports:true}}
}});
await mkdir(resolve(out,'draco'),{recursive:true});
await copyFile(resolve(root,'node_modules/three/LICENSE'),resolve(out,'THREE-LICENSE.txt'));
for (const name of ['draco_decoder.js','draco_decoder.wasm','draco_wasm_wrapper.js']) {
  await copyFile(resolve(root,'node_modules/three/examples/jsm/libs/draco/gltf',name),resolve(out,'draco',name));
}
// Google Draco's Apache-2.0 license, from the CI runner's standard license text.
await copyFile('/usr/share/common-licenses/Apache-2.0',resolve(out,'draco/APACHE-2.0.txt'));
const bundle=await stat(resolve(out,'runtime.js'));
if(bundle.size>2500000)throw Error('Runtime exceeds 2.5 MB uncompressed budget');
console.log('THREE RUNTIME BYTES',bundle.size);
