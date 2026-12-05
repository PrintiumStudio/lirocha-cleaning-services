# SYNMERON Experience — 11A private design laboratory
This additive React 19 / TypeScript / Vite workspace is separate from Li Rocha Home, the existing frontend, admin lab, Android and the 10O Core. It contains synthetic UI examples only. No credentials, tenant data, API calls, billing, device permissions, migrations or production changes. Original logo artwork is not in the accepted base; the text wordmark and palette are a provisional digital treatment, not an approved raster reproduction.

## Run in a disposable environment from frontend-v3
Use the existing committed package-lock.json only:
    npm ci --no-audit --no-fund
    node node_modules/typescript/bin/tsc -p experience/tsconfig.json
    node node_modules/vite/bin/vite.js build --config experience/vite.config.ts
    node node_modules/vite/bin/vite.js preview --config experience/vite.config.ts
Open http://127.0.0.1:4191/ locally. The isolated output is experience/dist; it must not be copied into the real site. Production preview is used for CSP validation; dev/HMR is not a supported release check.

## Test
    npx playwright install --with-deps chromium
    npx playwright test --config=experience/playwright.config.ts --reporter=line
Twenty scenarios planned (five at each of 320, 390, 768 and 1280 px), including exact CSS token parity, contrast, keyboard, reduced motion, responsive layout, local interactions, no external requests or browser storage. Builds and typechecks run before the standalone suite. Use the existing reviewed Chromium dependency; no added package. The owner explicitly authorized the one additional workflow file. Quality Gate now executes the standalone Experience config as a mandatory frontend step after the existing browser suites, with its evidence under the existing test-results artifact path. No legacy tests, thresholds, workflow permissions, timeouts or dependencies were removed or changed. Exact-commit CI and dedicated test evidence are required before claiming homologation.

## Scope, rollback and acceptance
See ../../docs/experience/STAGE-11A-DESIGN-SYSTEM.md. The 12-file candidate is not deployed; rollback is discard candidate/approved revert limited to the 12 paths. Any future publication must be separately approved with verified release manifest and rollback, followed by a manual owner checklist. No next stage until owner acceptance.

## 11B — separately connected operations workspace
The original 11A design preview remains at index.html with its no-network CSP and mandatory 20-case suite. workspace.html is a second build entry, with same-origin API access only. The existing frontend and 10O Core are not modified.

The 11B integration is validated by the mandatory existing Core job:
    node experience/lab/run.mjs
Run this only from frontend-v3 inside the disposable tenant-lab harness after the existing 10O browser suite. It requires the harness-created A/B and platform loopback gateways and ephemeral credentials, builds both entries using the locked dependencies, prints SHA256 for static build outputs, runs 12 serial browser cases against two distinct workspace origins, then closes both gateways. No production URL or runtime secret is compiled into the bundle. The gateway accepts only five exact API method/path pairs and never connects to a database. Do not expose it or reuse it as production infrastructure.
See ../../docs/experience/STAGE-11B-DASHBOARD-API.md for acceptance and rollback. All counts are sourced from the actual tenant overview endpoint, not examples. The 18 licensed module placeholders do not imply operational UI implementation. No publication or approval is inferred from technical validation.

## 11C — separate operational profile
A third entry, operational.html, uses the same 11B session, theme and tenant gateway controls. The original workspace.html retains the 11B five-route profile and placeholder behavior. The 11C profile permits the 69 registered method/path pairs only, with bounded pagination on the specified GET lists. No generic API console, no storage or external calls. Sixteen administrative screens use fixed field schemas, role checks, server responses, record details, local page filters and pagination. Only lead create/transition/convert and team create are write-enabled after explicit confirmation. Read-only POST requests remain distinct from writes. No retries on ambiguous write outcomes. Manual travel inputs are not live traffic; booking/quote/turnover previews do not authorize execution. AI/automation previews support the listed fixed read-only intents/skills; no scheduler or autonomous actions. Other legacy capabilities remain intact in their existing interfaces.
The existing mandatory lab/run.mjs runs the 12 unchanged 11B tests first, then creates a fresh isolated pair of operational gateways for the 24 new browser scenarios. The three build entries and assets have SHA256 evidence. See ../../docs/experience/STAGE-11C-OPERATIONAL-EXPERIENCE.md. This remains a private lab candidate, not production.

## 11D — Advanced Admin Management
Fourth opt-in entry advanced.html and isolated advanced gateway. The preceding three entry profiles and tests remain mandatory. 20 additional operations (18 writes, two reads) use fixed typed contracts, role-aware command catalog, room editor, page-limited schedule, explicit per-action confirmation, server review of quote/booking and no auto retry. The shared Core/DB and Dot-owned interfaces remain unchanged. See ../../docs/experience/STAGE-11D-ADVANCED-ADMIN.md for scope, engineering standards, evidence, risk and rollback. Mandatory run.mjs executes the new 32-case suite after 11B/11C using new loopback origins and ephemeral fixtures. Technical acceptance is pending exact-commit CI. No production endpoint or deployment.

## 11E — isolated Super Admin & White Label
Fifth entry platform.html; separate platform-only loopback gateway, 23 exact POST routes, admin/auditor separation, typed forms, current-record review, explicit confirmation, server readback/audit, terminal-action typed acknowledgement. No tenant impersonation, provisioning CLI, billing, database changes, storage or external services. Existing API lacks module revisions: verified manual revision required; do not guess. Mandatory Core lab runs 36 new scenarios after 11D. See ../../docs/experience/STAGE-11E-SUPER-ADMIN-WHITE-LABEL.md. Candidate pending exact-SHA CI; no deployment.

## 11F — unified administration (initial candidate)
Two optional entries reuse existing verified company and platform workflows with separate origins and action catalogs. No new API, dependency or storage. The initial candidate is incomplete and not homologated; the 40-case unified-profile candidate suite is wired into the mandatory runner. Exact seven-job CI and detailed scenario review are still required before acceptance. See ../../docs/experience/STAGE-11F-UNIFIED-ADMINISTRATIVE-EXPERIENCE.md.
