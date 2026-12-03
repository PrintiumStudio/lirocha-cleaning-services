# Stage 11C — Operational Experience
Status: authorized isolated candidate; CI and owner acceptance pending. No publication.

## Authorization
Owner approved SentinelX rev215 exact 33 paths, based on homologated 11B fa30c3d74345ebdef9a9d4fe60bcfff0c0660fb4 (Quality Gate 47002020234). Branch feature/synmeron-experience-11c. Canonical rules 1/2 apply. No new dependencies, Core runtime or test files, workflow change, Home, Android, AGENTS.md, VPS, production DB, merge or publication.

## Exact files
New under frontend-v3/experience/: operational.html; src/operational-main.tsx; src/workspace/operations/{registry.ts,schemas.ts,controls.tsx,ModulePanel.tsx,operations.css,modules/{CRM,HomeDNA,SmartQuote,SmartBooking,Logistics,Coverage,Tracking,Quality,Finance,Governance,Inventory,Academy,Airbnb,Enterprise,Automation,SmartAI}.tsx}; tests/operations.spec.ts; playwright.operations.config.ts. New docs/experience/STAGE-11C-OPERATIONAL-EXPERIENCE.md. Modified under frontend-v3/experience/: vite.config.ts; src/workspace/{api.ts,session.ts,Workspace.tsx}; lab/{gateway.mjs,run.mjs}; README.md. 26 new, 7 modified, no changes to other files.

## Blocks and scope
B1: isolated third entry and UI registry, typed field construction and runtime response validation, fixed method/path query allowlist, same-origin bounded transport, semantic accessible design. No arbitrary API/JSON editor; values rendered in selected structured fields and expandable record details, sensitive keys filtered, local search limited to loaded page. 69 distinct registered operation IDs, 16 admin modules; see registry.ts for exact route/role/form/response definition. 11A/11B existing entries and all 158 prior tests preserved.
B2: CRM lists/details and explicitly confirmed lead create/transition/convert, Home DNA client property/history, Quote policy/calculation/saved proposals, Booking capacity/preview/proposals. Quote and booking previews authorize no booking. Manual travel fields, no live traffic.
B3: logistics context/recommend with operator-entered travel matrix, coverage policy/states/localities/evaluation, existing authorized tracking status only, quality list/detail/metrics. No GPS collection, capability issuance or real evidence download.
B4: Finance internal USD reports/documents (no payment, bank, export or accounting certification), Governance directory/assignments/billing summary and explicitly confirmed owner team create, Inventory list/report, Academy training report/curriculum/enrollment/certificate verification.
B5: Airbnb calendar/rental/stay/turnover list and detail and manual turnover preview, Enterprise dashboard and accounts/sites/contracts/tickets, Automation skill/rule/run read and fixed safe preview intents, Smart AI catalog/activity/reviews and fixed read-only preview intents. No autonomous actions, real notification, channel sync, scheduler or generative external model. Existing legacy modules remain unchanged; full write parity, advanced road input UX, advanced preview parameter combinations, portal credentials and remaining writes not in this release.
B6: independent gateway profile bound to same real disposable A/B upstreams only. Existing default 11B gateway still exposes five prior APIs; new profile exact 69 extra method/path pairs with only canonical bounded GET list query. Recheck tenant/context and me before and after each operation; server RBAC/entitlements authoritative, scoped results memory-only, abort/epoch on logout/offline/expiry. No automatic retry; ambiguous writes require record verification, not rollback. Only four write operations enabled; all other POSTs are existing read/preview contracts. No cross-company or platform access. Local auth/release rollback does not undo persisted business records.

## Validation and acceptance
Mandatory existing lab/run.mjs builds all three entries and hashes assets, runs original 12 11B tests, closes gateways, creates fresh isolated pair for 24 new tests. Real fixtures use already homologated APIs only in disposable CI; no production. Cases: 16 module workflows (actual responses incl explicit empty/missing/paused states), 8 isolation/security/resilience/UI/registry cases. Controlled malformed/delayed/ambiguous transport tests separately identified. Target 182 specified browser cases (158+24), 7/7 Quality Gate on exact commit; verify TypeScript/build, route scope, all tests, recovery and no new deps. No homologation claim until logs.
Owner checklist after approved publication, each initially unchecked:
- [ ] Validate the release ID, SHA, exact file manifest, URL, timestamp, build hashes and rollback reference.
- [ ] Sign in as owner/staff/viewer, compare allowed operations and company identity, verify no tenant switch or private storage.
- [ ] CRM: inspect lists, create synthetic lead with confirmation, change status, convert, verify client in same tenant.
- [ ] Home DNA: load a client/property and history; verify room profile and record-level access.
- [ ] Quote/Booking: compare policy, preview and saved proposals; no authorized booking.
- [ ] Logistics/Coverage/Tracking: inspect actual route context and supplied evidence, locality, existing tracking status; no GPS or live traffic claim.
- [ ] Quality/Finance/Governance: compare inspection and report counts, USD amounts, team directory; owner-only writes and no payment.
- [ ] Inventory/Academy: compare stock report and training/certification states.
- [ ] Airbnb/Enterprise: compare calendar, turnover, accounts/sites/contracts/tickets; no external sync.
- [ ] Automation/AI: verify real catalogs and previews, no automatic execution.
- [ ] Verify keyboard, responsive views 320/390/768/1280, both themes, logout, role/entitlement loss and offline cleanup.
- [ ] Verify exact CI evidence and approved release smoke checks; sign off separately.
Before publication rollback is abandon candidate or revert only these 33 paths. Future publication requires separate approval of target, tested prior immutable release and rollback; post-publication checks and owner checklist required. Never claim rollback of accepted business writes by changing the frontend. No release or merge now.

## CI remediation 1 — 2026-12-02 EST
Run 47018010794 at 401232bbb2efcb7025e608caf624ba2e685c522d: 22/24 new browser scenarios passed; Core failed and final gate correctly failed, five other jobs passed. Academy missing owner-scoped enrollment is deliberately mapped to 409 by existing AcademyProgress::row / AcademyIntelligence::handle; test now requires that exact status, conflict message and no private result. Resilience test used ambiguous role=status locator while workspace and operation status were both present during asynchronous failure handling. Scope assertions to existing signed-out .ws-message[role=status], requiring actual fail-closed transition for offline/malformed/ambiguous write, still require no private result and single attempt. All 24 cases retained, no skip/retry/timeout changes, no production or backend modifications. Only existing authorized test and documentation paths changed. New exact-SHA CI required before acceptance.
