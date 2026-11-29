import { build } from '../frontend-v3/node_modules/vite/dist/node/index.js';
import { readFile, mkdir, copyFile, rm, readdir, stat } from 'node:fs/promises';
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
  rollupOptions:{input:resolve(root,'src/runtime.js'),preserveEntrySignatures:'strict',output:{format:'es',entryFileNames:'runtime.js',chunkFileNames:'chunks/[name]-[hash].js'}}
}});
await mkdir(resolve(out,'draco'),{recursive:true});
await copyFile(resolve(root,'node_modules/three/LICENSE'),resolve(out,'THREE-LICENSE.txt'));
for (const name of ['draco_decoder.js','draco_decoder.wasm','draco_wasm_wrapper.js']) {
  await copyFile(resolve(root,'node_modules/three/examples/jsm/libs/draco/gltf',name),resolve(out,'draco',name));
}
// Google Draco's Apache-2.0 license, from the CI runner's standard license text.
await copyFile('/usr/share/common-licenses/Apache-2.0',resolve(out,'draco/APACHE-2.0.txt'));
const files = ['runtime.js',...(await readdir(resolve(out,'chunks'))).map(n=>'chunks/'+n)];
let total=0;
for(const name of files){
  const size=(await stat(resolve(out,name))).size;
  total+=size;
  console.log('THREE JS BYTES', name, size);
}
if(total>2500000)throw Error('All runtime JS including lazy modules exceeds original 2.5 MB uncompressed budget');
console.log('THREE TOTAL JS BYTES',total);
