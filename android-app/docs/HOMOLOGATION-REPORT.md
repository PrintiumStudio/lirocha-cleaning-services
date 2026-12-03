# Homologation — initial implementation
Initial GitHub Actions run [46534652346](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46534652346), commit `66e40384a0d781ebcc1116253824b8c1f9c224af`, 2026-11-30: Java and Gradle setup succeeded; catalog parity and initial forbidden navigation scan passed. SDK installation failed with `sdkmanager: command not found` (exit 127). Lint, unit tests, APK/AAB, instrumentation and hashes were skipped; no artifacts produced. Correction: use the documented GitHub-hosted Ubuntu SDK root, locate installed command-line tools and export SDK tool paths; pin action SHAs observed in run logs. All checks retained. New run pending evidence.
| Gate | Status |
|---|---|
| 1 Audit | PARTIAL — public source and lab core inspected; delegated modules remain |
| 2 Architecture | PARTIAL — catalog mapping documented |
| 3 Native app | PARTIAL — build succeeded; device tests outstanding |
| 4 Room | PENDING instrumentation |
| 5 Remote synchronization | BLOCKED — public read API absent; lab API not integrated |
| 6 Responsive/accessibility | PARTIAL — adaptive grid; device matrix untested |
| 7 Security/auth | PARTIAL — no network, no PII; authentication not implemented |
| 8 Notifications | PENDING instrumentation; permission flows not fully tested |
| 9 CI/APK/AAB | PARTIAL — build succeeded; emulator startup failed; no APK/AAB artifacts uploaded |
| 10 Full regression | PENDING |
Do not mark any gate PASS without verified evidence. Rollback: abandon this isolated branch or revert only its additive commits; no live changes.

## Second execution
[Run 46535287304](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46535287304), commit `b2ff919de4812322f091823d79ea42a2726be76e`: SDK setup passed, Gradle BUILD SUCCESSFUL (91 tasks), lint 0 errors / 16 warnings, JUnit 1 test / 0 failures / 0 skipped, APK and AAB assembled. Instrumentation did not run: emulator.log reports Unknown AVD name lirocha-ci, no ini in HOME; timeout 124. Artifact [15436295782](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46535287304/artifacts/15436295782) contains lint, JUnit, Room schema and emulator log. Existing Quality Gate run 46535287530 succeeded. Corrected CI to align explicit AVD directories, check AVD discovery and acceleration, fail immediately if emulator exits, print diagnostics and wait for boot. No tests removed. Third run completed; see below.

## Third execution — disk capacity
[Run 46542110820](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46542110820), commit `8d2fea8cbbc69ba63d7e8c459e646e9a92a5829e`: SDK, catalog and navigation checks, lint, unit tests, APK/AAB and test APK build succeeded (91 tasks; BUILD SUCCESSFUL). AVD discovery and KVM acceleration succeeded. Emulator terminated before instrumentation: userdata required 7372.80 MB, available 6171.88 MB. APK/AAB upload and hashes skipped. Evidence artifact [15436892852](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46542110820/artifacts/15436892852). Quality Gate [46542110409](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46542110409) succeeded. Correction: remove only unused preinstalled toolchains from the disposable hosted runner, check free disk before build and emulator, configure explicit 2 GiB userdata partition, retain API 35 image, KVM, all checks and gated artifact publication. No changes to production, app logic or tests. Fourth run pending; this is not a verified fix until instrumentation passes.

