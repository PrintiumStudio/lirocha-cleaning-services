import {defineConfig} from '@playwright/test';
export default defineConfig({
 testDir:'.',testMatch:'release.spec.ts',workers:2,timeout:90000,
 use:{baseURL:'http://127.0.0.1:4173',reducedMotion:'reduce'},
 webServer:{command:'npm run preview -- --host 127.0.0.1 --port 4173 --strictPort',url:'http://127.0.0.1:4173',reuseExistingServer:false},
 projects:(['chromium','firefox','webkit'] as const).flatMap(browserName=>[
  {name:browserName+'-desktop',...(browserName==='chromium'?{}:{grepInvert:/@webgl-reference/}),use:{browserName,viewport:{width:1440,height:900},...(browserName==='chromium'?{launchOptions:{args:['--enable-unsafe-swiftshader','--use-gl=angle','--use-angle=swiftshader']}}:{})}},
  {name:browserName+'-mobile-width',grepInvert:/@webgl-reference/,use:{browserName,viewport:{width:320,height:700}}}
 ])
});
