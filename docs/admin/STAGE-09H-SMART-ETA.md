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