## Baseline result and native customer-interface block
- Baseline commit `6f26dea8dda03c78d48c3fb1ef459e727b8c49c5` passed the [Android workflow](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46548379692) and published the [test artifact](https://github.com/PrintiumStudio/lirocha-cleaning-services/actions/runs/46548379692/artifacts/15441030851) to GitHub only.
- This block applies the SYNMERON visual palette to the native Li Rocha interface, retains the brand name and local Room schema, and adds clear service, city, review, saved and failure states. No login, networking, production database, real submissions, or new dependencies.
- The added API 35 native UI test checks that the save action requires both choices, verifies selection after physical orientation changes, checks the local-only confirmation and draft persistence after recreation, and deletes the test draft. The existing Room reopen and notification channel tests remain unchanged. GitHub Actions evidence for this commit must be checked independently; this is not a production homologation.
- Rollback: revert the customer-interface commit on `feature/android-native` only; no schema migration or deployment to undo.

## Android home | five customer service shortcuts
- Laboratory-only native cards with distinct icons and selectable semantics, ordered House Cleaning, Commercial Cleaning, Airbnb Cleaning, Deep Cleaning and Move-In / Move-Out Cleaning. The four shared services keep their existing catalog titles and descriptions for web parity and existing drafts; screen labels may differ. Airbnb Cleaning is a local Android catalog addition approved by the business owner, not a new web/API route.
- Selecting a card advances to city selection and carries the service into review. Explicit save still creates only a Room draft, with no real submission. No change to the Room schema, website, backend, environment, workflow or dependencies.
- Test plan: verify the exact shared catalog and Android service order, exercise all five cards and city navigation in native instrumentation, retain rotation and local-only draft verification, and verify Airbnb draft persistence on database reopen. GitHub Actions must report pass on the exact commit before distribution of a laboratory APK. Rollback: revert the exact Android commit only.

## Approved Android dark premium client experience
- Implemented native Compose Home, Services, service details and city choice, review and local confirmation. Includes six service shortcuts, with a hard-hat glyph for Post-Construction Cleaning, and offline WebP assets from the approved concept. Visits and Account navigation clearly identifies functionality not available in this laboratory build.
- The four web services retain their exact stored labels and descriptions, the eight cities remain unchanged, and the two additional Android-only services are Airbnb Cleaning and Post-Construction Cleaning. Existing Room schema and saved drafts are preserved. No network calls or real submissions are introduced.
- Planned evidence: catalog parity, lint, unit tests, emulator exercise of all six shortcuts and Back, intended origin, offline availability states, rotation and Room persistence, and APK/AAB hashes. Only distribute the artifact after the exact commit passes GitHub Actions.
- Rollback: revert only the premium Android commit on the isolated branch. No site, backend, CI workflow, dependency, database schema, deployment, merge, or Play Store changes.

## Android premium login UI, laboratory only
- Account → Sign in opens the native dark premium screen using the existing offline image. Access-code visibility, support guidance, Back to Account and Continue as guest do not require networking.
- No authentication, credentials, account creation, remote submission, storage, or restore. Sign in is disabled until a separate secure portal integration is approved. The field is transient and cleared on rotation/exit. `DEMO-LIROCHA-2026` is synthetic instrumentation input only, not a valid portal credential or account. Do not enter real information in this build.
- Tests target the exact candidate: masked/revealed state, disabled submission, recreation clearing the field and guest returning to Home. Retain catalog, Room and navigation regressions. Rollback: revert only this five-file commit in feature/android-native. No production, Play Store, backend, workflow, asset or dependency changes.

## Offline customer login demo (debug only)

Android owner approved this isolated seven-file block. Use **Account → Sign in**
with the public test code `DEMO-LIROCHA-2026` in the debug APK. The account
is synthetic and in-memory only: no network, real identity, secrets, customer
records, encrypted token, Room migration or server session. Signing out or
recreating the activity clears the sample identity; the normal guest and local
quote draft flows are unchanged. The release variant has an independent
deny-only policy, contains no demo code, and cannot enter the demo account.

Required evidence: existing Android CI plus empty/invalid code, masked input,
correct code, guest navigation, sign-out and activity recreation on a hosted
emulator; independently check the release policy. This document does not claim
physical-device verification. Roll back by reverting only the demo commit on
the Android feature branch. No Play Store, merge, VPS, web, admin, or backend changes.

The first successful emulator launch (attempt 3 of 47171557396) compiled the
app but found two UI regressions. Keep the existing notice that real sign-in
is unavailable and make invalid-code feedback a distinct accessible live
region outside the password field. Do not change or weaken any tests.
Standalone compilation and execution of both policies with project Kotlin
2.0.21 passed; release-policy bytecode contains no demo code. This is not a
full release APK build or a physical-device test.
