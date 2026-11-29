# Li Rocha Cleaning Services — Official Website

**Website:** https://lirochacleaningservices.com  
**Company:** Li Rocha Cleaning Services  
**Market:** Residential and commercial cleaning in southern New Hampshire, USA  
**Phone:** (603) 406-3799  
**WhatsApp:** [+1 (603) 406-3068](https://wa.me/16034063068) (owner-confirmed number; site integration pending)  
**Email:** contact@lirochacleaningservices.com

## Project purpose
A responsive, accessible, professional American-English website that describes the company’s cleaning services and receives requests for free quotes.

**Before developing:** read [AGENTS.md](AGENTS.md), which defines canonical rules for AI agents, Codex, SentinelX, contributors and deployment.

## Identity and service areas
The original customer-approved logo and navy-blue, green and white brand colors must be preserved. Serving Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua and Salem, New Hampshire.

The observed website lists Residential Cleaning, Deep Cleaning, Move In / Move Out Cleaning and Commercial Cleaning. Verify any additional service or claim before publishing. Business insurance is pending and must not be advertised as active.

## Known production architecture (reported; must verify)
```text
Hostinger VPS, Ubuntu Linux
└── Nginx with Let's Encrypt HTTPS
    ├── /var/www/lirocha/index.html   (responsive site)
    ├── /var/www/lirocha/logo.jpg     (approved branding)
    └── /var/www/lirocha/send-quote.php
        └── PHP-FPM 8.5
            └── PHPMailer in /opt/lirocha-mail/vendor/
                └── SMTP settings at /opt/lirocha-mail/smtp.php (PRIVATE)

Separate production project: /var/www/fernando/ (OUT OF SCOPE)
```
The current runtime code has not yet been imported or audited into this repository. These paths reflect previous configuration work and must not be used as authority to overwrite production.

## Quote request workflow
1. Customer submits the web form (name, phone, email, city, cleaning service, details).
2. Browser JavaScript sends POST data to `/send-quote.php` (mapping details to message).
3. PHP validates basic input and PHPMailer uses authenticated SMTP to send a request to the business email.
4. The visitor receives a success response only if sending is acknowledged; otherwise a friendly failure message.

A basic request-rate limit has reportedly been configured, but full anti-spam, privacy, logging and delivery robustness still need testing and hardening.

## Reported versus planned
**Previously reported as working:** live HTTPS site, professional email account, SMTP submission, on-site free-quote form. Those outcomes were confirmed conversationally; this GitHub repository is not yet an audited production baseline.

**Planned, not yet implemented or verified:** customer acknowledgment email, more advanced anti-spam, local SEO, Google Search Console, Google Business Profile, WhatsApp, authentic reviews, administrative quote dashboard, scheduling and encrypted off-site backups.

## Owner approval and protected systems
All implementations and alterations require explicit, prior, scope-specific owner approval, including code and staging changes. Production deployment requires separate approval. Critical or already configured and functioning components are frozen by default; prefer additive isolated work. Never alter a protected component without a separately authorized exact exception; never touch fernando. Follow the mandatory gate in AGENTS.md section 0. Roadmap entries do not constitute authorization.

## Development process
Keep the repository private. Work in branches and pull requests; verify tests, responsive behavior, privacy and security before changes. Require human approval for production deployment. Do not commit passwords, SMTP credentials, customer data, `vendor/`, backups or private material.

## First next steps
1. Connect SentinelX to the correct VPS under limited permissions and safely inspect live configuration, without printing secrets.
2. Import a sanitized copy of the existing website code, excluding credentials and customer data.
3. Set up staging, tests, branch protection, off-server backups and a tested restore procedure.
4. Track individual feature requests as reviewed PRs, without touching `/var/www/fernando/`.

## Frontend v3.0 — approved isolated development, NOT a production release
The owner approved React, TypeScript, Tailwind CSS, Styled Components and Vite in branch feature/frontend-v3 only, with separate production approval required. Current live frontend is legacy HTML/CSS/JS + two-image carousel v2.0, deployed 2026-11-29 using controller v1.1; pinned source 01b1ddeb53f6b1977cec4b5ac2679e055dc9a8be, PR #2 remains unmerged. New source is under frontend-v3/ in draft PR #3 (https://github.com/printium3dusa/lirocha-cleaning-services/pull/3), candidate 4412230c9a164ef34a85401cd8708dbe73cd0800. React components, Tailwind utilities without Preflight, Styled Components design tokens and static prerender/hydration build are implemented in source. Original content, branding, logo, photos, nav anchors and quote POST contract retained in source. Full build and visual/functional equivalence are NOT verified. Five local Node logic tests passed and standalone logic TypeScript check passed; local npm registry DNS blocked dependency install, lockfile, complete build, browser QA and dependency audit. Next: isolated install, lockfile review, typecheck/build and Playwright/visual/SEO/security QA, then separately approved deployment mechanism extension; current controller only accepts three v2 files. No installation on VPS, no changes to live files, permissions, PHP/SMTP, Nginx, other projects or controller. Do not merge or deploy without separate owner approval. Other roadmap features remain separate tasks.

## Frontend v3.0 — isolated build and QA, 2026-11-29
Owner approved dependency installation, lockfile, build and quality/security/SEO/responsiveness testing in an isolated environment only. Local npm DNS remained unavailable, so used GitHub-hosted Actions runners, branch-only workflow with read-only contents token, no VPS secrets or deployment steps. Three successful runs; final run https://github.com/printium3dusa/lirocha-cleaning-services/actions/runs/46275253544 on commit 7e0dbfb7af049c389b33fea512d176a53d70d844. Exact lockfile committed, Git blob 24314b5bfe1604fbb63537017d7581ea54d8495e, SHA256 4a24c49440ff6103ecea98b207f9a0c38db1c1fd4901543fce90f175c7c3b478. Two independently generated lockfiles match; final npm ci, complete TypeScript, client and SSR build/static prerender PASS. Final CI 5/5 unit tests, 16/16 Chromium browser tests (1440x900, 768x1024, 390x844, 320x568), static SEO/build inventory PASS; npm audit reported zero known vulnerabilities. No real quote/mail; mocked API. Real photo and logo hashes match production. Local full-resolution visual checks from compiled artifact (assets inlined solely for sandbox preview) 20/20 checks across four viewports; no overflow or page errors, 44px carousel controls, both photos decoded. Final six dist files byte-identical to first run; total 464494 bytes; JS 84.30 kB gzip, CSS 1.38 kB gzip. Artifact 15316085425 in final run, SHA256 251bcdff04b0f0d85d866555c59e2759d744ae338067d257815f3e61722317a2 (temporary retention 7 days); build available for later separately authorized release. Warnings: GitHub actions runtime Node 20 deprecation (runner auto Node24) and upstream deprecated APIs; no failures. Not a full penetration test, WCAG certification, Lighthouse/field Core Web Vitals, indexing verification, Safari/Firefox, backend audit or complete offsite backup/restore. Production v2 home unchanged SHA256 4fb4fa75bb0c7a2c038b218443ae17f5126793360b5604da3f8405599fc66ea9; SentinelX still zero writable paths, no VPS installation, no critical modifications, no merge/deploy. PR #3 remains draft stacked on PR #2. Next: separately authorized preparation of narrow versioned deployment controller extension for exact compiled static paths and rollback, full recovery validation, separate per-release approval; do not deploy automatically. Existing PHP endpoint, logo/images, infrastructure remain protected.

## Frontend v3.0 — production release, 2026-11-29 17:01 UTC
Owner explicitly authorized publication. SentinelX sent the fixed request marker for lirocha-frontend-v3-7e0dbfb7 through controller v1.2; service Result=success, ExecMainStatus=0. Independent disk and HTTPS GET checks match the six expected hashes. Published only index.html (a1960b84899991f5a4813d96d1c465c4fb0403164a1714757fff5802c838b3e9), assets/index-BrotD-CD.css (e568bdffa955a8cc2cc30cdbca3f319e603e38622daa1faf0cccf1df816e8ca5), assets/index-D3rfZ0Kg.js (0f29652ac9663ef9fa1bfc7655299879a4b75476452aa8eece66948dc5838551). Original logo and two WebPs unchanged; all six HTTP 200, correct MIME types; quote GET 405 expected; nginx, PHP-FPM, and deploy monitor active; request marker absent; static files root:root 0644, quote root:www-data 0640. No protected service, permission or other project modified. Controller success indicates release checkpoint and its verification passed; backup contents not independently inspected due to root-only access. Release-specific manual recovery remains available using root lirocha-release rollback after separate owner authorization. Comprehensive offsite backup and live browser/full email checks still not verified. Isolated QA 5/5 unit, 16/16 browser, 20/20 visual checks previously passed, npm audit 0 known vulnerabilities at test time. PR #3 and #2 remain unmerged; production corresponds to exact tested commit 7e0dbfb7af049c389b33fea512d176a53d70d844. Do not merge or modify further without separate owner approval.

## Quality Gate — mandatory workflow (approved isolated implementation)
- Production is frontend v3.0, tested source commit 7e0dbfb7af049c389b33fea512d176a53d70d844. At creation, main was documentation-only; staging consolidates that exact frontend history and current main documentation. Promotion to main remains a separate reviewed PR; no merge to main authorized. Main is the approved production source branch after consolidation; merge does not deploy.
- Edit a feature branch from staging; run Docker Compose locally; open PR into staging; require full Quality Gate success and owner review; then PR staging to main; review the exact release and authorize production separately through SentinelX. Never bypass a failed/missing/skipped check. No automatic production deployment.
- The current PHP source remains unreadable by SentinelX and absent from Git. The actual backend, reviewed dummy SMTP config, real source-specific EmailBeforeMailerTest.php and reviewed Composer lock are required. Until then the backend and aggregate checks intentionally fail. Do not use a replacement endpoint or copied validation logic to achieve green CI.
- Use PHP 8.5-FPM, Nginx 1.28.3, PHPMailer 7.2.0, Mailpit, PHPUnit, PHPStan and existing frontend in an isolated Docker Compose environment. Local self-signed TLS, TCP FastCGI, synthetic mail and stronger candidate Nginx file-denial rules differ intentionally from production. Exact PHP patch/extensions, production config and SMTP contract still require comparison; this is not a byte-identical VPS replica. Never copy credentials/certificates, install this on production or expose SMTP to the host.
- CI runs on pushes/PRs: npm ci, frontend typecheck/build/unit/browser/Lighthouse, build inventory, Nginx syntax, live canary probes for private paths and rate limit, all tracked PHP lint, Composer audit, Gitleaks redacted scan, real PHPStan/PHPUnit + Mailpit + SMTP failure tests when source is present. Source-specific tests must prove raw CR/LF rejection before trim and PHPMailer invocation. Review actual tests; presence alone does not prove semantics.
- Quality Gate aggregate is the required check to configure for staging/main. No connector action available to set branch protections in this session; owner must enable required status checks and reviews, prohibit direct/force pushes/deletion and bypass in GitHub settings, subject to plan. CI itself cannot enforce merge protection. Never enable auto-merge or publish as part of CI.
- Local from staging: `docker compose up --build -d`; visit https://localhost:8443 (local certificate warning) and http://localhost:8025 (Mailpit); `bash scripts/security-http.sh`; `bash scripts/rate-limit.sh`; `bash scripts/require-backend.sh`; after prerequisites pass, `docker compose run --rm qa /opt/lirocha-mail/vendor/bin/phpstan analyse --configuration=phpstan.neon` and `docker compose run --rm qa /opt/lirocha-mail/vendor/bin/phpunit --configuration=phpunit.xml`; `bash scripts/smtp-failure.sh`; `docker compose down -v --remove-orphans` (only disposable local project). Shell scripts require Bash (Git Bash/WSL on Windows). For frontend alone: cd frontend-v3; npm ci; npm run test; npm run build; npm run test:e2e. Do not run QA against the public website or real SMTP. The static home can run before backend import, but quote submission will not work and gate stays red.
- Recovery: revert candidate commits on staging using a reviewed PR; production and its release checkpoint stay intact. Production changes remain separately approved, backed up and reversible. Current v1.2 controller is pinned to the existing build and cannot deploy arbitrary future releases without a separately reviewed extension.

## 2026-11-29 — reviewed PHP import and security regression
Owner provided exact 2138-byte send-quote.php copy, SHA256 0c5e2f1d128da5839613a3c8c919dd57291b4e7a7906245690045d5122bfb4b4. No embedded SMTP credentials found; production hash not readable by restricted agent. Imported unchanged into staging only. Local PHP 8.4 lint passes; isolated actual-source spy results 4/9 pass and 5/9 fail: leading/trailing CR, leading/trailing LF, trailing CRLF are stripped by trim before FILTER_VALIDATE_EMAIL; the mailer is constructed and send spy invoked. Embedded malicious header sequence and invalid/array addresses rejected. This is a violation of required raw-input rejection, not evidence of actual SMTP injection exploitation. New PHPUnit spy executes exact endpoint; positive control and negative cases. HTTP cases run individually with production rate limit and Mailpit dummy SMTP auth. CI now runs independent diagnostics even if another backend test fails, requires the committed lock before approval. No source correction authorized; no production changes. Gate must remain red until reviewed staging-only correction and real PHP 8.5/PHPMailer integration pass. Never merge to main without separate review; no permission changes.

## 2026-11-29 — staging-only authorized CR/LF correction
Owner authorized only this correction, lock finalization, tests and documentation. Inspect entire raw email string for CR or LF before field() trims or truncates it. Invalid input follows existing HTTP 400 JSON contract; valid behavior, PHPMailer transport, configuration, all other fields and SMTP error handling unchanged. Added regressions beyond 254-byte truncation boundary plus valid controls; original negative cases retained. Previous baseline CI run 46291613658 confirmed 5/9 spy failures and 3/13 actual HTTP/Mailpit failures; PHPStan, SMTP failure, frontend, infrastructure and secret checks passed. Reviewed generated Composer lock: PHPMailer 7.2.0, PHPUnit 12.5.45, PHPStan 2.3.7 and 24 transitive dependencies; SHA256 9fab519e56fb66dc6601e2743206d1937fbef3c16c6dfca1049dfcf59d3c6438, Git blob 23a065dfa6f529078c47161d2a55e87f45e25df1, all dist sources GitHub; install now requires committed lock, validates manifest and checks installed lock byte equality. Current candidate requires new CI success, separately reviewed staging-to-main promotion and separate publication authorization. Production remains unchanged. Rollback of candidate via reviewed revert on staging; no production deployment or permission changes. No branch-protection enforcement configured.

## Three.js permanent runtime (isolated preparation, 2026-11-29)
Owner approved preparation/homologation only, no production writes. Three.js 0.187.0 and @types/three 0.187.0 verified as npm latest on CI 46300210992, installed with npm ci and audit 0 known vulnerabilities; lock SHA256 96e7ef17014fe7e5406196828acc698822b9be68e1bf1cb27daded4117f7b546. Standalone three-runtime/ uses existing pinned Vite and TypeScript from frontend-v3 without changing its code/dependency manifest; self-hosted versioned ESM, local Draco files, license, no CDN; proposed static path /assets/three/r187/runtime.js. Existing frontend does not load it. Quality Gate adds required runtime tests; see three-runtime/DEPLOYMENT.md. Release requires green exact candidate, separately reviewed package SHA and backup/rollback, owner authorization before VPS write. No auto-deploy. Smoke tests are not full estimator visual homologation or physical mobile coverage.
