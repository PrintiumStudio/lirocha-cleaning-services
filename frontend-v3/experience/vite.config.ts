import {defineConfig} from 'vite';
import react from '@vitejs/plugin-react';
import {fileURLToPath} from 'node:url';
const root=fileURLToPath(new URL('.',import.meta.url));
export default defineConfig({
 root,base:'./',publicDir:false,plugins:[react()],
 build:{outDir:'dist',emptyOutDir:true,sourcemap:false,target:'es2022',assetsInlineLimit:0,
  rollupOptions:{input:{design:fileURLToPath(new URL('./index.html',import.meta.url)),workspace:fileURLToPath(new URL('./workspace.html',import.meta.url)),operational:fileURLToPath(new URL('./operational.html',import.meta.url)),advanced:fileURLToPath(new URL('./advanced.html',import.meta.url)),platform:fileURLToPath(new URL('./platform.html',import.meta.url)),unifiedCompany:fileURLToPath(new URL('./unified-company.html',import.meta.url)),unifiedPlatform:fileURLToPath(new URL('./unified-platform.html',import.meta.url))}}},
 server:{host:'127.0.0.1',port:4191,strictPort:true},
 preview:{host:'127.0.0.1',port:4191,strictPort:true}
});
