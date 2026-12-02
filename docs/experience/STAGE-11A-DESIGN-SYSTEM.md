# Stage 11A — SYNMERON Premium Design System
## Scope authorization
Owner explicitly approved SentinelX revision 208, isolated feature/synmeron-experience-11a based on 10O commit a574ddd8e3996549fa1cddac27629ae8361a05a7 (run 46975222819, 7/7). Canonical rules 1/2 (SentinelX revisions 206/207) apply. No new dependencies, merge, production publication, database, Home, Android, existing frontend or Core modification. AGENTS.md unchanged.

## Exact files (12, all additive)
- frontend-v3/experience/index.html
- frontend-v3/experience/vite.config.ts
- frontend-v3/experience/tsconfig.json
- frontend-v3/experience/src/main.tsx
- frontend-v3/experience/src/tokens.ts
- frontend-v3/experience/src/theme.css
- frontend-v3/experience/src/components.tsx
- frontend-v3/experience/src/App.tsx
- frontend-v3/experience/tests/design.spec.ts
- frontend-v3/experience/playwright.config.ts
- frontend-v3/experience/README.md
- docs/experience/STAGE-11A-DESIGN-SYSTEM.md

## Blocks and intended behavior
B1 — Foundation: approved palette reference (navy #071426, deep #020B19, teal #00DCC0, emerald #00B49A, slate #315878, white #F7F9FC), semantic dark/light tokens, system type, spacing, radii, focus and reduced motion. Brand text only until original approved artwork files can be recovered and separately validated; generic layers illustration is not the logo.
B2 — Primitives: native buttons, labeled inputs/selects, invalid/disabled states, status badge with text and glyph, card, metric, notice, native modal dialog with focus restoration, empty state and responsive table.
B3 — Catalog: overview, responsive sidebar, glass header, theme toggle, foundations, interactive local form with validation/reset and synthetic filterable table, six segment cards (only cleaning lab operational; five planned), 18 module names and four seed-plan seat counts. No live access, configuration, enrollment or billing. No synthetic data represented as real metrics.
B4 — Isolation/quality: separate Vite entry and output, no remote requests, no persistence, no new network privileges, strict static CSP, no external fonts, no direct API or database calls. Component demo is not a login/auth flow.

## Validation plan and decision gate
10 criteria: 1 exact path diff and protected base integrity; 2 TypeScript; 3 independent build; 4 token parity and contrast; 5 four responsive widths; 6 keyboard/modal focus and reduced motion; 7 validated local interactions; 8 catalog and no fake service; 9 no external network/persistence and existing security checks; 10 full inherited 7-job regression and reversible release preparation. Standalone Playwright config builds and typechecks the candidate and defines 20 scenarios. IMPORTANT: unchanged quality-gate.yml invokes only legacy frontend-v3/tests/browser and other existing suites. It cannot execute this new standalone config without an explicit additional CI step. No 11A homologation claim until actual evidence of the dedicated suite and exact commit regression. Do not bypass by changing existing test discovery or package scripts. Seek explicit approval of one workflow-file exception if GitHub is required for dedicated suite. No release artifact or production URL yet. Contrast tests cover semantic solid surfaces; full accessibility review of any future UI not implied.

## Owner acceptance template (not yet published)
- [ ] In approved preview, inspect wordmark, palette and both themes; expect recognizable approved colors, readable text, no substituted original logo.
- [ ] Navigate Overview / Foundations / Components / Module catalog at 320, 390, 768, 1280 px; expect no page overflow and accessible controls.
- [ ] Tab from skip link, open/close menu/dialog with keyboard and Escape; expect focus return.
- [ ] Validate an empty sample name, correct it, reset form; expect local feedback and no transmission.
- [ ] Filter sample table, produce empty state, clear filter; expect 3 sample rows restored.
- [ ] Verify 6 segments, 5 planned, 18 modules, 4 plan references; no live enrollment.
- [ ] Check network/storage; no external/API requests or session/local storage.
- [ ] Review exact commit, build hash, dedicated test logs, 7-job regression and rollback evidence.
- [ ] Confirm final approved preview/publication URL, timestamp, release ID, exact manifest, smoke tests and backup/rollback reference. These will be populated only after separate publication approval and actual verification.

Rollback before publication: abandon candidate or approved revert of only these 12 additions. Future approved release: use separate immutable build, prior verified manifest and atomic switch/rollback, smoke test, no live changes from this stage. Owner validation is independent of technical test success. Next 11B requires explicit new scope and approval.

## Approved CI integration — 2026-12-02
Owner explicitly approved the sole additional path `.github/workflows/quality-gate.yml`. Cumulative scope is 12 added Experience/documentation files and one existing workflow file. The frontend job executes `npx playwright test --config=experience/playwright.config.ts --reporter=line` as a mandatory step after the inherited browser matrix and before existing evidence upload. Existing frontend, infrastructure, secrets, backend, three-runtime, Core and final promotion checks are unchanged; no continue-on-error, skips, timeouts or permission changes. The standalone configuration performs the independent TypeScript and production-build checks before running 20 browser cases. Await exact new commit run and actual logs; no 10/10 or publication claim yet. Rollback of CI exception: revert only the one additional step, not existing validation. This authorization does not permit merge or publication.
