import {defineConfig} from '@playwright/test';
import {fileURLToPath} from 'node:url';
const cwd=fileURLToPath(new URL('..',import.meta.url));
export default defineConfig({
 testDir:'./tests',testMatch:'design.spec.ts',workers:2,fullyParallel:true,timeout:30000,
 forbidOnly:!!process.env.CI,retries:0,
 use:{baseURL:'http://127.0.0.1:4191',browserName:'chromium',trace:'retain-on-failure',screenshot:'only-on-failure',video:'off'},
 webServer:{cwd,command:'node node_modules/typescript/bin/tsc -p experience/tsconfig.json && node node_modules/vite/bin/vite.js build --config experience/vite.config.ts && node node_modules/vite/bin/vite.js preview --config experience/vite.config.ts',url:'http://127.0.0.1:4191',reuseExistingServer:false,timeout:120000},
 projects:[{name:'desktop',use:{viewport:{width:1280,height:900}}},{name:'tablet',use:{viewport:{width:768,height:1024}}},{name:'mobile',use:{viewport:{width:390,height:844}}},{name:'small-mobile',use:{viewport:{width:320,height:568}}}],
 outputDir:'../test-results/experience-11a'
});
