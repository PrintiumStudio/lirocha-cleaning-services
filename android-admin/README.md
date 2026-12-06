# SYNMERON Android Admin · 13A

Native synthetic foundation only; no authentication, network permissions, backend, persistence, sync, real company data or HELENA access. Identity: proposed independent com.synmeron.admin; debug 0.1.0-foundation. Palette is the accepted SYNMERON experience token palette; vector is a temporary S monogram, not final emblem. English, Portuguese (Brazil), Spanish system resources.

Use JDK 17, Android SDK 36 / build-tools 36.0.0 and Gradle 8.13. Official wrapper hash and distribution pin are checked before execution. Verification metadata is the reviewed checksum seed from Consignium exact SHA 24ab40d5550f7151b9795c9be24ca9718924bea98a4b8a7ea8306d19ee27917f (run 47647115413 success); unused checksums are not dependencies. No Room/KSP/network library included. Strict dependency verification is mandatory, no --write-verification-metadata in CI. Lockfile begins with explicit bootstrap marker: first runner generates lock evidence using strict verification, compiles test APK and runs tests; aggregate cannot certify until reviewed generated lockfile is committed and replayed unchanged. Do not install debug APK without owner permission. No paid services, Google Play or deployment.

After lock review: ./gradlew --no-daemon --dependency-verification strict :app:assembleDebug :app:lintDebug :app:testDebugUnitTest :app:assembleDebugAndroidTest. Only disposable emulators in CI. See stage document for scope and limitations.

## 13B candidate
Version 0.2.0-session-core / code2. Ordinary APK remains unconfigured (no production endpoint). Separate generated debug lab resources only for real synthetic TLS tests. Memory-only bearer, read-only aggregate dashboard, no operational writes. Frozen 13A lock/metadata. Run CI; do not install on a real device. See 13B plan and evidence. No homologation claim before gates pass.
