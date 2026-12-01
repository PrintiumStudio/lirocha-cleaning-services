'use strict';
// Versioned static shell only. No API, credentials, schedule or instructions are cached.
const CACHE='lirocha-professional-shell-v1';
const SHELL=['/professional-portal','/professional-portal.js','/professional-offline.js','/professional.webmanifest','/style.css'];
self.addEventListener('install',event=>event.waitUntil((async()=>{const c=await caches.open(CACHE);await c.addAll(SHELL.map(p=>new Request(p,{cache:'reload',credentials:'omit'})));await self.skipWaiting();})()));
self.addEventListener('activate',event=>event.waitUntil((async()=>{for(const k of await caches.keys())if(k.startsWith('lirocha-professional-shell-')&&k!==CACHE)await caches.delete(k);await self.clients.claim();})()));
self.addEventListener('fetch',event=>{
 const r=event.request,u=new URL(r.url);
 if(r.method!=='GET'||u.origin!==self.location.origin||u.search||!SHELL.includes(u.pathname)||r.headers.has('Authorization'))return;
 event.respondWith((async()=>{try{return await fetch(r);}catch(e){const c=await caches.open(CACHE);return await c.match(u.pathname)||Response.error();}})());
});
