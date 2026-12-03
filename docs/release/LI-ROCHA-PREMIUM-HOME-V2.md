# Li Rocha — Home Premium v2 | release reconciliation
Date: 2026-12-03. Status: published and HTTP-verified; source reconciliation and technical homologation pending.

## Provenance and scope
Owner-supplied Filuna handoff (SCRIPT-PARA-O-GPT.md and LEIA-ANTES-DE-PUBLICAR.md), visual approval dated 2026-12-03. The owner subsequently confirmed publication. No deployment performed by this agent. Base feature/lirocha-premium-home at 9375b46175b76a7919c39e84dd66e80546fb3400; prior Quality Gate run 47035983074 passed for that exact base (not v2). The previous static artifact was not the Filuna v2 layer. Consumer web only; preserve Android, admin, SYNMERON, backend, SMTP, database and infrastructure.

## Live observations (read-only SentinelX HTTPS, 2026-12-03)
| Path | HTTP | Bytes (Content-Length) |
|---|---:|---:|
| / | 200 | 19876 |
| /assets/index-Dyt1x7Z0.js | 200 | 296250 |
| /assets/index-DY4AipgP.css | 200 | 31186 |
| /assets/lr-v2-theme.css | 200 | 9739 |
| /assets/lr-v2-nav.js | 200 | 1763 |
| /assets/three/r187/runtime.js | 200 | 1617 |
| /send-quote.php (HEAD) | 405 | not recorded |
Home HTML explicitly references all four frontend assets and theme-color #071340. HTML still contains the hero logo markup and uppercase estimator brand; Filuna hides the duplicate logo through CSS. Endpoint presence is not proof of mail delivery. No production POST. Live hashes not obtained: sha256sum denied by existing SentinelX allowlist; no permission change or bypass. No independently verified exact release SHA or installation log.

## Approved visual decisions
Replace near-black/teal with navy from the logo and green brand actions. Tokens: deep #040b2c, midnight #071340, panel #0c1c58, panel-up #13277a, border #2b3f8f, control #5266b8, text #f6f8ff, muted #c5cdec, green #087c13, green hover #066a10, green ink #9fe7a7. Green primary pill with white text, transparent secondary pill, visible focus. Glass navbar sticky, compact after 24px scroll, desktop segmented nav and active section, solid/reduced-transparency fallback, mobile single row with accessible close button. Anchor offset 104px in handoff; validate dynamic header heights and zoom. Logo animation transparent on glass without white plate; no duplicate hero logo. Regular-case 1rem eyebrows, navy/green hero highlights, light 3D scene, footer logo on rounded white plate. Retain existing destination links, quote behavior, price rules and eight cities.

## Filuna-reported local checks (not independently reproduced)
1440/390/320px, no horizontal scroll, touch targets >=44px, reported WCAG AA combinations (white on green 5.38:1; hover 6.83:1; navy on glass 13.9:1); menu, anchor offsets, active-section tracking and console checked. Corrected wrong active section, tall mobile navbar, compressed logo, insufficient hover contrast, obscured anchors and duplicate logo. Real r187, PHP/mail, physical devices, Lighthouse and CI were not verified by Filuna. Do not promote these reports to current test results.

## Proposed exact source scope — separate owner approval required
All under frontend-v3/: index.html (theme-color), src/premium-home.css (scoped palette, hero, buttons, footer and estimator visual tokens), src/components/Navbar.css (sticky glass, responsive disclosure and focus), src/components/Header.tsx (React scroll state, current section semantics, accessible close), src/components/Sections.tsx (remove redundant hero logo), src/estimator/Estimator.tsx (brand case only), tests/browser/navbar.spec.ts (sticky, compact, active section, anchor visibility, keyboard/mobile/zoom), tests/browser/premium-home.spec.ts and tests/browser/cinematic-hero.spec.ts (replace obsolete duplicate-logo expectation with absence and retained navbar identity, preserve other assertions). Nine files. No dependencies, workflow changes, price/model edits, protected APIs, backend, Android, VPS or deployment. If further files are needed stop for expanded scope. Compare with actual Filuna CSS/JS; no blind static build commit. The original eleven-file package was not attached to this conversation; live public layers are observable but the exact delivered archive is unavailable here.

## Validation gates and rollback
Run existing full Quality Gate 7/7 on exact candidate, no skipped checks; responsive 320/390/768/1024/1440 and 200% text, keyboard Escape/focus, reduced motion/transparency, forced colors, section tracking including unlinked estimator/quote, no overlapping anchors, contrast and touch targets; retain all pricing, WebGL r187, 2D fallback, PHP/Mailpit and no-auto-submit tests; Lighthouse and security checks. Physical device and actual live mail require appropriate authorized test. Historical SentinelX context sxc_PD1PBQAR rev4 records local six-file v4 restore rehearsal and private archive SHA256 df7cbd26995f6184f4e1edaf113e572ec3554cb3f8692cccb04505b68c9bec27; not current off-host backup/production restore proof. Preserve currently served files; restore approved v4 checkpoint only upon separate owner authorization and verified backup/rollback. Isolated candidate rollback via revert PR, never force push. No production change from this record.

## Open items
Privacy policy draft approval, verified social links, owner-confirmed WhatsApp (not yet verified live), US English, eight NH cities, insurance unverified (no claims). Repository was public at inspection; canonical policy requires private; connector has no visibility mutation action. Owner to restore privacy or separately authorize a supported method. No merge or deployment. Draft PR and source reconciliation remain pending; do not claim 10/10.
