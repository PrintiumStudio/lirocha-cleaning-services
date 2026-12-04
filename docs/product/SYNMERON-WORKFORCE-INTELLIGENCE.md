# SYNMERON Workforce Intelligence — competitive benchmark and technical feasibility

**Record:** WFI-P0 / v1.0 — 2026-12-03  
**Status:** owner requested documentation only; proposed roadmap, not implementation authorization or product release.  
**Brand:** SYNMERON — One Platform. Infinite Possibilities.  
**Repository:** private PrintiumStudio/lirocha-cleaning-services.  
**Verified baseline:** 11E commit `9f8feedd2cdc3c89b584bd97bd0ec12e1acd45e7`, [Quality Gate 47221698076](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/47221698076), seven jobs successful. SentinelX master context sxc_390D1H9J revision 237. 11F remains separately planned and requires approval.

## 1. Objective and sources

Build a universal workforce layer for Cleaning (residential/commercial), Painting, Construction, Framing, Epoxy Services and Landscape, with future vertical adapters. Reuse the existing CRM, scheduling, job, identity, logistics, quality, finance and academy contracts. Start with independent language preferences and a simple field-worker experience. Do not copy competitor UI, artwork, code or proprietary data.

Public benchmark, checked 2026-12-03:
- Owner-supplied e-Helper advertisement screenshot: three mobile views (English, Portuguese, Spanish), daily greeting, shift clock, next job, start job, office contact and bottom navigation for today, schedule, payroll, notifications and account. Some Portuguese labels are mixed-language. Screenshot is evidence of advertised UX only, not proof of implementation or a licensed asset; not copied into this repository.
- [e-Helper App Store listing](https://apps.apple.com/us/app/e-helper/id6773191557): vendor describes scheduling, customer/property/team records, quotes, invoices, payments, pay history, messages, notifications, task execution, directions, time punches, photos and incidents, with English/Portuguese/Spanish support.
- [Google Play listing](https://play.google.com/store/apps/details?id=com.ehelper.app).
- [Vendor commercial site](https://get.e-helper.app/): workforce/business management features.
No authenticated competitor access, source code review, independent field/device test, security audit or verified feature parity. GPS implementation, precise tracking behavior, offline architecture and payroll compliance are not established from the screenshot. Public claims are not certification. Do not infer competitor feature absence.

## 2. Fit-gap and reusable foundations

All existing statuses below refer to tested isolated scope, not production readiness. 11E CI is a baseline, not WFI evidence.

| Capability | Existing SYNMERON foundation / gap | Proposed delivery |
|---|---|---|
| Individual language | Professional portal is US-English; no verified universal per-user preference | WFI-01 local catalog and preference |
| Today / weekly schedule | 10F assigned jobs, bounded pagination, assignment fingerprint; Smart Booking / Logistics | WFI-03 localized mobile projection, reuse authoritative assignments |
| Clock In/Out | 10F job-level check-in/pause/resume/check-out | WFI-02 separate shift ledger from job time, review and exceptions |
| Start/Finish Job | 10F time events are review records, not job status writes | WFI-02 explicit authorized job lifecycle integration |
| GPS | 09D tracking foundation and 10F optional one-time proximity check; no coordinate persistence in professional portal; real devices and retention unresolved | WFI-07 consent-aware scoped tracking; no off-shift tracking |
| Before/after | 10G synthetic PNG evidence only, consent and access expiry | WFI-04 real private photo pipeline |
| Checklists/incident | 10F basic tasks/incidents; 10G quality and corrections | WFI-03/04 reuse versioned lists and independent verification |
| Payroll | 10H synthetic USD ledger, no payroll | WFI-06 approved time and gross pay preview, not tax processing |
| Office chat | No verified general internal chat; enterprise site tickets are not chat | WFI-05 scoped conversations |
| Notifications | No verified real push delivery | WFI-05 in-app inbox; WFI-07 evaluate push delivery |
| Offline | 10F scoped PWA shell and bounded manual event queue; no complete native offline capability | WFI-09 robust account-bound sync; WFI-03 UI distinguishes offline state |
| CRM/quotes/invoices | Existing CRM, Smart Quote and Finance; isolated tested workflows, no real payment authority | Reuse, no duplicated ledger |
| Training / AI | Academy and separate Helena agent | WFI-08 read/preview contract only after coordination |

Internal references pinned to verified 11E baseline: [10F](../admin/STAGE-10F-PROFESSIONAL-PORTAL.md), [10G](../admin/STAGE-10G-QUALITY-INTELLIGENCE.md), [10H](../admin/STAGE-10H-FINANCE-INTELLIGENCE.md), [09D](../admin/STAGE-09D-LIVE-TRACKING.md). 10F uses separate professional accounts/sessions, assigned schedule, explicit instruction publication, time-window and replay checks, optional online location, IndexedDB queue max100/24h, reauthentication and manual sync. No payroll, real photo or automatic work order completion. 10G synthetic evidence metadata and deterministic images, no actual customer photos. 10H balanced synthetic ledger, no fiscal/payroll/bank integration. 10O database-per-tenant and license/RBAC guards must remain authoritative; only Cleaning is operationally supported in existing catalog, other five verticals require adapters.

## 3. UX and architecture proposal

A modular monolith with current PHP/PostgreSQL and React/TypeScript; native professional Android is a separate future app, not the customer app or administrative app. No new dependencies or paid external services assumed. Validate every proposed API against existing contracts before scope approval. No direct database access from client. Keep stable canonical domain codes and IDs; present translated labels, never translate authorization keys or persist translated status as business state. Tenant-specific policy and role intersection enforced on server; separate admin, professional, customer and platform identities/origins. Existing session, assignment, entitlement and revocation rules remain in force.

Conceptual screen (original SYNMERON navy/teal styling; demo data only):
- Today header and per-user language picker; date localized; workday shift card, clock in/out, explicit offline and pending state.
- Next assigned job: service type, approved minimal location, time window, duration, crew and job status; start/finish distinct from shift punches; prevent invalid state transitions.
- Office contact; tabs Today, Schedule, Payroll/Pay, Alerts, Account.
- Employee sees only assigned work and own pay records; owner reviews actual events and exceptions; no silent auto-pay, employee scoring or termination.
- Three independent locales en-US, pt-BR, es-US (Spanish variant proposed). Date/time, currency (USD for US company), units and business timezone separate from language; timezone stored as IANA zone and UTC timestamps; daylight-saving ambiguity tested. UI language does not change financial amounts.
- Local static translation catalogs keyed by stable IDs; fallback to English; language preference bound to authenticated identity, explicit consent for cross-device persistence, no credentials in browser storage. Local translation of UI/status/checklists/templates, not automatic translation of free-form text. Preserve original messages; any future translation display separately labeled and optional. No external translation API.
- Native client separation of UI/domain/data, approved encrypted local storage for minimal data, clear session/revocation policies; no sensitive photo/GPS offline caching without specific approval. Web/PWA initial proof possible before native device certification.

## 4. Proposed roadmap and acceptance criteria

Dependency ordering: complete 11F first and coordinate with DB audit/admin app roadmap, Dot and Helena owner. WFI numbers are a separate planning namespace, not replacement of official milestones. WFI-03 mobile shell can be online-first prototype; full offline acceptance belongs to WFI-09. WFI-05 in-app alerts precede device push in WFI-07. Each phase requires separate exact paths, API/table changes, dependencies, threat model, risks, rollback and owner authorization before development.

| Stage | Scope / deliverable | Acceptance target (not executed) | Relative complexity |
|---|---|---|---|
| WFI-01 Universal Language Engine | local en-US/pt-BR/es-US catalogs, independent locale preference, fallback and formatting; begin admin-only pilot, professional/client integration requires coordination | all approved keys mapped; locale persists only for own identity, locale switch preserves data/role, fallback and injection tests, language accessibility and responsive layouts | Low |
| WFI-02 Smart Workforce & Time Clock | shift start/end, break, per-job events, overlap prevention, manual corrections and audit; distinguish paid time from job time; UTC/device/server timestamps | legal transitions, duplicate and concurrent events, DST, cross-tenant/worker denial, no auto-pay or false completion; approved review | Medium |
| WFI-03 Professional Mobile Experience | separate worker experience with today/week, details, checklists, pay preview and inbox navigation; native Android proposal, no customer/admin app changes | assigned-record isolation, session expiry, accessible layouts, physical-device tests before release, explicit unavailable features | Medium-high |
| WFI-04 Job Evidence & Photo Management | camera/library, before/after categories, authorized private upload/storage, consent/policy, retention and deletion, metadata minimization | content/size/type validation, EXIF stripping, malicious image handling, private ACL, revocation/expiry, deletion and backup policy tests; no public URL | Medium-high |
| WFI-05 Smart Communication Center | tenant-scoped office/worker threads, authorized membership, in-app inbox, read receipts, opt-in notifications; no external sends | cross-tenant and role denial, rate limits, safe rendering, unread count, replay, retention and no credential leakage | Medium |
| WFI-06 Payroll Intelligence | approved timesheets, wage/rate version, gross estimate, review and export; accounting adapter preview | integer cents, rounding and overtime policy tests, correction/audit, no real payroll/tax filing or transfer; legal/accounting signoff before real use | High (full fiscal payroll very high) |
| WFI-07 Live Tracking & Notifications | reuse consent and tracking contracts, scoped job/location status, device alert transport feasibility | no off-shift tracking, revocation, stale fix and accuracy handling, battery/permissions/device tests, retention and delivery tests; no push service selected yet | High |
| WFI-08 Helena AI Integration | coordinate with dedicated agent; approved read-only/preview contracts for guidance and optional translation evaluation | scoped authorization, source/translation provenance, uncertainty and approval, no autonomous employment/financial/scheduling writes, no external models assumed | High |
| WFI-09 Offline Synchronization | expand bounded account-bound queue, idempotent events, expiry, conflict review and reauth | network loss/restart, duplicate/reordered events, wrong account/tenant, revocation, stale assignment, offline/online clock drift, explicit failed sync | Medium-high |
| WFI-10 Full Workforce Homologation | integrate approved stages and six-vertical adapter boundaries | all exact candidate gates, device/manual accessibility, recovery, security and privacy review; no unsupported vertical activation or production claim | High |

## 5. Security, data, and legal gates

- Separate shift, job, approval and pay events. Append-only history or equivalently audited correction; no destructive edits to approved work history. Idempotency by scoped key and payload fingerprint where supported, server-side validation of concurrency, no silent replay after ambiguous result.
- All data queries and media paths must honor tenant, identity, assignment, entitlement and role. Enforce least privilege; no cross-tenant sharing, hidden navigation is not authorization. Explicitly test reassignment, suspended license, account expiry and revocation.
- Minimize GPS, photos, messages and worker pay data; access logging without PII/secret payloads, encryption/retention/deletion/backup lifecycle reviewed separately. Avoid collecting location outside necessary work scope. Do not treat GPS alone as wage evidence or deny legitimate time records solely due to sensor failure.
- Payroll in first scope is internal gross-pay calculation and export, not wage-law/tax certification. Classification, breaks, overtime, compensable travel, local/federal requirements, notice, record retention, tax withholding, filing, benefits and actual payments require qualified jurisdiction-specific review before production. No assumption that one rule fits all states or countries.
- Push delivery, real camera/GPS and native secure storage require device and platform validation. No paid dependencies, vendors or third-party account actions unless separately authorized. Free-form translation is distinct from UI localization.
- No real customer or employee data in tests, no external notifications, production transfers or payroll transactions.

## 6. Engineering and governance

Apply SYNMERON Engineering Excellence Standard (SentinelX rev221), MIT/Harvard public educational practices already registered, canonical rules 1 and 2, private repo, protected branches, additive scope, no Copilot, no merge/deployment without separate approval. Preserve AGENTS.md, Dot-owned customer site/app, Helena AI agent scope, existing Android, backend and DB unless specifically authorized. Coordinate file ownership and dependency graph before parallel work; no conflicting commits. Documentation-only request authorizes this record, not any WFI implementation.

Ten proposed technical gates: (1) exact authorized diff and baseline; (2) contracts/schema and build; (3) functional positive/negative tests; (4) identity/roles/tenant/entitlements; (5) concurrency/idempotency/state; (6) localization/accessibility/responsive; (7) privacy/security/faults; (8) offline/device/latency as relevant; (9) prior regression and backup/restore as relevant; (10) traceability, actual GitHub Quality Gate, rollback and limitations. No skip, weakened test or unsupported 10/10 claim. Actual test evidence must refer to exact commit; existing seven jobs retained; no new workflow here. Manual/legal/device gates clearly separate. For publication rule 2 checklist: environment, exact SHA, timestamp, paths/hashes, routes/roles, config/migrations, screenshots/links, tests, health/backup/rollback and unchanged components; publication needs separate approval.

## 7. Recommendation and decision log

Prioritize WFI-01 after 11F; language catalog can reuse the current stack without paid APIs. Benchmark simplicity is a UX target; Home DNA, Smart Quote, logistics, Academy, Quality, multi-tenant, White Label, and Helena coordination are candidate differentiators, not claims of competitor absence or commercial readiness. WFI naming, proposed locale variants, dependency sequence and design decisions are recommendations, not approved build scope. No cost estimate or completion date promised. No WFI code, DB migration, app, integration, workflow, release or merge is authorized here. Next deliverable: exact WFI-01 scope and acceptance plan for owner approval. Rollback this documentation-only change by abandoning the isolated branch or a reviewed revert; no runtime effect.
