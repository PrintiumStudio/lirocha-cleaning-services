# AGENTS.md — Li Rocha Cleaning Services

> CANONICAL PROJECT RULES — Version 1.1 — 2026-11-28  
> Applies to ChatGPT, Codex, SentinelX, GitHub agents, developers and deployment automation.

## 0. Owner authorization and protected working systems — mandatory gate

**READ ONLY BY DEFAULT.** The owner requires explicit prior authorization for every implementation or alteration, including development, repository code changes, staging changes, installations, configuration changes, deployments, scheduled jobs and third-party actions. A roadmap item, suggestion, audit, previous approval or general project request is not authorization for a new change. Explicitly requested documentation updates may be performed within that documentation-only scope.

Before implementing, present the exact objective, affected files/services, dependencies, risks, proposed tests and rollback plan, then wait for the owner's explicit approval of that specific scope. Development approval does not authorize production deployment. Obtain separate approval for deployment after showing test results and rollback readiness.

**Protected working systems are frozen by default.** Do not change, replace, refactor, migrate, reinstall, restart or reconfigure any critical structure or component already configured and functioning, including the current website's working features and quote pipeline, Nginx, PHP-FPM, SMTP/PHPMailer, DNS, TLS/Certbot, firewall, SSH, OS, permissions, SentinelX policy, databases and backups where present. Do not touch shared infrastructure or the separate fernando project. Preserve existing URLs, contracts and behavior. Prefer additive, isolated implementations. If a proposed feature necessarily requires touching a protected component, stop, explain why and present alternatives; do not proceed unless the owner grants separate, explicit exception authorization for that exact component and operation, consistent with all other canonical rules. The fernando project remains out of scope.

Never broaden permissions, circumvent access controls, or silently repair an issue found during an audit. Report findings and wait for approval. If scope changes or tests reveal unexpected impact, stop and request fresh authorization. Record approvals and evidence without secrets or customer data.

## 1. Mission and scope
Maintain the official US-English website for Li Rocha Cleaning Services, serving southern New Hampshire.

- Production domain: https://lirochacleaningservices.com (and www)
- Host: Hostinger VPS, Ubuntu, Nginx, PHP-FPM 8.5 and Let's Encrypt (reported configuration; verify on server)
- Web root: `/var/www/lirocha/`
- Separate project: `/var/www/fernando/` — strictly out of scope
- Quote API: `/var/www/lirocha/send-quote.php`
- Private mail dependencies and credentials: `/opt/lirocha-mail/` — NEVER commit secret values
- Business phone: (603) 406-3799
- Owner-confirmed WhatsApp contact: +1 (603) 406-3068 — https://wa.me/16034063068 (separate from the business phone; live link pending verification/deployment).
- Business email: contact@lirochacleaningservices.com
- Service areas: Manchester, Bedford, Goffstown, Hooksett, Auburn, Derry, Nashua and Salem, New Hampshire
- Insurance: pending; do not advertise insured, bonded or licensed status without verification.

These are reported details from prior deployment work, not a fresh audit of the live VPS. Verify before modifying.

## 2. Canonical rules — NEVER BREAK
1. **Keep production operating.** Never replace, delete, migrate or restart a functioning deployment without an approved, tested rollback plan.
2. **Isolate projects.** Do not modify `/var/www/fernando/`, its Nginx site, its processes or any other projects sharing the VPS. Avoid broad destructive operations.
3. **Preserve approved branding.** Retain the original Li Rocha logo, proportions and the approved green, deep navy and white visual identity unless the client explicitly approves a change.
4. **Represent the business truthfully.** Never fabricate reviews, ratings, credentials, licenses, insurance, staff, results, pricing, guarantees, addresses or customer counts.
5. **Protect secrets and personal data.** Never commit SMTP passwords, API tokens, private keys, server credentials, logs containing customer information, database dumps, or backup archives.
6. **Least privilege.** Read-only investigation by default. Every implementation and alteration requires the prior, scope-specific owner authorization defined in section 0.
7. **Protect TLS and infrastructure.** Preserve HTTPS, valid DNS, Certbot renewal and firewall/SSH protections. Run `nginx -t` before reloading Nginx. Never serve secret config files, source backups, `.git` or private directories.
8. **Preserve the quote pipeline.** Keep form fields, API contract, SMTP handling and success/error feedback compatible. Test both frontend and backend together.
9. **US English; accurate geography.** Customer-facing copy stays in natural American English. Do not silently add cities beyond the eight confirmed NH service areas.
10. **No silent production releases.** Every release must be traceable, tested, reviewed and reversible; never claim it is live unless independently verified.

## 3. Known implementation — verify on VPS
- Responsive single-page HTML/CSS/JavaScript website with original `logo.jpg`, sections for services and service areas, and a quote form.
- Client form fields previously reported: `name`, `phone`, `email`, `city`, `service`, `details`.
- JavaScript maps `details` to backend `message` and POSTs to `/send-quote.php`.
- PHP/PHPMailer sends via authenticated SMTP; secrets reside outside web root at `/opt/lirocha-mail/smtp.php`.
- Nginx directs only the designated quote PHP endpoint to PHP-FPM; other PHP URLs should be inaccessible.
- A basic Nginx per-IP rate limit was reportedly configured. It is NOT a complete anti-spam system.
- The user reported a successful SMTP test and browser submission. No new audit of the live system has been performed here.

