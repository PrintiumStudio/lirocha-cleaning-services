# SYNMERON 13 — Native Android Admin App
Planning v1.0 · 2026-12-06 · DOCUMENTATION ONLY / IMPLEMENTATION NOT AUTHORIZED

## 0. Baseline and authorization
Owner requested complete technical planning and documentation only. This branch docs/synmeron-stage-13-plan is isolated from Stage 12, main, staging, Dot and HELENA. No app code, Gradle files, runtime/API, database, dependency, workflow, merge, deployment, VPS, or installation in this planning commit. Public repository; document only contains architecture, public repo paths and synthetic evidence, no secrets/PII. Future implementation/public development requires explicit phase-specific approval per AGENTS.md.
- Stage 12 exact tested code f08be3fa6e6e69712fe1b78698f9d3c08a513ec0, run 47646345904 7/7, 169 new assertions, 16 reconciled CHECK expressions, 215 restored tables. Documentation base 0cbf42d9c0538ba31bea5dae60e621e9cfb920d7; documentation-only run 47647953418 still in progress at planning observation. No promotion.
- HAI-12 db13017ad39960b0382a7e17389cb4686db4657b; dedicated 47534351383 and general 47534351303 approved; HAI-11 owner-only synthetic session, 15 minutes, no real authentication or operational data. Reconciliation 08b1062a75931128360adc68dd680afb028bc2ab, run 47537900352 7/7, is Git reconciliation only, not runtime integration; it predates final 11F/12. Stage 12 branch does not contain helena/; no code from either agent may be merged, rebased or imported without separate authorization. HAI and Stage 12 are separate evidence, not a joint release.
- Read-only inspected AGENTS.md, core/public/index.php, core/src/Auth.php, TenantGuard.php, PlatformRegistry.php, workspace/unified registry/contracts, HAI-10/11/12 docs and AccessPolicy.php. Stage12 root has no Android Admin project; no assertion about other branches or Dot repo.
- Scope cleaning operational only; five other SaaS segments remain catalog entries. No customer/professional app replacement or platform Super Admin client in first release. No global tenant picker or cross-tenant data plane.

## 1. Product and UX
Application ID proposed com.synmeron.admin (check availability and owner approval; independent from client app). Native Kotlin, Jetpack Compose Material3; no WebView for main screens. Existing approved SYNMERON visual tokens/branding only; 13A use abstract placeholder until approved exact logo/vector assets verified, no invented brand. Tenant white label name/monogram and safe validated palette, enforce contrast; do not import remote HTML/CSS/URLs. US English default, pt-BR/es translations (resource files, pluralization, date/time zone and USD integer cents). Responsive compact phone, expanded tablet, landscape, large text 200%, TalkBack labels, keyboard/gesture navigation, focus, reduced motion and dark theme. Primary nav Dashboard, CRM, Agenda, Modules, HELENA; Sync Center and Settings/Privacy. Explicit loading, empty, unavailable, expired, permission denied, stale, conflict, unknown outcome. No fake metrics. Separate owner/staff/viewer and license menu visibility; server is authoritative.

## 2. Architecture and stack
Unidirectional data flow: Compose UI -> ViewModel/state -> repository -> typed CoreClient and Room cache; network validated response -> state; UI never calls arbitrary endpoint. Kotlin/JDK17 or compatible AGP-required LTS, Gradle wrapper, Compose, lifecycle, coroutines, Room/KSP, WorkManager and AndroidX Biometric proposed; versions unresolved until exact verified compatible stable matrix; minSdk26 proposed, target/compile latest stable supported at implementation, no unverified version claims. 13A dependencies only build/Compose/AndroidX/test; Room/WorkManager/Biometric phased later and subject to explicit approved version/lock/checksum manifest. Prefer platform HttpsURLConnection or approved minimal HTTP transport; no extra network/analytics/crash SDK unless approved. All repositories Gradle Plugin Portal/Google/Maven Central allowlisted; pin wrapper distribution SHA256, verify wrapper JAR provenance, strict dependency verification and lockfiles, no dynamic versions or secrets. Preserve existing PHP8.5/PostgreSQL18, instance per tenant, control plane inaccessible to app; no DB socket/SQL or provider keys on device. Data plane through approved HTTPS tenant gateway only. All proposed client modules under android-admin/ and own workflow; no modification of main Quality Gate or existing mobile projects.

