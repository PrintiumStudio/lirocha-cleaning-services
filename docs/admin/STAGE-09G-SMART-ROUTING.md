# Stage 09G — Smart Routing Engine (isolated SaaS)

## Authorization and baseline
Owner explicitly approved the 12 files below, local OSRM and OpenStreetMap, GitHub-only validation and scoped corrections, SentinelX synchronization. No Android, paid service, merge, deployment, real data, VPS, production changes or privileges changes. Base 09F 552c16aa4598d951a2ac2e8bd6fa7e3d4ade21c3, Quality Gate 46556885604 success 7/7, 13,822 real TIGER road tiles, 24 counties, 1,018 Core checks and eight private browser cases. Preserve prior tests and production blockers.

## Architecture and provenance
Use official OSRM v6.0.0 Linux amd64 image pinned at sha256:5116c66d814485be70bc7b239be890e4d36f62b1025a2f1c8139c20fa2697309 (https://github.com/Project-OSRM/osrm-backend/pkgs/container/osrm-backend/399470569). NH and MA latest public OpenStreetMap PBFs from https://download.geofabrik.de/north-america/us/; verify publisher MD5 and record SHA256, source URL and metadata at build. Merge locally with osmium-tool installed ONLY on disposable GitHub-hosted runner. Process car.lua profile with extract, MLD partition and customize. Runtime pinned image, read-only graph, private internal network, no exposed ports, no outbound routing/geocoding API, no GPS storage or runtime request logging. OSM © OpenStreetMap contributors, ODbL; graph is not redistributed or committed. Dataset vintage varies with source snapshots; no independent publisher SHA256 claim. Temporary graph cleanup. Partial network at state boundaries may omit alternate routes; no guarantee of completeness, speed limits, real traffic or navigation.

## Contract and fail-closed behavior
Existing authenticated context/recommendation routes only, same authorization and revision, no booking writes. Default feature off outside enabled disposable lab. Local routing requires configured base and explicit operator-confirmed job coordinates for all required nodes, max 42 points/180 directed legs. No independently verified address geocoder, city centroid substitution or user-supplied upstream URLs. Regional bounding box is not a state-boundary verification; state/locality is operator-declared. Use OSRM table duration/distance, 100m maximum snapping, no fallback speed. Reject invalid, incomplete, duplicated, out-of-region, unreachable or oversized input. Round time and distance up into existing planning units. Existing coverage and contractor constraints, manual mode, pricing and schedule logic remain. Engine outage returns safe error, not a manual fallback or zero. Return source, estimate status, directed legs, no traffic, no booking; keep manual mode explicit. No street route geometry overlay, ETA to tracked customer, traffic, multi-crew, geocoder or automated booking; separate authorization.

## Exact authorized paths
- admin-lab/bin/build-routing.sh
- admin-lab/compose.yaml
- admin-lab/run.sh
- admin-lab/public/router.php
- admin-lab/public/app.js
- admin-lab/public/index.html
- core/src/RoadRouting.php
- core/src/AdminLogistics.php
- core/src/RoutePlanner.php
- core/tests/routing.php
- frontend-v3/tests/admin-lab/admin.spec.ts
- docs/admin/STAGE-09G-SMART-ROUTING.md

## CI acceptance
Full existing Quality Gate 7/7 at exact new HEAD. Test actual public city-center NH/MA interstate routes, two directed legs, unit rounding, impossible snap, invalid inputs, actual engine stop/restart and disabled flag, tiny synthetic one-way graph processed by same pinned engine/profile, private network and read-only mounts, no direct routing proxy, actual browser recommendation + policy/auth/stale context, mobile, no mutation and logout cleanup. Prior 09F map/browser and all Core/security/frontend/recovery checks unchanged. Ten technical criteria: provenance, graph build, directional routing, validation/fail-closed, logistics integration, coverage policy, authorization/privacy, UI/responsiveness, regression, documentation/exact CI. No 10/10 claim until evidence. Rollback: abandon isolated branch; original 09F intact. No deployment or promotion authorization. Actual production resource sizing, backups and geocoding/ETA/notifications remain separate.

## First CI correction — 2026-11-30
Run 46561197135 at 4338cdd979f3fb6ba0fb094fc0b80fc55dcfce5c failed Core job 142348811545: Geofabrik Massachusetts 312311538-byte PBF repeatedly hit curl 180s timeout after ~98–105 MB; NH checksum and pinned image pull passed, 24/24 TIGER counties and 13822 tiles passed. Five jobs passed; Core and aggregate failed. Increase bounded per-transfer timeout to 780s and fetch both independent state files concurrently; require both successful checksums before merging. No tests removed, no alternate source or partial graph accepted. Exact new HEAD must pass full CI; no routing success claimed yet.