## 4. Development and GitHub contract
- Keep this repository **private** until explicitly approved otherwise.
- `AGENTS.md` is the canonical set of working rules; `README.md` documents the system. Update both when architecture changes.
- Use feature branches and pull requests rather than unreviewed direct pushes to `main` for application changes.
- Require test evidence, security review, mobile/desktop checks, a diff summary and rollback instructions in each PR.
- Keep application source in Git, but runtime secrets and client records only in properly secured infrastructure.
- Respect `.gitignore`; before every commit check staged content for secrets, backups and customer data.
- Never deploy automatically from GitHub without an explicitly approved, secured deployment process.

## 5. Procedure before any change
1. Read `AGENTS.md`, `README.md`, relevant source and last accepted changes.
2. Define exact scope and touched paths; confirm requested user-facing behavior.
3. Inspect actual state safely, without printing credentials.
4. Verify restorable off-server backups for material changes.
5. Present the proposed scope, risks, tests and rollback plan; obtain explicit owner approval before developing. Develop in an isolated branch/staging environment without modifying protected working systems.
6. Validate syntax, functionality, accessibility, responsive design and security. Check Nginx with `nginx -t` when applicable.
7. Explain expected effect, test results and rollback plan; get explicit approval before production changes.
8. Deploy only approved files, test live endpoints, then roll back immediately if degraded.

## 6. Form and mail security
- Validate all request data server-side; enforce HTTP method, size limits, length limits and allowed values.
- Use PHPMailer with authenticated SMTP and TLS verification, with safe error messages and no user-controlled mail headers.
- Add anti-bot defenses beyond rate limiting (honeypot, timing/CAPTCHA as appropriate), monitor abuse, and apply privacy minimization and retention practices.
- Never report success to the visitor without successful backend acceptance.
- Send customer acknowledgment only after successful intake, and avoid spoofed-address autoresponder abuse.
- Keep SMTP credentials out of the web root, repository and logs.

## 7. Planned roadmap — NOT automatically complete
1. Customer confirmation email
2. Stronger anti-spam protection
3. Local SEO, verified structured data, sitemap and canonical URLs
4. Search Console verification and sitemap submission
5. Google Business Profile setup/verification
6. Consent-conscious WhatsApp integration
7. Genuine customer reviews (no fabricated testimonials)
8. Secure quote dashboard: authentication, roles, audit and privacy
9. Scheduling workflow with explicit confirmations
10. Encrypted off-server backups with tested restore procedures

## 8. Mandatory stop conditions
Stop and get prior scope-specific approval for every implementation or alteration, including development and staging changes, production writes, destructive changes, firewall/DNS/SSL/SSH changes, credentials, billing, customer data processing, outgoing customer communications, third-party verification, or any action touching another project. If access is missing or current state is uncertain, say so; never improvise a success claim.

## 9. Definition of done
A completed change has verified behavior; no regression to the existing site, HTTPS or quote pipeline; security and privacy checks; mobile/desktop review; traceable PR or change log; a working rollback plan; and evidence of live verification if deployment was authorized.

## 10. Frontend migration boundary
Owner-approved isolated frontend v3 development uses React, TypeScript, Tailwind CSS, Styled Components and Vite under frontend-v3/ in feature/frontend-v3. This does not supersede sections 0–9 or authorize deployment. Production v3.0 was separately approved and published on 2026-11-29; preserve PHP/SMTP, Nginx, current URLs, branding, controller and permissions. Build offline from production in a separate environment; release requires reproducible lockfile, full tests and approved rollback. See PROJECT_MEMORY.md and draft PR #3 for current verification status.

## 11. Mandatory Quality Gate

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

## Three runtime optimization (authorized, 2026-11-29)
Baseline CI 46300628430 failed the runtime size gate: 3,192,340 approximate bytes, gzip 795.77 kB, above 2,500,000 bytes. Other jobs passed; no release archive approved. Owner authorized named WebGL exports/tree shaking, on-demand OrbitControls and GLTF/Draco modules, deterministic hash-named chunks, updated strict archive allowlist and installer verification, no budget relaxation. Combined runtime JS (entry plus all lazy chunks, excluding separate decoder assets just as baseline) remains <= 2,500,000 bytes; browser checks enforce no optional loads until requested. Full Quality Gate rerun required. No production writes or merge authorization. Previous approved API was not deployed; asynchronous optional imports are a deliberate candidate-only API decision. Physical mobile and compressed GLTF decoding coverage still separate.

Optimization follow-up: Vite candidate a37c23828c50026faafc194fba73622340e6045e produced 695,717 bytes entry+chunks, but the public allowlist rejected extra Draco files emitted by Vite's asset URL processing. Use existing locked esbuild 0.28.2 directly for ESM tree shaking/splitting without asset rewriting; keep a single explicit local decoder set and original 2.5 MB JS ceiling. Re-run all tests; do not declare release until exact CI passes. Frontend Vite configuration unchanged.
