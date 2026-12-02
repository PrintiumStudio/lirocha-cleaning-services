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
- Production is frontend v3.0, tested source commit 7e0dbfb7af049c389b33fea512d176a53d70d844. Main now consolidates the reviewed frontend, PHP candidate and QA source via PR #4. A merge is not a production deployment; production PHP has not been updated.
- Edit a feature branch from staging; run Docker Compose locally; open PR into staging; require full Quality Gate success and owner review; then PR staging to main; review the exact release and authorize production separately through SentinelX. Never bypass a failed/missing/skipped check. No automatic production deployment.
- The production PHP file remains unreadable by the restricted SentinelX agent. The owner-provided baseline and reviewed CR/LF correction are now tracked, alongside dummy SMTP configuration, real endpoint regression tests and committed Composer lock. Never substitute a dummy endpoint or copy validation logic to make CI green.
- Use PHP 8.5-FPM, Nginx 1.28.3, PHPMailer 7.2.0, Mailpit, PHPUnit, PHPStan and existing frontend in an isolated Docker Compose environment. Local self-signed TLS, TCP FastCGI, synthetic mail and stronger candidate Nginx file-denial rules differ intentionally from production. Exact PHP patch/extensions, production config and SMTP contract still require comparison; this is not a byte-identical VPS replica. Never copy credentials/certificates, install this on production or expose SMTP to the host.
- CI runs on pushes/PRs: npm ci, frontend typecheck/build/unit/browser/Lighthouse, build inventory, Nginx syntax, live canary probes for private paths and rate limit, all tracked PHP lint, Composer audit, Gitleaks redacted scan, real PHPStan/PHPUnit + Mailpit + SMTP failure tests when source is present. Source-specific tests must prove raw CR/LF rejection before trim and PHPMailer invocation. Review actual tests; presence alone does not prove semantics.
- Active ruleset 28347793 requires quality-gate for main and staging, PR, conversation resolution and blocks deletion/force push without bypass. Zero mandatory approvals is temporary; owner review remains required. Strict up-to-date policy is not enabled; verify exact head/base. No auto-merge or production deploy from CI.
- Local from staging: `docker compose up --build -d`; visit https://localhost:8443 (local certificate warning) and http://localhost:8025 (Mailpit); `bash scripts/security-http.sh`; `bash scripts/rate-limit.sh`; `bash scripts/require-backend.sh`; after prerequisites pass, `docker compose run --rm qa /opt/lirocha-mail/vendor/bin/phpstan analyse --configuration=phpstan.neon` and `docker compose run --rm qa /opt/lirocha-mail/vendor/bin/phpunit --configuration=phpunit.xml`; `bash scripts/smtp-failure.sh`; `docker compose down -v --remove-orphans` (only disposable local project). Shell scripts require Bash (Git Bash/WSL on Windows). For frontend alone: cd frontend-v3; npm ci; npm run test; npm run build; npm run test:e2e. Do not run QA against the public website or real SMTP. The isolated quote form now submits only to synthetic Mailpit; never use production credentials.
- Recovery: revert candidate commits on staging using a reviewed PR; production and its release checkpoint stay intact. Production changes remain separately approved, backed up and reversible. Current v1.2 controller is pinned to the existing build and cannot deploy arbitrary future releases without a separately reviewed extension.

## 2026-11-29 — reviewed PHP import and security regression
Owner provided exact 2138-byte send-quote.php copy, SHA256 0c5e2f1d128da5839613a3c8c919dd57291b4e7a7906245690045d5122bfb4b4. No embedded SMTP credentials found; production hash not readable by restricted agent. Imported unchanged into staging only. Local PHP 8.4 lint passes; isolated actual-source spy results 4/9 pass and 5/9 fail: leading/trailing CR, leading/trailing LF, trailing CRLF are stripped by trim before FILTER_VALIDATE_EMAIL; the mailer is constructed and send spy invoked. Embedded malicious header sequence and invalid/array addresses rejected. This is a violation of required raw-input rejection, not evidence of actual SMTP injection exploitation. New PHPUnit spy executes exact endpoint; positive control and negative cases. HTTP cases run individually with production rate limit and Mailpit dummy SMTP auth. CI now runs independent diagnostics even if another backend test fails, requires the committed lock before approval. No source correction authorized; no production changes. Gate must remain red until reviewed staging-only correction and real PHP 8.5/PHPMailer integration pass. Never merge to main without separate review; no permission changes.