## 3. API, authentication and tenant binding
Existing contracts: GET /v1/tenant/context (public safe branding/organization UUID, plan, active/effective_modules), POST /v1/auth/login, GET /v1/me, POST /v1/auth/logout, GET /v1/admin/overview and GET /v1/leads, /v1/leads/{id}, /v1/admin/clients, /v1/admin/estimates, /v1/admin/jobs, /v1/admin/schedules. Exact route+method registry core/src/PlatformRegistry.php, existing request/response shapes from Api.php and 11F typed contracts. Gateway mapping /api/v1/... must be verified in disposable TLS lab; do not assume a live public endpoint. Server Auth returns opaque 64-hex bearer with expires_in=3600, checks active user/role/revocation each request; no refresh token. Use trusted compile-time or operator-approved exact HTTPS origin allowlist; no redirect to different origin, arbitrary URL, tenant override header, user-controlled destination, TLS bypass, custom trust-all, or cleartext in release. TLS platform trust, consider pinned identity with backup pins and approved rotation before release; MASVS-NETWORK residual until tested. Bind verified origin+organization UUID+actor ID+role+entitlements; context and /me before operational data, foreground/resume/online and before any mutation. 401 -> lock/reauth; 403 -> recheck context/role, hide data and purge inaccessible cache; 404 -> unsupported; 409 -> review conflict; 429 -> bounded retry read only; 503 -> unavailable, no privileged UI. 16 KiB request limit and explicit bounded response parsing, pagination and schema. Password ephemeral, never stored; access token in memory only, clear on logout/process death/expiry; no refresh or background reauthentication. Logout local purge even server unreachable; remote token revocation not guaranteed offline; expires per existing server contract. Biometrics only local unlock, not server login/MFA. Time bound use elapsedRealtime monotonic; invalidate on reboot/process loss, rollback or key loss. No offline login. UI checks do not replace server RBAC or tenant guard.

## 4. Offline and synchronization
Proposed local Room v1 logical entities (6): scope_state (nonsecret binding and freshness marker), read_snapshot (encrypted payload, expiry, scope/AAD, resource key), local_draft (encrypted client-only content), sync_queue (local operation UUID, scope, type, expiry, encrypted payload, state), conflict_record (encrypted minimal comparison), sync_status (sanitized counts/times). Room is not encrypted by default: AES-256-GCM per payload with random unique nonce, AAD includes schema version + origin/tenant/actor/entity type/id; key generated by Android Keystore, no export, no cleartext PII columns or indexes, no token/password in database, WAL, logs, crash output, WorkManager input or backup. Nonsecret metadata minimization; private sandbox, exclude all data from cloud/device transfer and Android backup; screen capture protected for sensitive screens, redacted app switcher, no clipboard secrets. On key loss/corrupt data fail closed and clear only app-owned scope. No photos, GPS, access codes, payment/financial/customer sensitive detail, message history or AI responses stored offline in initial release. Never store raw contact details offline. Only sanitized aggregate counts and nonsensitive job references as permitted; local drafts encrypted, bounded to user and tenant; define TTL proposed 24h draft and cache freshness 5 min max after verified session within remaining token lifetime. Offline revocation cannot be verified: explicitly mark stale/read-only, hide business data when lease ends, on process restart, or lock. No offline approval, pricing finalization, booking dispatch, financial posting, team/role/license edits, GPS or AI action; no privileged cached display after logout/expiry/known denial. Offline draft may be created during valid local session, after restart requires online same-identity reauth to unlock; different actor/tenant purge, no transfer. Confirm actual retention and policy with owner before coding.
Sync state machine DRAFT -> READY_FOR_REVIEW -> SENDING -> ACKNOWLEDGED or CONFLICT/UNKNOWN/EXPIRED; no automatic writes in first release. WorkManager unique work with network constraint and backoff only for idempotent reads/reconciliation while in-memory valid session available, otherwise mark WAITING_FOR_LOGIN and resume after explicit foreground auth; not a guaranteed background sync after process death. No generic retry of POST even for network timeout; per-operation audited server idempotency key/revision contract required before enabling any later replay. When absent, preserve local draft, get fresh source/target entity, explicit user confirmation and one submission; uncertain response = UNKNOWN, read authoritative server state or manual resolution, never auto-resend. Local UUID is not server idempotency proof. Never apply last-write-wins to money, schedule or role; no optimistic committed status. Queue cap 100 drafts, payload <=16KiB, bounded 1 concurrent sync/scope, backoff with jitter on reads (max 15min), TTL cleanup, cancel on scope change. No service bills, paid backend, FCM or notifications with customer PII. Push/update server out of scope. Test airplane mode, unstable network, process death, reboot, session expiry, revoked role/license, clock shift, key loss, concurrent editors, ambiguous ACK, duplicate tap, crash before/after dispatch.

