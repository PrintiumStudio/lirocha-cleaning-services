import { build, version } from '../frontend-v3/node_modules/esbuild/lib/main.js';
import { readFile, mkdir, copyFile, rm, readdir, stat } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';
import { REVISION } from 'three';
const root = fileURLToPath(new URL('.', import.meta.url));
const out = resolve(root,'out/public/assets/three/r187');
const pkg = JSON.parse(await readFile(resolve(root,'node_modules/three/package.json'),'utf8'));
if (pkg.version !== '0.187.0' || REVISION !== '187') throw Error('Unexpected Three revision');
await rm(resolve(root,'out'),{recursive:true,force:true});
// Use the existing locked Vite toolchain's esbuild directly: no asset URL
// rewrite that would duplicate Draco's packaged binaries.
if(version!=='0.28.2')throw Error('Unexpected locked esbuild version');
await build({absWorkingDir:root,entryPoints:{runtime:resolve(root,'src/runtime.js')},
  outdir:out,bundle:true,format:'esm',splitting:true,treeShaking:true,
  minify:true,sourcemap:false,target:'es2022',platform:'browser',
  entryNames:'[name]',chunkNames:'chunks/[name]-[hash]',legalComments:'inline'});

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