## 2026-11-29 — staging-only authorized CR/LF correction
Owner authorized only this correction, lock finalization, tests and documentation. Inspect entire raw email string for CR or LF before field() trims or truncates it. Invalid input follows existing HTTP 400 JSON contract; valid behavior, PHPMailer transport, configuration, all other fields and SMTP error handling unchanged. Added regressions beyond 254-byte truncation boundary plus valid controls; original negative cases retained. Previous baseline CI run 46291613658 confirmed 5/9 spy failures and 3/13 actual HTTP/Mailpit failures; PHPStan, SMTP failure, frontend, infrastructure and secret checks passed. Reviewed generated Composer lock: PHPMailer 7.2.0, PHPUnit 12.5.45, PHPStan 2.3.7 and 24 transitive dependencies; SHA256 9fab519e56fb66dc6601e2743206d1937fbef3c16c6dfca1049dfcf59d3c6438, Git blob 23a065dfa6f529078c47161d2a55e87f45e25df1, all dist sources GitHub; install now requires committed lock, validates manifest and checks installed lock byte equality. Current candidate requires new CI success, separately reviewed staging-to-main promotion and separate publication authorization. Production remains unchanged. Rollback of candidate via reviewed revert on staging; no production deployment or permission changes. No branch-protection enforcement configured.

## 2026-11-29 — Quality Gate consolidated in protected main
Current canonical repository: https://github.com/PrintiumStudio/lirocha-cleaning-services (private; organization GitHub Team). Owner created active branch ruleset 28347793 covering main and staging, requiring PR, GitHub Actions check quality-gate (integration 15368), conversation resolution, no force pushes/deletion, empty bypass list. Zero mandatory reviewer approvals temporarily for single-member organization; owner review remains mandatory by AGENTS.md. Strict up-to-date branch requirement is not enabled; verify base and exact tested head before promotion. Recommend independent review when another authorized collaborator joins. No automatic deploy.
Owner expressly approved PR #4 promotion of the frontend v3 source, reviewed PHP correction and QA. Candidate 3bb31048c13e39da2e9feac0292f91f94c702a93 passed push 46292543084 and PR 46292547252 (all five jobs). PHP 8.5.13: 13/13 email validation tests (39 assertions), 17/17 HTTP/Mailpit tests (203 assertions), PHPStan clean, SMTP failure handled, PHP lint 5/5, 17 private-path probes denied and HTTP 429 verified. Frontend 5 unit and 16 browser tests, build and Lighthouse thresholds passed; Gitleaks and dependency audits passed. Composer lock verified unchanged. Composer metadata warnings were accepted by standard validate; schema/lock errors and audit failures remain fatal.
PR #4 merged through protected GitHub PR with exact expected head, merge commit 81609e407a7fe85673b214cdb7a9512c40f0c434; tree identical to tested staging (14fc325d6dd0c7cea9c9e023b2d0dc9f6ce49f27). Previous main aeb69816e37d848afd244b028c831494b48df823 retained in history. Main CI run https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46298213115 started; check its actual final result before further promotion. This is repository-only publication; no production deployment, backend write, permission or VPS change authorized. Production remains v3 frontend with previous PHP; the PHP correction requires separate release authorization and validated backup/rollback. Roll back repository changes only via tested revert PR, never force push. Update docs through feature branch -> staging -> main, with required checks and owner review.

