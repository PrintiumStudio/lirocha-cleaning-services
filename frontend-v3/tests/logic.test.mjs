import test from 'node:test';
import assert from 'node:assert/strict';
import {wrapSlide,canRotate,quotePayload,requestQuote,publicEstimateEnabled,UnconfirmedEstimateError,ROTATION_MS} from '../src/logic.ts';
import {snapshot,summary,PublicEstimateDetailsError} from '../src/estimator/quote.ts';
const state={ready:true,playing:true,hovering:false,focused:false,hidden:false};
test('carousel wraps both directions',()=>{assert.equal(wrapSlide(-1,2),1);assert.equal(wrapSlide(2,2),0);assert.equal(ROTATION_MS,6000)});
test('carousel waits for hydration and pauses on hover/focus/hidden/manual',()=>{assert.equal(canRotate(state),true);for(const patch of [{ready:false},{playing:false},{hovering:true},{focused:true},{hidden:true}])assert.equal(canRotate({...state,...patch}),false)});
const data=new FormData();for(const [k,v] of Object.entries({name:' Test ',phone:'5550100',email:'test@example.invalid',city:'Manchester',service:'Deep Cleaning',details:' Mock only '}))data.set(k,v);
test('quote payload keeps existing keys and trims values',()=>assert.deepEqual(Object.fromEntries(quotePayload(data)),{name:'Test',phone:'5550100',email:'test@example.invalid',city:'Manchester',service:'Deep Cleaning',message:'Mock only'}));
test('quote posts to existing endpoint',async()=>{let call;await requestQuote(data,async(url,options)=>{call={url,options};return new Response('{"success":true}',{status:200})});assert.equal(call.url,'/send-quote.php');assert.equal(call.options.method,'POST');assert.equal(call.options.body.get('message'),'Mock only')});
test('quote rejects error, invalid response or failed transport',async()=>{for(const send of [async()=>new Response('{"success":false}',{status:200}),async()=>new Response('{"success":true}',{status:500}),async()=>new Response('not json'),async()=>{throw Error('network')}])await assert.rejects(requestQuote(data,send))});

const estimate=snapshot({city:'Manchester',service:'deep',frequency:'weekly',rooms:[{id:1,type:'kitchen',size:'M',heavy:false,position:0}]});
function estimateForm(notes='Pet in the house'){
 const form=new FormData();for(const [key,value] of data)form.set(key,value);
 form.set('details',notes+'\n\n'+summary(estimate));
 return form;
}
test('public estimate is limited to the exact HTTPS site origins',()=>{
 for(const origin of ['https://lirochacleaningservices.com','https://www.lirochacleaningservices.com'])assert.equal(publicEstimateEnabled(origin),true);
 for(const origin of ['http://lirochacleaningservices.com','https://lirochacleaningservices.com.example.invalid','https://lirochacleaningservices.com:8443','https://127.0.0.1:8443','http://127.0.0.1:4173',''])assert.equal(publicEstimateEnabled(origin),false);
});
test('public estimate posts six legacy fields and an explicitly unverified summary',async t=>{
 globalThis.window={location:{origin:'https://lirochacleaningservices.com'}};t.after(()=>{delete globalThis.window;});
 let calls=0;
 await requestQuote(estimateForm(),async(url,options)=>{
  calls++;assert.equal(url,'/send-quote.php');assert.equal(options.method,'POST');assert.equal(options.redirect,'error');
  const body=options.body;
  assert.deepEqual([...body.keys()].sort(),['city','email','message','name','phone','service']);
  assert.match(body.get('message'),/Pet in the house[\s\S]*Kitchen[\s\S]*Not verified by the quote service/);
  return new Response('{"success":true}');
 },estimate);
 assert.equal(calls,1);
});
test('public estimate keeps UTF-8 details bounded and refuses mismatched input before sending',async t=>{
 globalThis.window={location:{origin:'https://www.lirochacleaningservices.com'}};t.after(()=>{delete globalThis.window;});
 const oversized=estimateForm('é'.repeat(1450)),mismatch=estimateForm();
 mismatch.set('city','Nashua');
 let calls=0;const send=async()=>{calls++;return new Response('{"success":true}');};
 for(const form of [oversized,mismatch])await assert.rejects(requestQuote(form,send,estimate),PublicEstimateDetailsError);
 assert.equal(calls,0);
});
test('public quote never claims success for a failed, malformed, or unconfirmed response',async t=>{
 globalThis.window={location:{origin:'https://lirochacleaningservices.com'}};t.after(()=>{delete globalThis.window;});
 await assert.rejects(requestQuote(estimateForm(),async()=>new Response('{"success":false}',{status:500}),estimate),/Quote rejected/);
 for(const send of [async()=>new Response('{"success":"true"}'),async()=>new Response('not JSON'),async()=>{throw Error('network');}]){
  let calls=0;
  await assert.rejects(requestQuote(estimateForm(),async()=>{calls++;return send();},estimate),UnconfirmedEstimateError);
  assert.equal(calls,1);
 }
});
