import {defineConfig} from '@playwright/test';

const sizes=[{width:320,height:568},{width:390,height:844},{width:768,height:1024},{width:1024,height:768},{width:1440,height:900}];
export default defineConfig({
 testDir:'.',testMatch:'visual.spec.ts',outputDir:'../../home-release-evidence/screenshots',
 workers:2,retries:0,timeout:60000,forbidOnly:true,
 reporter:[['line'],['json',{outputFile:'home-release-evidence/results.json'}],['html',{outputFolder:'home-release-evidence/report',open:'never'}]],
 use:{baseURL:'http://127.0.0.1:4173',reducedMotion:'reduce',locale:'en-US',timezoneId:'America/New_York',trace:'retain-on-failure',screenshot:'only-on-failure'},
 webServer:{command:'npm run preview -- --host 127.0.0.1 --port 4173 --strictPort',url:'http://127.0.0.1:4173',reuseExistingServer:false},
 projects:(['chromium','firefox','webkit'] as const).flatMap(browserName=>sizes.map(viewport=>({name:browserName+'-'+viewport.width,use:{browserName,viewport}})))
});
