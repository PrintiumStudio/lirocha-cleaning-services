# Permanent Three.js runtime — approved historical release procedure

The approved runtime is an additive, immutable static module at
`/assets/three/r187/runtime.js`. Nginx serves it from the same origin; rendering
runs in the visitor's browser. No persistent Node service, CDN, Nginx/PHP restart,
configuration change, new permissions, controller change, or frontend rewrite is
needed. The current site does not import it until a separately reviewed feature
uses a dynamic import. Three.js and @types/three are pinned in the separate
runtime lock; The runtime build uses the existing Vite toolchain's locked esbuild 0.28.2 directly, avoiding duplicate auto-emitted Draco assets. The existing Vite frontend remains unchanged.
Use `createRenderer(canvas)` and implement a 2D fallback if it returns null.
Use `await createGLTFLoader()` for local GLTF/Draco and `await loadOrbitControls()` for orbit controls; dispose on teardown. Named WebGL exports replace the all-inclusive namespace. Both optional imports load only on demand. No external
model URLs. Future assets require individual license review and size limits.

## Homologation
Run the required Quality Gate, standalone tree-shaken runtime and lazy chunks (combined uncompressed JS maximum remains 2,500,000 bytes, excluding the separately fetched decoder binaries), TypeScript API probe,
Nginx same-origin static smoke test, Chromium WebGL pixel readback, GLTF parse,
WASM validation, no external request check and package allowlist/hash tests.
Draco compressed model decoding and physical mobile GPU coverage are not
established by these smoke tests; the estimator must test those as applicable.
The visual reference belongs to the later estimator, not this runtime.

## Deployment proposal (NOT authorized to execute)
Use only a green, reviewed immutable CI archive `lirocha-three-r187.zip`, its
independently checked SHA-256 and the separately reviewed installer. Root owner
must confirm exact target and no pre-existing r187, independently verify offsite
backup/restore readiness and authorize release. Upload archive outside web root.
Verify archive SHA-256, allowlist, no duplicate names/symlinks, manifest and
every file hash, including hash-named chunks in the fixed chunks/ directory. Extract into a root-owned private temporary directory outside
public web root on the same filesystem, then atomic rename into new
`/var/www/lirocha/assets/three/r187`; fail if destination exists.
Files 0644 and directories 0755; no chmod/chown of existing assets or directories.
Do not use the current frontend controller (it is pinned to v3). No sudo grants.
Validate MIME types (JS and WASM), HTTP 200 and SHA-256 for all public assets,
verify homepage/controller hashes unchanged, then perform safe browser smoke test.
No live mail tests. If validation fails, remove only the newly installed version
after confirming its exact manifest; keep release archive and evidence outside
web root. Never delete the existing site's assets directory. Future upgrades
use a new versioned directory and separately approved switch/rollback.

Historical preparation status: no production writes were performed during CI preparation. See installed checkpoint below.

## Exact reviewed installer commands (for owner after separate approval)
`python3 install-release.py verify /private/path/lirocha-three-r187.zip <reviewed-archive-sha256>`
`python3 install-release.py install /private/path/lirocha-three-r187.zip <reviewed-archive-sha256> --live`
`python3 install-release.py rollback /private/path/lirocha-three-r187.zip <reviewed-archive-sha256> --live`
CI exercises only `--sandbox-root` under a fresh /tmp directory, including duplicate-install refusal, wrong-hash rejection and rollback that preserves the old site. The installer requires Linux atomic no-replace rename, existing safe web root/assets parent, root-only ownership for live directories and same filesystem; fails closed otherwise. Live rollback quarantines only the exact version outside web root, without changing any previous files. Verify the separately reviewed installer hash before using it and keep both files off the web root. These historical commands are not authorization to reinstall or roll back the current runtime.

## Installed checkpoint — 2026-11-29
Owner manually installed reviewed archive SHA256 72893706c8faa2656f5bb73c490794c77a7b8150f10eb26f85da24b11bfe4f31 after green CI 46301505024 and 46301499545. SentinelX independently checked nine installed file hashes, HTTPS 200 and expected MIME, and unchanged homepage/controller hashes. No reinstall, live mutation or controller change is authorized for this repository consolidation. Runtime code and installer are unchanged from PR6. Offsite restore, live browser smoke and physical GPU/actual compressed Draco tests remain unverified. Separate explicit approval required for any future installation, rollback or other live write.
