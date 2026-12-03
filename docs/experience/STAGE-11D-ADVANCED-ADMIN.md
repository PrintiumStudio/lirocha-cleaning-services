# Stage 11D — Advanced Admin Management
Status: owner-authorized candidate, exact-commit technical homologation pending. Not published.
Authorization: SentinelX revisions 220 (23 paths, 20 operation IDs, 32 tests) and 221 (Engineering Excellence Standard); base 11C fa26a2d6d8f22c9df673584e6f988f8055fa549e, Quality Gate 47023455865. Branch feature/synmeron-experience-11d. Canonical rules 1/2 and administrative-only ownership rev217 apply. No new dependencies, Core/DB/migrations, customer/professional portal UI, existing Android/Home, AGENTS.md, workflow, VPS, main/staging, merge or deployment.

## Exact paths
New under frontend-v3/experience/: advanced.html; src/advanced-main.tsx; src/workspace/advanced/{registry.ts,contracts.ts,AdvancedPanel.tsx,CommandCenter.tsx,ServiceFlow.tsx,ScheduleBoard.tsx,RoomEditor.tsx,QuoteBooking.tsx,TeamQuality.tsx,InventoryMaster.tsx,advanced.css}; tests/advanced.spec.ts; playwright.advanced.config.ts. New docs/experience/STAGE-11D-ADVANCED-ADMIN.md.
Modified under frontend-v3/experience/: vite.config.ts; src/workspace/{api.ts,session.ts,Workspace.tsx}; lab/{gateway.mjs,run.mjs}; README.md. 16 new, seven modified. The three previous entries and their gateway permissions/tests remain intact; fourth opt-in profile only.

## Functional contracts and invariants
89 registered operational IDs total (69 previous + 20 new), 22 write IDs (four previous + 18 new), excluding five auth/control endpoints. All route methods, field schema, role restrictions, projection, keys and preview pairing are defined in advanced/registry.ts. No arbitrary path or raw JSON form.
- CRM: canonical estimate v1 with ordered 1–40 rooms, explicit status transitions, job creation from accepted estimate, schedule with valid America/New_York timestamp and explicit UTC offset (DST gaps rejected; folds require a valid explicit offset), job state transitions, owner audit page. Owner/staff writes, owner audit; server overlap guard authoritative. Schedule board reads 25 records at a time, filter is local. No bulk mutation or drag-and-drop commit.
- Home DNA: owner create; owner/staff revise subject to existing record grants, load current profile and revision before confirming. Preserve existing room keys; generated unused keys for additions. Sum room sqft <= property sqft, typed surfaces/pets/preferences/restrictions. Server revision conflict authoritative. No access-grant mutations.
- Quote: owner save reviewed calculation with explicit current property and policy revision, exact normalized preview comparison repeated immediately before write. Server recalculates within original transaction. Request key per intent; no claim of replay safety or booking authorization.
- Booking: owner save capacity version, save proposed series for one eligible team, cancel proposal. Review uses actual capacity/coverage/quote, one candidate and manual route inputs; exact normalized preview repeated, server checks current state and overlap. Not authorized booking or live traffic.
- Governance: team read, owner update with expected_active, owner/staff assignment with expected_team_id. Active-state check does not protect all simultaneous metadata edits. Schedule expected_status does not provide full version CAS. Server owns final authorization.
- Quality: owner create assigned/scheduled inspection; assess, verify claimed correction, finalize only. Gateway rejects other event kinds. No publishing, issuing portal capabilities or evidence upload. Professional claim test fixture uses existing disposable API directly, no portal code or exposure.
- Inventory: owner product/location/supplier registration; validated quantity, enum, SDS reference and location linkage. No stock transactions, purchases or financial posting. No chemical-use instructions.
- Remaining nine admin modules keep 11C read/preview workflows; customer/professional portals reserved and owned outside this stream. No commercial payment or external integration.
- Command center filters local authorized catalog, genuine current overview counts only, role-aware links; workflow steps carry only current record references in memory and require independent confirmations. Existing module UI remains accessible. No global record search or unseen totals. No persistent draft or background write.
- Tenant fixed origin, server-authorized module/role and actor pre/post every operation, additional context/actor recheck before preview-backed saves, bounded JSON, explicit allowed route/query and quality event kind, same-origin/no-store/CSP, no storage/PII in logs. Single active request and UI lock; no automatic retries, including keyed calls. Unknown write outcome requires manual readback before a new intent. No client-side rollback of committed records. Server transaction/revision rules authoritative; a preflight comparison is not a distributed atomic lock. No direct DB access.

