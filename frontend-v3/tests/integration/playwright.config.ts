import {defineConfig} from '@playwright/test';
export default defineConfig({
 testDir:'.',testMatch:'estimate-integration.spec.ts',workers:1,timeout:90000,
 use:{baseURL:'https://127.0.0.1:8443',ignoreHTTPSErrors:true,browserName:'chromium',viewport:{width:1280,height:900}},
});