## Canonical Design & Engineering Standards v2.0 — owner-approved 2026-11-29
These eleven requirements supplement, never override, sections 0–9 and existing protected-system rules. Scope approval for Stage 1 audit and documentation only. No redesign, feature implementation, production mutation, permission changes, database creation or next-stage advancement is authorized.
1. LR-01: Act as an international agency designer. Original art direction, editorial craft, purposeful motion and distinctive voice; no generic AI/template language, stock-theme appearance or boilerplate design. Review originality manually before approval.
2. LR-02: Make Li Rocha a credible digital case study while retaining its essence, brand and working business functions. Awwwards-level ambition is a design target, not a promise of an award.
3. LR-03: Redesign the visually static navbar with interactive iOS-inspired glass, accessible contrast, keyboard navigation, touch, focus, reduced-motion and robust solid fallback. No imitation of a proprietary brand.
4. LR-04: Replace dated carousel presentation with cinematic art direction, responsive imagery, intentional interaction and accessible controls; retain meaningful content and pause/reduced-motion behavior.
5. LR-05: Integrate the logo professionally instead of a pasted JPG look; preserve verified original mark/proportions; inspect source artwork before vectorization or alteration.
6. LR-06: Connect website resources to a central Li Rocha Core on the VPS with a securely designed database and APIs. Audit existing services first; do not assume a database exists or migrate working services without separately approved scope. Least privilege, private data, authorization, validated server-side business logic, backups, migration and rollback.
7. LR-07: Responsive layouts across all supported screens, not merely absence of horizontal overflow; verify touch, keyboard, zoom, typography, orientation, browser/device matrix and accessibility.
8. LR-08: Deliver a complete professional footer with verified business information, navigation, contact, service areas and necessary legal/privacy links; current minimal copyright footer is not acceptance.
9. LR-09: Administrative area as a premium enterprise SaaS: approved workflow/role requirements, CRM, estimates, scheduling, work orders, staff, finance, communication, reporting, configuration and audit; scope and security design before implementation. Do not expose private operations publicly.
10. LR-10: Reformulate the experience while preserving existing verified palette: navy #081d70, green #087c13, white #fff, ink #24324b, border #cdd5e5. Preserve approved features and truthful claims.
11. LR-11: Incorporate the authentic logo into the design system and components, with responsive variants, clear space, contrast, sizing and consistent visual behavior. No unapproved rebrand.

Sequential gates: 1 audit; 2 design system; 3 navbar/brand; 4 hero/carousel; 5 pages/responsiveness/footer; 6 core/data; 7 3D estimate; 8 business suite; 9 full homologation; 10 owner-approved controlled deployment. Do not advance until previous stage has evidence for every mandatory acceptance criterion and owner homologation. No direct pushes to protected branches, bypass, or automatic deployment. Each stage delivers LR-01..LR-11 checklist with evidence, status, blockers, limitations, affected files, decisions, tests, rollback. Never mark an unmet requirement done or claim perfect fidelity/security. Proposed design QA targets: Lighthouse performance >=95, accessibility >=98, best practices >=95, SEO 100 (explicitly distinct from existing CI thresholds); LCP <=2.5s, CLS <=0.1, INP <=200ms when meaningful data available. No known high/critical audit vulnerabilities; regression checks all pass. Manual visual review and actual device testing required; no award guarantee. Current reference and audit: docs/audit/STAGE-01-BASELINE.md.

## Three.js permanent runtime (historical isolated preparation, 2026-11-29)
Owner approved preparation/homologation only, no production writes. Three.js 0.187.0 and @types/three 0.187.0 verified as npm latest on CI 46300210992, installed with npm ci and audit 0 known vulnerabilities; lock SHA256 96e7ef17014fe7e5406196828acc698822b9be68e1bf1cb27daded4117f7b546. Standalone three-runtime/ uses existing pinned Vite and TypeScript from frontend-v3 without changing its code/dependency manifest; self-hosted versioned ESM, local Draco files, license, no CDN; proposed static path /assets/three/r187/runtime.js. Existing frontend does not load it. Quality Gate adds required runtime tests; see three-runtime/DEPLOYMENT.md. Release requires green exact candidate, separately reviewed package SHA and backup/rollback, owner authorization before VPS write. No auto-deploy. Smoke tests are not full estimator visual homologation or physical mobile coverage.

