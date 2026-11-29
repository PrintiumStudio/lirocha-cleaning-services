# Frontend v3.0 — isolated candidate
This directory is an additive migration of the live v2.0 frontend, not a deployment. The root legacy HTML and its assets remain intact. React 19, TypeScript, Tailwind 4 (Preflight omitted), Styled Components 6 and Vite 7. Node >=22.12 is required for development only. No Node runtime on the VPS. No backend changes, no new public features or invented social URLs.
## Local build (outside the production VPS)
1. `npm install` (create/review and commit package-lock.json before release; subsequent builds use npm ci).
2. `npm run test`; `npm run build`.
3. `npx playwright install chromium`; `npm run test:e2e`.
4. `npm run preview` for local review. Never submit real customer data in preview; browser tests intercept the quote POST.
Vite compiles Tailwind; Styled Components uses deterministic SSR IDs. The SSR build is used only to generate dist/index.html with meaningful static content and collected styles, then hydrated on the client. Existing phone, eight cities, service copy, logo, images, navigation IDs and /send-quote.php contract are preserved. The SSR form is disabled until hydrated; users without JS can call. 
## Release gate
Dependency install, lockfile, typecheck, production build, hydration, browser and visual comparison, security audit, no-JS SEO and real-photo checks must pass. The current SentinelX controller only accepts the three legacy static paths. Do not deploy dist or change the controller, PHP, Nginx, permissions or other projects without separate approval. Keep the exact live v2.0 release and verified recovery copy; no automatic deployment. Gallery, reviews, social links and admin are future separately approved work.
