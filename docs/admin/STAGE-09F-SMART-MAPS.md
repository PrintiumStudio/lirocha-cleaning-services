# Stage 09F — Smart Maps (isolated SaaS)
## Authorization and scope
Owner explicitly approved the ten files listed below, TIGER/Line 2026 official data, GitHub-only testing and corrections within scope until technical 10/10, SentinelX synchronization. No Android, paid services, merge, deployment, VPS, production or real customer data. Base integrated SaaS 76414e47cf65e663571b9686e44a8933f5d0f4b8, CI46554867572 all seven jobs passed.
## Source and reproducibility
US Census Bureau TIGER/Line 2026 All Roads county shapefiles: https://www2.census.gov/geo/tiger/TIGER2026/ROADS/ . Exact 24 county codes 33001 through 33019 odd and 25001 through 25027 odd. The index was reviewed. Geographic NAD83 coordinates approximated to Web Mercator at zoom 14. Standard-library Python verifies bounded ZIP and shapefile sizes, expected CRS, record lengths, geometry, county coverage, records per county, real road samples in Manchester and Boston, PNG self-test, records actual downloaded SHA256 values and source URLs in local manifest and CI log. No independent publisher checksum asserted; source TLS and archive CRC used, hash records exact bytes. No raw archive or generated tiles committed; temporary tiles and manifest deleted at end of lab. No new dependency.
## Visualization and privacy
Road-only grayscale PNG tiles, no street labels, land/water styling, verified road graph or navigation. Fixed z14, center tile required, partial coverage explicitly labeled. Same-origin loopback lab, read-only mount, disabled by default; test disabled first then enable explicitly in disposable CI. Reject invalid coordinates, write methods, query, cross-origin, cross-site requests. No GPS/addresses sent to Census or external runtime, no position history in tile data; tile requests reveal coarse area to local gateway only, lab logs disabled. Static road geometry is public non-personal data, access to GPS remains controlled by existing consent/capability/expiry. Clear canvas on stop, arrival, revocation, expired/no fix. Uncertainty indicator approximate; no driving ETA, traffic, navigation, street names, one-way/turn restrictions, speed limits or routing graph. Smart Logistics continues using operator inputs; never substitute straight line for road route. No public service expansion.
## Exact authorized files
- admin-lab/bin/build-road-tiles.py
- admin-lab/compose.yaml
- admin-lab/run.sh
- admin-lab/public/router.php
- admin-lab/public/tracking.html
- admin-lab/public/tracking.js
- admin-lab/public/tracking.css
- frontend-v3/tests/admin-lab/admin.spec.ts
- docs/admin/STAGE-09F-SMART-MAPS.md
- docs/admin/STAGE-09DE-INTEGRATION.md
## Mandatory CI
All seven Quality Gate jobs and existing tests retained. Verify all 24 archives, real nonblank PNG, fixed sample paths, read-only mount, disabled/active/missing tile, route denial, browser actual road pixels and no outbound requests, failure fallback, fresh fix, arrival canvas clearing, revocation, prior cross-feature permission and policy persistence, mobile reflow, and all Core/logistics/coverage/Lighthouse gates. No passing claim until exact HEAD evidence. CI uses synthetic public city-center coordinate, not customer data.
## Rollback and open blockers
Abandon isolated branch if unsuccessful; original integrated baseline unchanged. No live change. Separate owner approval for routing/ETA, notification delivery, production dataset review, privacy retention/purge, user acceptance, promotion and release. Map is reference geometry, not navigation; verification of real road graph and legal/privacy review remain separate.
