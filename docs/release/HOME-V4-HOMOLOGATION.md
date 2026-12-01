# Home v4.0 — H1 quote security, isolated release candidate

Owner expressly authorized release/home-v4.0 from exact Stage05 6d29b7842639165206d79dd08b29c07f35ff7c4b, CI46469464466 6/6, four paths only, corrections until technical validation, GitHub-only tests, SentinelX synchronization. No SaaS/Android, VPS, deployment, merge, external paid services, SMTP settings or permissions changes. The live v3 release is unchanged.

## Findings and correction
The Stage05 candidate already contains raw CR/LF email rejection before trim/truncation and has prior passing source/HTTP tests. The historical live endpoint was separately identified as the original uncorrected version; H1 is NOT a live fix. Strengthen the actual candidate: reject ASCII controls in complete raw name/email before trimming/truncation; validate email length after trimming ordinary spaces, reject >254 instead of silent mailbox alteration. Names retain existing 120-byte cap; Unicode and ordinary spaces remain permitted. Preserve fields, endpoint, form content, success/error JSON, HTTP codes, recipient and SMTP configuration, PHPMailer dependency, text body and rate limit. SMTP exception logs become generic to avoid exposing customer addresses or internal server details. No new dependency.

## Four authorized paths
- backend/public/send-quote.php
- backend/tests/EmailBeforeMailerTest.php
- scripts/smtp-failure.sh
- docs/release/HOME-V4-HOMOLOGATION.md

## Mandatory H1 evidence
Existing 13 raw-email tests plus new control/array/overlength cases, raw name injection tests including beyond truncation, Unicode valid control; all invalid headers rejected before PHPMailer constructor/reply-to/send. Existing 17 real HTTP/Mailpit tests, actual source PHPStan and PHP lint, existing rate limit 429 and body-size gate, security HTTP and secret scan, dependency audits, isolated SMTP stop returns exact generic failure and after restart a single successful synthetic delivery. Existing 68 browser and 5 unit tests plus configured Lighthouse and inventory retained; all 6 Quality Gate jobs on exact candidate required. No production submissions. No 10/10 until evidence. Rollback abandon branch; no production change.

## Release boundary
H1 approval applies only to isolated quote security. Production CRLF remediation requires separately approved paired release and live controlled verification. H2 preview/visual/device/accessibility, H3 SEO/legal/privacy/security headers, H4 manifest/build package, H5 controller, H6 backup/rollback, H7 final approval remain pending. Stage05 navbar nonsticky deviation and other documented release blockers retained; no estimator/SaaS integration. Do not publish automatically.

## H1 final evidence
Exact HEAD052581016da2432ef4958ee7f53712b170f64599 CI46578964820 SUCCESS 6/6. Backend29 source tests/87 assertions +17 real HTTP/203 assertions, PHPStan, outage/recovery single synthetic delivery; frontend68 browser/5 unit, audit0, inventory and configured Lighthouse, TLS/private paths/rate limit429 and no leaked secrets. H1 technical10/10 isolated; production correction not applied.

## H2 authorized scope — visual evidence and accessibility
Owner explicitly approved the four paths: frontend-v3/tests/home-release/playwright.config.ts, frontend-v3/tests/home-release/visual.spec.ts, .github/workflows/quality-gate.yml, docs/release/HOME-V4-HOMOLOGATION.md. Same public release branch, no application source changes. Three Playwright engines (Chromium/Firefox/WebKit), five widths 320/390/768/1024/1440, three scenarios per project = 45 new tests, all prior 68 browser and 5 unit cases and H1 gates retained. Actual full/viewport/second-slide, open menu when compact, 200% simulated root text, forced-colors emulation and mocked quote failure PNGs; JSON/HTML and failure traces in GitHub artifact home-v4-h2-visual-evidence, retained 14 days. No real mail or external request. Automated checks include global reflow, duplicate IDs, anchor destinations, field labels, alt, keyboard menu/carousel, 44px controls, valid media, Chromium alpha and paused motion, static fallback on other engines, mock success/error contract. Physical Safari/iOS/Android, physical touch, actual zoom/assistive tech, human screenshot review, legal/SEO/security headers and final approval remain open. Screenshots are evidence, not a golden visual baseline or WCAG certification. No 10/10 until exact CI and artifact evidence; any real application regression needs separate source scope rather than weakening tests. Rollback revert four paths on branch; no VPS/SaaS/Android/merge/deployment.