## 5. Module delivery and roles
Existing registry 18 modules: CRM, Home DNA, Quote, Booking, Logistics, Coverage, Tracking, Customer Portal, Professional Portal, Quality, Finance, Governance, Inventory, Academy, Airbnb, Enterprise, Automation, Smart AI. 13D implements native read and supported reviewed actions for CRM/Home DNA/Quote/Booking first; other 14 modules represented by licensed read-only cards/details using exact existing server contracts only where verified; unavailable routes labelled not available, never fabricate feature parity. Full native CRUD parity and Super Admin separate later approval. CRM lead list/detail, client list, contact/convert only online with explicit confirmation and verified existing server role/contract. Quote preview and existing policy, no device-authoritative prices. Agenda read, proposed booking workflow, no offline dispatch. Logistics/coverage/tracking read-only (no background location or Maps paid SDK), portals administrative overview only, finance read-only/no offline cash or ledger writes; remaining modules read/preview, automation/Smart AI no execute. Owner/staff/viewer contract determined per endpoint, viewer never writes; test matrix role x license/module x operation x tenant. Never infer staff can perform owner-only action. Existing guard dependencies closure and entitlements enforced server-side.

## 6. HELENA AI boundary and 13E
Proposed native chat/briefing screen with source, capture/expiry, confidence/coverage, safe refusal, offline unavailable, no history persistence initially; trilingual. Actual HAI-10 read model and HAI-11 AccessPolicy are synthetic, owner-only, not valid runtime session authority. Existing SYNMERON smart-ai endpoints are NOT proof of HELENA integration. 13E client contract + synthetic stub tests only until bridge authorized and joint baseline exists. Proposed separate 13E-Gateway decision/approval (not authorized by any app phase): first reconcile final Stage12 with final HELENA using owner-approved branch and file manifest, re-run both general and dedicated HAI suites on exact joint SHA, resolve branch-filter workflow coverage. Then server-side adapter derives actor/tenant/role from existing authenticated request+TenantGuard, uses separate HELENA tenant data/credentials, no direct DB or bypass from device; owner-only first, staff/viewer denied until role design approved; proposed read-only /v1/admin/helena/briefing and POST /v1/admin/helena/query only after exact server contract, auth/consent/quota/audit, response limits and prompt-injection protections approved. Do not forward arbitrary sensitive CRM fields, secrets or customer data to external providers; fixtures only, reviewed sources, no autonomous operations or mixing of chemicals, booking, finance or notifications. No tool calls or write authority delegated to AI. Server-side allowlist, untrusted retrieval sanitized, no invented claims, verify source freshness, fail closed for unavailable/unsafe. Bridge requires separate exact backend file allowlist (including any registry/API dispatch changes, integration tests, docs and workflows) and owner authorization; cannot enumerate an honest final backend diff before joint baseline review. No edits to HELENA agent code. 13E-Gateway is a hard blocker for actual live HELENA app access and full integration homologation, not silently replaced by mocks.

## 7. Phases and proposed path inventory
Each phase requires explicit approval. 13A is the exact first implementation ceiling: 30 new files only, no existing path modification, no backend/HELENA/Dot, no install/merge/deploy, no Google Play, no paid services. All versions/checksums and compatible wrapper/KSP reviewed before dependency use. If exact build requires additional lockfile, generated Room schema, logo or path, stop for new scope approval. 13A contains native shell and synthetic state only (no authentication claims), debug APK on CI; unit/UI tests and dedicated workflow. Wrapper JAR is official verified binary, not fabricated.
- android-admin/settings.gradle.kts
- android-admin/build.gradle.kts
- android-admin/gradle.properties
- android-admin/gradle/libs.versions.toml
- android-admin/gradle/verification-metadata.xml
- android-admin/gradle/wrapper/gradle-wrapper.properties
- android-admin/gradle/wrapper/gradle-wrapper.jar
- android-admin/gradlew
- android-admin/gradlew.bat
- android-admin/.gitignore
- android-admin/app/build.gradle.kts
- android-admin/app/gradle.lockfile
- android-admin/app/proguard-rules.pro
- android-admin/app/src/main/AndroidManifest.xml
- android-admin/app/src/main/res/xml/network_security_config.xml
- android-admin/app/src/main/res/xml/backup_rules.xml
- android-admin/app/src/main/res/xml/data_extraction_rules.xml
- android-admin/app/src/main/res/values/strings.xml
- android-admin/app/src/main/res/values-pt-rBR/strings.xml
- android-admin/app/src/main/res/values-es/strings.xml
- android-admin/app/src/main/res/drawable/ic_synmeron.xml
- android-admin/app/src/main/java/com/synmeron/admin/MainActivity.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/Theme.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/AppShell.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/ScreenState.kt
- android-admin/app/src/test/java/com/synmeron/admin/ui/ScreenStateTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/AppShellTest.kt
- android-admin/README.md
- .github/workflows/synmeron-android-admin-quality-gate.yml
- docs/admin/STAGE-13A-NATIVE-FOUNDATION.md