## Three runtime optimization (historical authorized work, 2026-11-29)
Baseline CI 46300628430 failed the runtime size gate: 3,192,340 approximate bytes, gzip 795.77 kB, above 2,500,000 bytes. Other jobs passed; no release archive approved. Owner authorized named WebGL exports/tree shaking, on-demand OrbitControls and GLTF/Draco modules, deterministic hash-named chunks, updated strict archive allowlist and installer verification, no budget relaxation. Combined runtime JS (entry plus all lazy chunks, excluding separate decoder assets just as baseline) remains <= 2,500,000 bytes; browser checks enforce no optional loads until requested. Full Quality Gate rerun required. No production writes or merge authorization. Previous approved API was not deployed; asynchronous optional imports are a deliberate candidate-only API decision. Physical mobile and compressed GLTF decoding coverage still separate.

Optimization follow-up: Vite candidate a37c23828c50026faafc194fba73622340e6045e produced 695,717 bytes entry+chunks, but the public allowlist rejected extra Draco files emitted by Vite's asset URL processing. Use existing locked esbuild 0.28.2 directly for ESM tree shaking/splitting without asset rewriting; keep a single explicit local decoder set and original 2.5 MB JS ceiling. Re-run all tests; do not declare release until exact CI passes. Frontend Vite configuration unchanged.

## Current consolidated state — 2026-11-29 (takes precedence over historical status)
Owner authorized isolated consolidation of PRs #5, #6 and #7 only, with complete Quality Gate and preparation for protected promotion. No promotion, closure of source PRs, deployment, VPS service or permission alteration authorized. PR #8 (animated brand) stays separate and unchanged at 091942f30f1cdfbdd708d75c8a0d92a23f7c0f8e; both exact CI runs 46326166579 and 46326162587 passed all five jobs, 28 browser cases each. It must be revalidated against any consolidated base before later promotion, and does not waive Stage 1.
Repository PrintiumStudio/lirocha-cleaning-services, main 81609e407a7fe85673b214cdb7a9512c40f0c434, staging 3bb31048c13e39da2e9feac0292f91f94c702a93 at start; protected ruleset 28347793 requires quality-gate, PR and conversation resolution; no bypass or force push/deletion. Main CI 46298213115 completed success. Original PHP checksum in production owner-confirmed 0c5e2f1d128da5839613a3c8c919dd57291b4e7a7906245690045d5122bfb4b4; reviewed CR/LF corrected version in Git main only; no live correction deployed. Do not claim the backend or gate is missing.
Three.js r187 runtime candidate 83192677228b0247a5930832c988f81b0f684ef6 passed all six jobs in runs 46301499545 and 46301505024, 691194 bytes combined JS, exact release ZIP SHA256 72893706c8faa2656f5bb73c490794c77a7b8150f10eb26f85da24b11bfe4f31. Owner manually installed the exact approved archive as root. SentinelX verified nine file hashes, HTTPS 200 and MIME types, original home/controller unchanged; runtime is available but not imported by the current frontend. Do not reinstall. Real compressed Draco decode, live WebGL and physical GPU tests still unverified. New consolidation preserves all PR6 executable code and workflow blobs unchanged, and repeats all six jobs; no automatic deployment.
Stage 1 automated audit complete: 12 live viewport captures, 15 isolated cross-engine cases, 6 overflow findings at 200% root text sizing, median Lighthouse 98/99/96/92 (SEO target 100 not met), LCP 2.33s, CLS 0.035. Database inventory found SQLite components but no dedicated Li Rocha database server identified; Stage 6 design/installation separately authorized. Daily backup purchased per owner, available recovery points reported, manual snapshot owner-confirmed 2026-11-29 23:37 UTC expires 2026-11-30 23:37 UTC. A snapshot does not establish isolated restore readiness. Stage 1 remains unhomologated pending isolated recovery evidence and actual device/assistive-tech coverage; Stage 2 locked. See docs/audit/STAGE-01-BASELINE.md for full evidence, backlog, remaining uncertainties and 11-rule status. No new services or production changes during consolidation.
Documentation provenance: PR5 content is an exact prefix of PR7 in all three master files; use PR7 master documents once, append PR6's two unique historical runtime sections once, preserving original evidence and authorization boundaries. Historical statements are dated records, not current authorization or system status. PR5/6/7 source commits retained unchanged for traceability. Rollback of eventual repository promotion through reviewed revert PR; no live rollback needed for isolated consolidation. All eleven LR-01..LR-11 requirements remain recorded and no redesign requirement is declared implemented by this consolidation.


