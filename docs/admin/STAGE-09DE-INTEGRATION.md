# Stage 09D + 09E — isolated SaaS integration

## Owner authorization
2026-11-30: Owner expressly authorized feature/saas-09de-integration, exactly ten paths, GitHub testing and scoped corrections until 10/10, SentinelX synchronization. Android assigned to another agent and excluded. No merge, deployment, production, VPS, external contracts, live customer data or privileges changes.

## Provenance
Base 9E b3d8a433ee520dd04359f0c80f5c76a3cda2013a (Quality Gate 46552707572: 7/7); source 9D e34d734ed237e8ab68966cebe39dc3795a473494 (Quality Gate 46552763422: 7/7). Single-parent commit on 9E; no merge. 9E includes Census catalog, company/contractor policy and logistics gate. Selectively carry 9D web/Core tracking, explicit same-origin gateway allowlist and default-disabled local tile adapter. No Android subtree or workflow changes.

## Exact paths
- admin-lab/public/router.php
- admin-lab/public/tracking.css
- admin-lab/public/tracking.html
- admin-lab/public/tracking.js
- admin-lab/run.sh
- core/src/LiveTracking.php
- core/tests/tracking.php
- frontend-v3/tests/admin-lab/admin.spec.ts
- docs/admin/STAGE-09D-LIVE-TRACKING.md
- docs/admin/STAGE-09DE-INTEGRATION.md

## Mandatory tests and release boundaries
Retain all 9E tests and append the 9D browser case; prove coverage persists across tracking lifecycle and tracking capabilities cannot read admin coverage. Smoke both pages and default-disabled map. Preserve 43 coverage assertions, 80 logistics checks, 30 tracking assertions, 51 states/DC and 67,513 Census reference rows from prior CI (verify latest count), all base/estimator/CRM/governance/pricing/restore checks, 84 public browser + 19 release matrix and Lighthouse goals. Full Quality Gate on exact new SHA, eight private browser cases. No fabricated pass. No new dependencies.

10/10 technical criteria: frontend/build, backend/API, database/recovery, auth/privacy, security/infrastructure, logistics, coverage, web tracking, responsive/accessibility, documentation/exact CI. Remain single-company lab, manually supplied road metrics, no public booking authorization, actual map dataset, driving ETA, push/SMS, privacy retention/physical purge, manual/physical/production acceptance pending. Android is separate.

## Rollback
Original 9D and 9E references unchanged; no live change. If failure, retain evidence and correct only these authorized paths; do not weaken gates or force-push. Abandon candidate if necessary; any future promotion or deployment requires separate approval and tested rollback.


## Verified integrated baseline
Exact integrated head 76414e47cf65e663571b9686e44a8933f5d0f4b8, Quality Gate 46554867572: 7/7. Core: 57 base + 350 estimator + 342 CRM + 116 governance + 80 logistics + 30 tracking + 43 coverage = 1,018 checks/assertions. 67,513 Census localities, 8/8 private browser, 84/84 public browser and 19/19 release matrix. Lighthouse 98/99/96/100. The earlier aggregate 918 was an arithmetic error; individual counts unchanged. SentinelX revision112. This baseline remains unchanged. Owner authorized Stage09F, see STAGE-09F-SMART-MAPS.md; actual road geometry in isolated lab only. ETA and notifications remain unimplemented.