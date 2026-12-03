# Stage 02 — Premium Design System | implementation scope proposal
Status: owner authorized start in isolation on 2026-11-30; detailed source changes require the exact scope approval under AGENTS.md §0. Base staging e95f5c9e3c988c85f2f3b53a34f5d93a3c354428. No dependency addition, no VPS access changes, no deployment, no merge, no navbar/hero/estimator/admin implementation. Preserve existing public routes, logo asset, quote form and content. Historical Stage 1 gaps are not waived.

## Objective
Establish a reusable, accessible visual language and a standalone component catalogue. The reference mockup applies to the future Stage 7 estimator; the design system is shared but must not change its frozen labels or price rules.

## Proposed exact implementation files (new, additive only)
- frontend-v3/src/design-system/tokens.ts — semantic token object, typed and immutable.
- frontend-v3/src/design-system/primitives.tsx — Button/Link/Card/Input/Select/Toggle/Badge/SegmentedControl/Dialog/Status primitives; native semantics where feasible, explicit accessible names, keyboard support, focus return and error/status association.
- frontend-v3/src/design-system/catalogue.tsx — catalogue with all interaction states, no network submission, synthetic data only.
- frontend-v3/design-system.html — isolated Vite dev entry, not linked or included in existing public build.
- frontend-v3/src/design-system/catalogue.css — scoped CSS; no global style changes.
- frontend-v3/tests/design-system.test.mjs — deterministic token and contrast tests using existing Node test runner.
- frontend-v3/tests/browser/design-system.spec.ts — browser regression for catalogue and responsive/keyboard states, run explicitly in isolated local preview; check actual existing Playwright config before executing.
- docs/design-system/README.md — usage, tests and evidence.

No edits to theme.ts, styles.css, components/ui.tsx, App.tsx, current public build configuration or package manifests in this first increment; later adoption requires its own scope approval. Existing React/TypeScript/Tailwind/Styled Components/Vite; no new dependencies. If existing test setup cannot cover isolated entry without config changes, stop and propose explicit revised scope. No production data or SMTP.

## Proposed tokens
Brand navy #081D70, green #087C13, white #FFFFFF, ink #24324B, decorative border #CDD5E5, supporting surface #F4F7F5. Estimator gradient #081D70 to #1A3BBF, system-ui, 14–16px radius per frozen TXT. Semantic control border proposal #68758A, focus ring #081D70 with white contrasting offset on dark surfaces; danger #B91C1C on white. Verify both focus/background contrast; do not rely on color alone. Spacing 4/8/12/16/24/32/48/64px, fluid layout; target 44 CSS px minimum for interactive controls per project standard. Typography system-ui; body 1rem–1.125rem, line-height 1.5–1.65, headings fluid with no fixed height. Reduced motion honors preference; transitions proposed 120–240ms and off when reduced. No rebranding.

## Acceptance and test plan
- Verify brand constants, contrast >=4.5:1 normal text, >=3:1 applicable large text/non-text, focus indication; contrast depends on actual rendered surfaces.
- Keyboard: Tab/Shift+Tab, Space/Enter, Escape, arrows for segmented control; focus order, no traps except modal focus containment with exit, focus return.
- Responsive: 320/390/768/1024/1440 CSS px; 200% actual browser zoom/text resizing, 320px reflow, text spacing, no clipping. Reduced motion and forced colors review. Automated tests in Chromium/Firefox/WebKit plus manual NVDA/physical checks; do not claim WCAG certification from automation.
- Run new unit/browser tests explicitly, existing typecheck/build/unit/browser/Quality Gate. Confirm default public build and endpoints unchanged; review exact diff and screenshots. No merge unless owner approves after results.
- Risks: style leakage, accidental inclusion in public build, SSR mismatch, insufficient contrast, unverified keyboard semantics. Mitigation: separate dev entry, scoped styles, no application imports, existing regression tests, inspect build outputs.
- Rollback: discard isolated changes or reviewed revert of the stage-specific commit; never force push, no production rollback needed. Preserve PR8 and PR11. Stage 3 remains locked pending Stage 2 owner homologation.

## Carry-forward gates
Production PHP CR/LF fix still Git-only; security headers/SEO and accessibility overflow pending. Recovery #03/#04C evidence supports scoped recovery; #05 owner-reported separate physical copy needs report review. Manual assistive/physical tests postponed, not passed. No independent full VPS restore or disaster RTO certified. All release gates remain.