## Owner decision — 2026-11-30: conditional Stage 1 and Stage 2 start
Owner explicitly authorized conditional Stage 1 homologation, deferring complementary local accessibility checks while retaining all security/accessibility release blockers, and authorized isolated Stage 2 start and incorporation of the master v1.0 plus original references in a dedicated branch. This dated decision supersedes only earlier Stage 2 lock status, not mandatory release criteria or AGENTS.md section 0. No merge, deployment, permission or infrastructure changes. Ten stages remain in sequence. See docs/product/README.md and docs/design-system/STAGE-02-SCOPE.md. The detailed Stage 2 file proposal requires exact approval before source implementation; this initial commit is documentation only. Production remains frontend v3; original PHP CR/LF weakness remains uncorrected in production. Stage 3 is not authorized.


## Owner decision — 2026-11-30: Stage 02 conditional homologation
Stage 02 implementation cdb452ddd2210422d2e7c010bfaa68f66384d09e passed all six Quality Gate jobs (46450552187), 24 browser tests and five existing unit tests. Owner expressly conditionally homologated Stage 02 with outstanding tests retained and authorized isolated Stage 03 Glass navbar/PR11 animated brand scope only. See docs/design-system/STAGE-02-HOMOLOGATION.md. No merge, deployment or Stage 04 authorization; all release blockers and AGENTS §0 remain.


## Stage 03 homologation dossier prepared — 2026-11-30
Stage03 tested head 769d2be6d6b1602b206923171f8f858b144cc9b1, CI46454860107 all six jobs pass, 44 Chromium cases and five existing unit tests. Owner requested documentation and Stage04 proposal; conditional homologation not yet granted. Nonsticky header deviates from Master v1.0 sticky requirement, requires owner decision. All release blockers retained. See docs/design-system/STAGE-03-HOMOLOGATION.md and STAGE-04-HERO-CAROUSEL.md. No Stage04 code/branch, merge or deployment authorized.


## Owner decision — 2026-11-30: Stage 03 conditional homologation
Owner explicitly conditionally homologated Stage03 (tested 769d2be6d6b1602b206923171f8f858b144cc9b1, CI46454860107 success), temporarily accepted nonsticky navbar while retaining original sticky requirement for later review, and authorized exact isolated Stage04 scope in docs/design-system/STAGE-04-HERO-CAROUSEL.md. All outstanding acceptance/release gates remain. No merge, deployment or Stage05 authorization.


## Stage 04 homologation dossier prepared — 2026-11-30
Stage04 tested head 691e73b013488d2db079f70496978628b2dd81b1, CI46456964653 all six jobs pass, 56 Chromium cases and five existing units. Owner requested documentation and Stage05 proposal only; conditional homologation not yet granted. Strict lab metrics and manual checks pending. No approved legal/privacy routes found; LR-08 remains incomplete pending owner-approved policy text/URLs. See docs/design-system/STAGE-04-HOMOLOGATION.md and STAGE-05-PAGES-FOOTER.md. No Stage05 code/branch, merge or deployment authorized.


## Owner decision — 2026-11-30: Stage 04 conditional homologation
Owner explicitly conditionally homologated Stage04 (tested 691e73b013488d2db079f70496978628b2dd81b1, CI46456964653 success) and authorized the exact isolated Stage05 scope in docs/design-system/STAGE-05-PAGES-FOOTER.md. All pending evidence and legal/privacy document approval retained; no Stage06 authorization, merge or deployment.


## Stage 05 homologation dossier prepared — 2026-11-30
Stage05 tested head 9852c544a4aa2d8596f15c227848fd153e223629, CI46465837394 all six jobs pass, 68 Chromium cases and five existing units. Owner requested documentation and Stage06 architecture/scope only; conditional homologation not yet granted. Legal links, manual evidence and all prior release blockers remain. Owner clarified no dedicated database exists and PostgreSQL was previously suggested. Proposed isolated PHP 8.5/PDO PostgreSQL core with private PostgreSQL lab and additive mandatory CI job; supersedes SQLite alternative. No VPS installation or legacy integration authorized. See docs/design-system/STAGE-05-HOMOLOGATION.md and docs/core/STAGE-06-CORE-ARCHITECTURE.md. No Stage06 branch/code, merge or deployment authorized.