## Engineering Excellence Standard: source-to-practice-to-evidence register
Educational sources recorded in SentinelX rev221, not university endorsement/certification. Evidence is pending until mandatory exact-commit GitHub logs; source links are the approved register, not claims that all current industry standards are satisfied.
| Source | Applied practice | Required evidence and boundaries |
|---|---|---|
| MIT 6.005 Software Construction: https://www.ocw.mit.edu/courses/6-005-software-construction-spring-2016/pages/syllabus/ ; specs https://ocw.mit.edu/ans7870/6/6.005/s16/classes/07-designing-specs/ ; tests https://ocw.mit.edu/ans7870/6/6.005/s16/classes/03-testing/ ; review https://ocw.mit.edu/ans7870/6/6.005/s16/classes/04-code-review/index.html | Modules, typed interfaces, invariants, explicit contracts, boundary validation, reusable UI controls | Registry89/22, exact scope, TS, positive/negative API cases, room key and transition validation, code review |
| MIT 6.033 Computer System Engineering https://ocw.mit.edu/courses/6-033-computer-system-engineering-spring-2018/ ; MIT 6.5840 https://pdos.csail.mit.edu/6.5840/ | Fault containment, least privilege, concurrency, explicit failure semantics; modular monolith retained | A/B isolation, RBAC, license loss, stale state, duplicate dispatch, unknown outcome, revoke/offline; no new distributed services |
| MIT 6.5830 Database Systems https://ocw.mit.edu/courses/6-5830-database-systems-fall-2023/ ; Harvard CS50 SQL https://cs50.harvard.edu/sql/ | Preserve server transactions, integrity and data isolation, measure before optimizing | Existing database integrity/recovery and 215 table checks preserved; read latency lab baseline; no migration/index changes, production load/capacity, RPO/RTO guarantee or new query-plan claim |
| MIT 6.831 User Interface Design https://ocw.mit.edu/courses/6-831-user-interface-design-and-implementation-spring-2011/ ; MIT GUI architecture https://ocw.mit.edu/ans7870/6/6.005/s16/classes/24-graphical-user-interfaces/index.html | Separation of presentation and domain contracts, accessible labels, keyboard, focus, responsive views, meaningful feedback | Four viewport/two-theme checks, confirmation, current form, semantic native controls. Desktop and native admin apps not in this stage |
| Harvard CS50 Web testing/CI https://cs50.harvard.edu/web/notes/7/ ; security/scalability https://cs50.harvard.edu/web/weeks/8/ | Explicit web requests, regression gates, build integrity, bounded transport | Existing CI + 32 mandatory browser scenarios, SHA256 build hashes, no changes to dependency lock or workflow |
| Harvard CS50 Cybersecurity https://cs50.harvard.edu/cybersecurity/ | Threat modeling, credential minimization, least privilege, input and response validation | No-store/CSP, route deny, no secret storage, session expiry/revocation, two tenants, injected malformed response. No penetration-test or production certification claim |

### Threat model and review checklist
Untrusted browser fields, stale UI, duplicate submit, stale versions, hidden modules, stolen/revoked or foreign token, forged origin/tenant, unknown route, malformed response, network interruption and ambiguous writes are tested. Existing authority is Core + Tenant Guard, not UI; no browser DB connection. Inputs validated both client and existing server. UI errors do not include secret response contents. Private response projection, memory-only state, no raw user-supplied URLs. Approved loopback gateway is a lab boundary, not production infrastructure. Code review: compare exact 23 paths, verify no new packages or hidden calls, verify method/role/body schemas against existing PHP, check async cleanup, request bounds, lifecycle, user confirmation and accessible controls. No architectural migration, caching, new worker or replication until separately justified and approved.

