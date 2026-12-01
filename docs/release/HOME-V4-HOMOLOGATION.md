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