## Owner decision — 2026-11-30: Stage 05 conditional homologation
Owner explicitly conditionally homologated Stage05 (tested 9852c544a4aa2d8596f15c227848fd153e223629, CI46465837394 success), retaining every pending item. Owner authorized isolated Stage06 PostgreSQL 18/PHP 8.5 implementation and mandatory additive CI job according to docs/core/STAGE-06-CORE-ARCHITECTURE.md at b2ef7f3. No VPS installation, existing infrastructure change, quote integration, merge, deployment or Stage07 authorization.


## Stage 06 homologation dossier prepared — 2026-11-30
Final tested head 0463d1a6eeef93cc0b2acc0fd658a6c80c19b8f8, CI46473432047 seven jobs pass, 57 Core assertions and private HTTP smoke, 68 browser and five existing units. Owner requested documentation and Stage07 scope only; conditional owner homologation pending. See docs/core/STAGE-06-HOMOLOGATION.md and docs/estimator/STAGE-07-INTERACTIVE-3D-ESTIMATE.md. Exact original TXT/HTML reopened, PNG blob verified but pixels unavailable; direct visual comparison required. Stage07 proposed isolated 7A frontend/Three.js/price parity/private calculation and mock form handoff, protected legacy quote integration 7B needs separate exact exception; no public wiring, no VPS, no merge/deployment. All previous release blockers retained.


## Owner decision — 2026-11-30: Stage 06 conditional homologation
Owner expressly conditionally homologated Stage06, tested 0463d1a6eeef93cc0b2acc0fd658a6c80c19b8f8 CI46473432047 7/7, retaining all pending items. Owner authorized branch feature/stage-07-interactive-3d-estimate and exact isolated Stage07A scope in STAGE-07-INTERACTIVE-3D-ESTIMATE.md at 91eb3e2, original references, Three.js r187, canonical pricing, no dependencies, separate 7B protected integration authorization. No merge, deployment, VPS changes, real data or SMTP.


## Stage 07A homologation dossier prepared — 2026-11-30
Final tested head 3742c77e0a33e109093ec28b489dd8f39493b2a6, CI46492322860 7/7, 84 Chromium, 5+74 units, 350 PHP estimator assertions and 57 Core assertions; legacy 13/39 spy and 17/203 HTTP, SMTP failure handled. Owner requested docs-only conditional dossier and exact protected Stage07B exception proposal, not implementation/acceptance. See docs/estimator/STAGE-07A-HOMOLOGATION.md and docs/estimator/STAGE-07B-QUOTE-INTEGRATION.md. Proposed reuse private calculator/config, structured-only strict validation and verified acknowledgment, default-off flagged disposable lab, actual PHP/Mailpit browser test; no Core DB/persistence, no protected backend changes until explicit approval. Direct PNG visual comparison and all prior release blockers retained. No merge/deploy/VPS writes.


## Owner decision — 2026-11-30: Stage 07A conditional homologation
Owner expressly conditionally homologated Stage07A, tested 3742c77e0a33e109093ec28b489dd8f39493b2a6 CI46492322860 7/7, retaining all pending items. Owner authorized branch feature/stage-07b-quote-integration and precisely the 18 files in STAGE-07B-QUOTE-INTEGRATION.md at b85488e13aa1be719d4809a0005833b80a973020, including specific protected endpoint exception, lab Mailpit only, no dependencies, no live mail, VPS, merge or deployment. Documentation CI46494239215 still running when approval recorded; exact tested implementation already passed.


