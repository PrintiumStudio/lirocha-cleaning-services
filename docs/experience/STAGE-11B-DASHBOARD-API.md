# Stage 11B — SYNMERON Premium Dashboard and secure API integration
Status: authorized candidate, exact-commit CI evidence pending. Not published.

## Authorization and isolation
Owner authorized SentinelX revision 212, exact 17 paths, isolated branch feature/synmeron-experience-11b based on homologated 11A 41ee7ef8f393dc9fe5509424ce5cfacb43b51d18 (run 46996327355). Canonical rules 1 and 2 apply. No dependency changes, backend runtime, Android, Home, AGENTS.md, production database, VPS, merge or publication. Existing 11A source/CSP/tests preserved; the Vite config only adds a second entry. The sole Core path is the existing test harness with an additive mandatory invocation. No workflow permission, timeout, test deletion or skip.

## Exact files
14 new:
- frontend-v3/experience/workspace.html
- frontend-v3/experience/src/workspace-main.tsx
- frontend-v3/experience/src/workspace/contracts.ts
- frontend-v3/experience/src/workspace/api.ts
- frontend-v3/experience/src/workspace/session.ts
- frontend-v3/experience/src/workspace/navigation.ts
- frontend-v3/experience/src/workspace/Dashboard.tsx
- frontend-v3/experience/src/workspace/Workspace.tsx
- frontend-v3/experience/src/workspace/workspace.css
- frontend-v3/experience/lab/gateway.mjs
- frontend-v3/experience/lab/run.mjs
- frontend-v3/experience/playwright.workspace.config.ts
- frontend-v3/experience/tests/workspace.spec.ts
- docs/experience/STAGE-11B-DASHBOARD-API.md

3 modified:
- frontend-v3/experience/vite.config.ts (multi-entry)
- frontend-v3/experience/README.md (usage and limitations)
- core/tests/tenant-lab.sh (mandatory browser validation before existing recovery)

## Blocks
B1 contracts: exact GET tenant/context, POST auth/login, GET me, GET admin/overview, POST auth/logout under /api/v1/. Runtime validation of UUID/role/token/expiration, effective module IDs, text-only branding, status/count schemas, no-store and bounded JSON. Empty PHP array accepted only as an empty counts map. Server remains sole authority. No arbitrary paths, tenant selectors, billing, module mutations or direct database access.
B2 session: memory-only bearer and counts; bounded requests, epoch/abort, local expiry, periodic/focus/navigation/manual revalidation. Clear private data on invalid response, inactive policy, revocation, offline or unavailability; login is required after fail-closed. Logout clears locally before server request; distinguish confirmed revocation from unconfirmed transport. No cookie/storage/service worker. Local expiry cannot guarantee remote revocation; abandoned sessions expire on server.
B3 workspace: responsive navigation of effective module IDs, preserved themes/primitives, identity/monogram as text, keyboard controls and status. Dashboard is the only operational view in this phase; other licensed navigation entries are explicit placeholders. No additional role capabilities asserted.
B4 dashboard: actual client count, sums of lead/estimate statuses, future scheduled jobs, status distributions, license/role/seat limit from existing contracts. Zero means actual count; unavailable state displays no fabricated data, historical trend, revenue or staffing count. Five other verticals remain planned.
B5 lab isolation: separate loopback Node origins fixed to separate existing tenant gateways, exact method/path allowlist, host/origin/fetch-site validation before upstream origin rewrite, no CORS, redirects, caching or external destinations, bounded request/response. No production gateway changes. Separate workspace CSP and noindex; static assets only. Original logo PNGs absent, textual brand remains provisional.
B6 mandatory CI: after existing tenant browser test, before quarantine recovery, execute independent typecheck and two-entry build, emit file hashes, run 12 serial real-tenant browser scenarios. Existing 146 browser cases retained; target 158. Real tests of owners, A/B aggregates, staff/viewer, four widths/themes/18 destinations, bad credentials/rate-limit, revoke/reload, foreign/platform tokens and denied routes/origins, CRM disable/restore, license suspend/restore, offline/reconnect; controlled browser faults test malformed response and delayed stale response. These two controlled faults are not evidence of an actual backend failure. Tests restore modified policy in finally, no trace/video/screenshots with credentials. Existing actual control-plane outage/recovery unchanged. Require exact SHA 7/7 plus actual dedicated 12/12 logs, build/TS, diff, security and regression before 10/10. No waiver or artificial results.

## Owner acceptance and rollback template (unpublished)
- [ ] Open separately approved workspace URL; verify dark/light, 320/390/768/1280 px, readable branding and keyboard access.
- [ ] Verify tenant identity and no company-switch control; use approved test accounts for owner/staff/viewer.
- [ ] Sign in; compare four KPI cards and status counts with the tenant overview endpoint.
- [ ] Inspect 18 module navigation against effective entitlements; pending pages must not imply live actions.
- [ ] Revoke session or simulate loss of connectivity in authorized test environment; verify counts clear and reauthentication.
- [ ] Sign out; verify local cleanup and server revocation status, no storage.
- [ ] Verify two test tenants cannot see one another, license/module disabling restores only authorized access.
- [ ] Review exact commit, scope manifest, build hashes, logs, release identifier, date/time, target URL, verification/rollback references.
- [ ] Approve publication separately; validate release-specific checklist and approve next stage separately.

Pre-publication rollback: abandon isolated candidate or authorized revert limited to this stage; no production change. Future publication requires approved environment/immutable artifact and verified previous release, atomic switch and smoke checks, approved rollback, exact delivery checklist. No production rollback executed now. No new dependency or commercial readiness claim.