## Validation plan and ten gates
Mandatory run.mjs builds four entries with existing TypeScript/Vite, emits hashes, runs unchanged 12-case 11B + 24-case 11C in existing disposable A/B profiles, closes origins, creates fresh pair for 32 new cases. Existing 11A/legacy browser cases preserved. New 20 endpoint workflows + 12 cross-cutting scenarios; controlled malformed and ambiguous transport faults clearly distinguished from actual API calls. Exact test fixture setup uses existing APIs only, no live data. Restore changed policy finally; no credentials in trace/video/screenshots.
1. Scope exact 23 paths, no protected edits.
2. TypeScript/build + hashes.
3. 20 additional endpoints.
4. Real workflows and explicit per-operation review.
5. Tenant A/B isolation.
6. RBAC/license guards.
7. Conflict/duplicate/uncertain outcome.
8. Four viewport/two-theme/keyboard, no private storage.
9. Mandatory 32/32 + 182/182 prior cases = target214, all seven Quality Gate jobs successful, actual database recovery.
10. Documentation, source-to-practice evidence, owner checklist and rollback.
Measure 20 sequential real audit-page reads in disposable lab, report p50/p95/p99 and errors; transport-bound p99 < 14s, no SLA claim or production workload inference. No fabricated performance result; review actual CI. Broader database EXPLAIN, capacity and recovery timing objectives belong to separately approved stage12. A source-to-practice item not applicable is recorded with reason, not treated as untested pass. Full operations parity and desktop/mobile development not in 11D.

## Owner acceptance — after separate approved publication
- [ ] Check exact release ID/SHA, immutable build hashes, timestamp, URL, changed files, prior approved rollback artifact and logs.
- [ ] Verify Command Center role-aware search, genuine KPI and navigation.
- [ ] Owner/staff/viewer verify tenant identity, module license, access denial and no shared records/storage.
- [ ] Lead-to-client-to-estimate-to-job-to-schedule-to-team with separate confirmations; verify server records/audit and overlap errors.
- [ ] Home DNA create and loaded revision, unique room keys and stale revision conflict.
- [ ] Quote review and save; capacity/booking preview, one eligible team and proposal cancellation.
- [ ] Team directory/update/assignment; no portal changes or permission expansion.
- [ ] Quality assess, claimed correction verify and finalize; no portal publish.
- [ ] Inventory product/location/supplier, no movements/payment.
- [ ] Four viewport, keyboard, light/dark, offline/revocation, duplicate click and unknown-outcome warning.
- [ ] Validate complete CI, recovery, owner acceptance, post-release smoke checks and separately approve next phase.
Before release rollback is abandon isolated candidate or authorized revert scoped files. Future publication separately approved target, exact immutable artifact, backup/previous verified release, atomic promotion and authorized rollback on failed smoke checks. Changing frontend does not roll back business writes. Record owner acceptance separately. No deployment performed.
## CI remediation 1
Run 47034233232 (fe6952dbb0c0cec030c32a9b25183cb80f30c018): frontend job 144006453675 passed the 19-case release browser matrix but failed to start the mandatory Experience webServer with exit code 2. Its command begins with strict TypeScript compilation. The completed frontend log did not expose individual compiler diagnostics; independently reproducing the room mapping inference confirmed TS2322 (inferred union adds optional undefined keys incompatible with RecordData). Explicitly contextualize map<RecordData> without changing the room payload, validation or server behavior. New exact-SHA GitHub compilation and all mandatory tests are required. Core was still executing when inspected; no claim of its result or final 10/10. No test, timeout, dependency, workflow or protected backend changes.