Subsequent phase inventories below are proposed new paths, not approval. Revalidate exact count, existing paths, dependencies, lock/checksum changes, and required shared wiring before each authorization. Shared wiring limited to named 13A files: app/build.gradle.kts, app/gradle.lockfile, gradle/libs.versions.toml, gradle/verification-metadata.xml, AppShell.kt, ScreenState.kt, MainActivity.kt, the three localized strings.xml files, app manifest/network/backup rules if necessary, workflow and README; explicit phase-specific diff approval required. No global files modified. Room exported schema path proposed android-admin/app/schemas/com.synmeron.admin.data.LocalDatabase/1.json in 13C, migration tests for future versions separate.
### 13B proposed additions (14)
- android-admin/app/src/main/java/com/synmeron/admin/security/TenantBinding.kt
- android-admin/app/src/main/java/com/synmeron/admin/security/SessionStore.kt
- android-admin/app/src/main/java/com/synmeron/admin/security/AccessPolicy.kt
- android-admin/app/src/main/java/com/synmeron/admin/security/LocalUnlock.kt
- android-admin/app/src/main/java/com/synmeron/admin/network/CoreClient.kt
- android-admin/app/src/main/java/com/synmeron/admin/network/CoreContracts.kt
- android-admin/app/src/main/java/com/synmeron/admin/network/EndpointRegistry.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/SessionRepository.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/LoginScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/DashboardScreen.kt
- android-admin/app/src/test/java/com/synmeron/admin/security/AccessPolicyTest.kt
- android-admin/app/src/test/java/com/synmeron/admin/network/CoreContractsTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/security/SessionIsolationTest.kt
- docs/admin/STAGE-13B-SESSION-AND-CORE.md

### 13C proposed additions (13)
- android-admin/app/src/main/java/com/synmeron/admin/data/LocalDatabase.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/LocalEntities.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/LocalDao.kt
- android-admin/app/src/main/java/com/synmeron/admin/security/EncryptedPayload.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/OfflineRepository.kt
- android-admin/app/src/main/java/com/synmeron/admin/sync/SyncCoordinator.kt
- android-admin/app/src/main/java/com/synmeron/admin/sync/SyncWorker.kt
- android-admin/app/src/main/java/com/synmeron/admin/sync/ConflictPolicy.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/SyncCenter.kt
- android-admin/app/src/test/java/com/synmeron/admin/sync/ConflictPolicyTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/data/OfflineSecurityTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/sync/OfflineRecoveryTest.kt
- docs/admin/STAGE-13C-OFFLINE-SYNC.md

### 13D proposed additions (13)
- android-admin/app/src/main/java/com/synmeron/admin/data/CrmRepository.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/OperationsRepository.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/CrmScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/PropertiesScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/QuotesScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/AgendaScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/ModuleCatalogScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/ModuleDetailScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/ReviewActionScreen.kt
- android-admin/app/src/test/java/com/synmeron/admin/network/OperationRegistryTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/CrmJourneyTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/ModuleAccessTest.kt
- docs/admin/STAGE-13D-ADMIN-MODULES.md

### 13E proposed additions (6)
- android-admin/app/src/main/java/com/synmeron/admin/network/HelenaContracts.kt
- android-admin/app/src/main/java/com/synmeron/admin/data/HelenaRepository.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/HelenaScreen.kt
- android-admin/app/src/test/java/com/synmeron/admin/network/HelenaContractsTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/HelenaTrustTest.kt
- docs/admin/STAGE-13E-HELENA-INTEGRATION.md

### 13F proposed additions (8)
- android-admin/app/src/main/java/com/synmeron/admin/ui/SettingsScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/PrivacyScreen.kt
- android-admin/app/src/main/java/com/synmeron/admin/ui/DiagnosticsScreen.kt
- android-admin/app/src/test/java/com/synmeron/admin/security/ReleasePolicyTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/AccessibilityTest.kt
- android-admin/app/src/androidTest/java/com/synmeron/admin/ui/LifecycleRecoveryTest.kt
- android-admin/scripts/verify-release.sh
- docs/admin/STAGE-13F-FINAL-HOMOLOGATION.md

