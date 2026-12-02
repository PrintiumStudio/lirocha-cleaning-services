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
