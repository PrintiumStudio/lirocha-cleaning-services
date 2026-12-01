# Stage 09H — Smart ETA (isolated SaaS)

## Authorization
Owner explicitly approved the ten paths below, local OSRM, GitHub-only validation and corrections until 10/10, SentinelX synchronization. Base 09G exact 212d33d8428aecf2a75fe82c6ee6b288f644cf99 CI46563621729 7/7 success. No Android, paid API, production/VPS, live data, database migration, merge or deployment.

## Contract
Existing consented tracking owner/customer views only; no arbitrary routing endpoint or destinations from viewers. Use saved operator-confirmed destination and current GPS fix from the active authorized trip. Reuse 09G local OSRM matrix (single forward leg, 2s transport timeout), same car profile and 100m snap limit. Return ETA minutes (round up, minimum 1), estimated UTC arrival time, remaining road miles (round up), source and explicit no-live-traffic flag. ETA is approximate based on profile, not traffic, a guaranteed arrival or verified geocoding. No route geometry or additional stored GPS. Cleaner write response remains without ETA. Failed route, disabled engine, invalid fix, expired session, stale fix (>60s), future fix (>5s), accuracy >100m and other lifecycle states return null estimate, never guessed speed or straight-line substitution. Same snapped point is not automatic arrival. Revalidate expiry after bounded engine call under existing tracking lock; cost of local calls per authorized poll and production rate limiting/load testing remain release blockers. Freshness of an estimate limited to 10 seconds and remaining authorized window/fix age; browser subtracts request elapsed time, clears on expiry, arrival, errors, close, revocation and stale response. Existing five-second polling, no additional API or persistent storage. Display Eastern time, minutes, road miles, source and no traffic; existing map stays separate and unchanged visually. No external coordinate requests.

## Exact authorized paths
- core/src/SmartETA.php
- core/src/LiveTracking.php
- core/src/RoadRouting.php
- core/tests/eta.php
- core/tests/tracking.php
- admin-lab/run.sh
- admin-lab/public/tracking.js
- admin-lab/public/tracking.html
- frontend-v3/tests/admin-lab/admin.spec.ts
- docs/admin/STAGE-09H-SMART-ETA.md

## Required evidence
GitHub exact-head Quality Gate 7/7, prior 1018 checks, prior OSRM16 checks and stop/restart, real ETA with public synthetic NH city-center coordinates, null on actual stopped engine, disabled/stale/future/out-of-region/invalid states, no automatic arrival, UTC estimate, freshness and honest source, customer+owner API, browser render and clearing, no external requests, all nine private browser cases, frontend84+19, Lighthouse and restore. Ten technical criteria: authorization, local engine, estimate correctness, freshness, outage handling, lifecycle/privacy, UI, security, regressions, documentation/exact CI. No fabricated success. Rollback by abandoning candidate; original 09G remains unchanged. Production device/traffic/retention/capacity/HTTPS/homologation, names, notifications and additional stages remain separate.


## Authorized cartographic reliability correction
Owner expressly extended the ten-file scope to admin-lab/bin/build-routing.sh and .github/workflows/quality-gate.yml (Core timeout only). Initial run 46569929767 attempt 2, Core142388665639 failed before ETA checks: Massachusetts PBF transfer timed out at 780s with 175750652 of 312311538 bytes. Existing five jobs and Core migration/API/security/recovery passed; no ETA success claimed. Replace monolithic transfer with 16 MiB independently retriable ranges, at most four workers per state and eight total; verify HTTP 206, exact Content-Range, size and identity encoding, retain only validated partial bytes, resume at exact offset, reject inconsistent source length or corrupt checksum, verify publisher MD5 before/after and log SHA256. Bounded 32-minute transfer budget, 60-minute Core job for full regional graph and all prior tests; no partial graph, skipped test, new API or vendor. Local HTTP fixture tests real truncated transfer/resume, invalid range rejection and corrupt checksum; external range support and actual full data remain mandatory. Retain pinned OSRM and full existing CI. Runner usage may increase; no paid API. New exact HEAD required for 10/10. No Android/workflow, merge/deployment, production or VPS changes. Rollback abandon isolated branch; 09G unchanged.

## Transport correction 2
Run 46577066229 Core142402104439: all three segmented downloader fixtures passed, TIGER 24/24 and 13822 tiles passed, but both publisher checksum HTTPS connections failed immediately (curl7), before remote range or ETA tests. Add bounded eight-attempt exponential backoff for transient checksum transport failures, probe and interrupted segment retries; invalid checksum/Content-Range still fails closed. New local fixture returns two HTTP503 errors then a valid MD5; invalid publisher response separately rejected. No graph or coverage substitution, no test removed, same 32min transfer/60min Core budgets. Source outage may still prevent validation; require exact new CI evidence. Only downloader and stage documentation modified within approved scope.

## Transport correction 3
Run 46577834925 at 3bfebbe05c27e25b204bb18278ede8c9c32bcbb9: five jobs passed, Core failed before graph/ETA with HTTP301 on the one-byte range probe despite curl --location. All five local downloader fixtures and TIGER24/13822 passed. Likely curl max-filesize=1 rejects the redirect response body before following Location. Permit a bounded 64KiB transport ceiling for small ranges only; final 206 exact offset, length, encoding and total checks remain mandatory, no oversized final body accepted. Add local 301 with 2048-byte body redirecting to actual valid 206 one-byte probe. Preserve HTTPS-only redirects in production, maximum three redirects, existing deadlines, checksums and all tests. No change to application or workflow. Actual remote graph and ETA still unverified; require exact-head CI. Rollback abandon isolated branch.
