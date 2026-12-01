// Retain existing minimum gates; stricter exact three-run medians are enforced
// independently by the Home H3 workflow using raw Lighthouse JSON evidence.
module.exports = {ci:{
 collect:{startServerCommand:'npm run preview -- --host 127.0.0.1 --port 4173 --strictPort',startServerReadyPattern:'Local:',url:['http://127.0.0.1:4173/'],numberOfRuns:3,settings:{chromeFlags:'--no-sandbox'}},
 assert:{assertions:{'categories:performance':['error',{minScore:0.8}], 'categories:accessibility':['error',{minScore:0.9}], 'categories:best-practices':['error',{minScore:0.85}], 'categories:seo':['error',{minScore:1,aggregationMethod:'median'}]}},
 upload:{target:'filesystem',outputDir:'.lighthouseci/report'}
}};
