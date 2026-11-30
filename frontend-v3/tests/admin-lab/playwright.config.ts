import {defineConfig} from '@playwright/test';
const url=process.env.LR_ADMIN_URL;
if(!url||!/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(url))throw Error('Disposable loopback admin lab required');
export default defineConfig({testDir:'.',testMatch:'admin.spec.ts',workers:1,timeout:90000,use:{baseURL:url,browserName:'chromium',viewport:{width:1280,height:900},trace:'off',screenshot:'off',video:'off'}});
