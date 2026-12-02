import {defineConfig} from '@playwright/test';
const urls=['LR_PLATFORM_URL','LR_TENANT_A_URL','LR_TENANT_B_URL'].map(k=>process.env[k]);
if(urls.some(u=>!u||!/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(u))||new Set(urls).size!==3)throw Error('Three independent disposable loopback origins required');
export default defineConfig({testDir:'.',testMatch:'tenant.spec.ts',workers:1,timeout:90000,use:{browserName:'chromium',viewport:{width:1280,height:900},trace:'off',screenshot:'off',video:'off'}});