## Owner standing instruction — 2026-11-30
Through the ten-stage roadmap, inspect failed Quality Gates, diagnose and implement corrective fixes within already approved exact development scopes and isolated branches without requesting individual approval for each correction. Re-run all applicable tests, retain original assertions/security gates, record actual evidence in GitHub and SentinelX. This limited standing correction authorization supersedes per-fix approval only; it does not authorize new feature scopes, protected-system exceptions outside an already approved scope, access changes, merge, VPS or production deployment. Owner requests a consolidated report at 10/10, not routine interim reports; disclose genuine blockers rather than claim unsupported completion. Manual/physical/production evidence and explicit release authorization remain mandatory. No invented 100%.


## Stage08A passing evidence and protected 08B scope — 2026-11-30
CI46509543219 7/7, 3/3 private admin browser, existing Core57 and estimate350; tested97f195f. See docs/admin/STAGE-08A-PRIVATE-WORKSPACE.md and STAGE-08B-CRM-OPERATIONS.md. Next protected extension uses exact 13 paths and narrow SQL grants in disposable lab only; separate explicit authorization required before implementing new Core operations/migration, no real permissions or production changes. Existing standing correction authority applies within approved scopes. No false 10/10 claim.


## Stage08B passing evidence and proposed 08C scope — 2026-11-30
CI46516707115 7/7, 342 new admin assertions, 4/4 private browser, existing Core57 and estimator350; tested6cc5fe2. See docs/admin/STAGE-08B-CRM-OPERATIONS.md and STAGE-08C-GOVERNANCE-FINANCE.md. Next exact 13-path protected lab exception covers internal USD billing drafts, synthetic team assignments, private CMS drafts, explicit synthetic consent and notification drafts, narrow grants. Owner approval of new rules required; no real payments, messages, public publication, role changes, VPS, merge or deployment. Standing scoped correction authority applies. No 10/10 claim.


## Stage08C automated evidence — 2026-11-30
Tested 4a63b7e6c1c8319297dd9386c15dfaab650600ea tree900d934e3bfd983fe85846a3d8f66bc72ab017df, CI46520557060 completed 7/7. Core142210177663: 57 legacy,350 estimator,342 CRM,116 governance assertions; 5/5 private admin browser scenarios (13.1s), private HTTP smoke, isolated Core/admin lab, synthetic restored hashes. Legacy backup .087s restore .055s 100777 bytes total3.589s peak2097152. Backend142210176796, infrastructure142210177510, secrets142210177521, runtime142210177610, frontend142210178057, final142215393508 passed. Stage08 laboratory functional gate passed; not production acceptance, legal billing/employee accounts/public CMS/real messaging/real consent/multi-crew and external integration remain deliberately disabled. No production operations. Owner requested proceed to Stage09.

## Owner decision — Stage09C Smart Logistics
Owner confirmed target service policy MA/NH within 60 minutes of the Manchester base and authorized the fourteen-file isolated Stage09C scope described in docs/admin/STAGE-09C-SMART-LOGISTICS.md. This is a pending expansion, not authorization to change the existing public city catalogue, quote pipeline, production service claims, schedules, grants, database, real customer data or external service integrations. Private read-only single-crew recommendations using manually supplied travel inputs only. Existing section 0 and all release blockers apply. No merge/deploy.


## Stage 09D — isolated live tracking foundation
Owner authorized isolated development only. Scope, consent, privacy, status, pending UI/Android/map work, and requested Stage09E configurable service areas: docs/admin/STAGE-09D-LIVE-TRACKING.md. No production changes, merge or deployment; all release blockers retained.

## Stage 10K — Smart Automation & Skills Engine (isolated candidate)
The owner-approved exact 40-path development scope is documented in docs/admin/STAGE-10K-AUTOMATION-SKILLS.md. All existing canonical authorization and protected-system rules remain authoritative. The 20 versioned skill documents are guidance, not execution authority; only the ten explicit PHP read/preview handlers may run in the disposable lab. Rules are owner-scoped, manually evaluated, version-pinned, dry-run and separately approved before creating one internal review task. No underlying commercial writes, arbitrary shell, external providers, autonomous agents, cron, automatic merge or deployment. Preserve the previously homologated Worktrunk runner-only pilot and all seven Quality Gate jobs. No changes to production or VPS, Home, Android or prior approved branches; scope changes need fresh owner approval. Candidate status is not final until exact CI evidence is recorded.
