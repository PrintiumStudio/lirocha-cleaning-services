import {defineConfig} from '@playwright/test';
const keys=['SYNMERON_WORKSPACE_A','SYNMERON_WORKSPACE_B','SYNMERON_PLATFORM','LR_TENANT_A_URL','LR_TENANT_B_URL','LR_PLATFORM_URL'];
const urls=keys.map(k=>process.env[k]);
if(urls.some(u=>!u||!/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(u))||new Set(urls).size!==keys.length)throw Error('Six distinct disposable loopback origins required');
export default defineConfig({testDir:'./tests',testMatch:'unified.spec.ts',workers:1,fullyParallel:false,retries:0,forbidOnly:!!process.env.CI,timeout:90000,use:{browserName:'chromium',viewport:{width:1280,height:900},trace:'off',screenshot:'off',video:'off'},outputDir:'../test-results/experience-11f'});