13B: Core auth, role/context, fail-closed API; real disposable integration TLS lab design/test approval separate if additional runner paths needed. 13C: encrypted offline/cache/drafts and safe sync. 13D: operational journeys and module catalog. 13E: client HELENA capability and contract tests; gateway separate approval and real integration blocking 13F. 13F: security/performance/accessibility, real integration regression, CI APK, physical owner acceptance. If gateway/physical device unavailable, mark restricted candidate approved only for completed phases; never award full 13 10/10. Proposed tests minimum 120 unit/contract cases + 40 instrumented/real-lab scenarios + existing general 7/7, existing HAI dedicated on approved joint commit; counts targets, not executed. Phase allocations: 13A 15/5, 13B 30/8, 13C 30/10, 13D 25/8, 13E 15/5, 13F 5/4 (unit/instrumented). Define exact traceable cases before coding; no test removal or weakening to meet count.

## 8. Engineering and CI
NIST SSDF prepare/protect/produce/respond, OWASP MASVS/MASTG storage/crypto/auth/network/platform/code/privacy/resilience, MIT specification/invariants and code review, Harvard web security and test discipline, Yale systems abstraction/fault isolation. Engineering Excellence Standard: least privilege, scope manifests, deterministic tests, exact SHA provenance, no secret/PII logging, measured performance, reversible changes. Reference practices, not university endorsement or formal NIST/OWASP certification.
Official references: https://developer.android.com/topic/architecture/data-layer/offline-first ; https://developer.android.com/topic/architecture/recommendations ; https://developer.android.com/privacy-and-security/keystore ; https://mas.owasp.org/MASVS/ ; https://csrc.nist.gov/pubs/sp/800/218/final ; https://ocw.mit.edu/ ; https://cs50.harvard.edu/web/ ; https://cpsc.yale.edu/ .
Dedicated Actions trigger on authorized feature branches and paths, separate job from existing seven-job gate; read-only contents, checkout/action SHAs pinned, no external secret/signing key, fork writes denied, bounded runner time, offline build reproducibility after approved cache, Gradle verification strict, dependency advisory review/SBOM if available with approved tools, lint/compile/unit/instrumentation, exact scope diff, manifest/network/backup policy, artifact hash. Debug APK artifact only for owner's manual installation after explicit authorization, label debug/not production; no release key in GitHub, no Google Play or updates/deployment. Emulator API min and representative latest supported Android version; physical Samsung/owner device check after approval (no assumption device installed). No performance claims until measured: proposed cold start p95 <=2s on named physical target, local cached render p95 <=300ms, six network read p95 <=2s in disposable lab, zero crash/ANR in defined 30-minute scripted session, no unbounded queues, 200% text, contrast >=4.5:1 normal text, TalkBack manual. Report model/API/build/network/test count and limitations; no SLA.

## 9. Original Stage 13 homologation gates (all pending)
1 exact scope/identity and native build reproducibility; 2 UX accessibility/trilingual/branding; 3 verified tenant/session/RBAC/role-license revocation; 4 protected local storage and offline lease; 5 safe sync, conflicts, unknown outcomes and no duplicate writes; 6 real Core CRM and module journeys with existing data/permission contracts; 7 real HELENA tenant-bound read-only bridge and dedicated HAI suite on joint SHA; 8 MASVS threat-model controls, dependency/security scan, no leaks, cross-tenant and negative tests; 9 measured performance/lifecycle and owner physical Android APK acceptance; 10 exact SHA existing Quality Gate 7/7 + dedicated Android and applicable HELENA gates, evidence/rollback GitHub and SentinelX. Pass each gate with evidence, no score inflation or mocked proof of live integration. Stage 13A can be certified independently against its limited shell scope, never full 13.

## 10. Risk and rollback
Critical: offline revocation impossible -> time-bound read-only minimization, online recheck; ambiguous writes -> UNKNOWN/no auto replay; tenant mixing -> strict origin/scope/AAD and purge; HAI synthetic access -> hard gateway prerequisite; insecure device -> platform sandbox, Keystore, minimal cache, no trust in root detection; dependency drift -> verified versions/locks; physical acceptance not available -> no full certification; public repo -> synthetic only; production endpoints not verified -> no deployment or real data. No server migrations or infrastructure change in client phases; no app migrations destructive to local drafts. Revert candidate commits/abandon feature branch, revoke lab sessions, discard isolated lab data only; user-installed app rollback/export of encrypted drafts needs separate approved test; do not uninstall real app or erase user data without explicit consent. Preserve current site, Dot/client app, all HELENA branches, Stage12/migrations, DB and production. Future code branch proposed feature/synmeron-android-admin-13a from approved exact Stage12 baseline with this planning doc as approved reference; verify latest stage12 docs CI and base before development. No code/merge/deployment before explicit approval.
