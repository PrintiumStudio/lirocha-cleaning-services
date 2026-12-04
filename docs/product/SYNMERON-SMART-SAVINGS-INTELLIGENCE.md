# SYNMERON Smart Savings Intelligence
**SSI-P0 — Product concept and technical feasibility v1.0 | 2026-12-03**
**Tagline:** Spend Less. Earn More.  
**Parent brand:** SYNMERON — One Platform. Infinite Possibilities.  
**Status:** Owner-requested documentation only. Proposed future module; not implementation or production approval.

## 1. Product mission

Help service businesses lower controllable operating expenses and improve net margins by finding relevant, trustworthy offers on supplies, chemicals, materials, equipment, fuel, PPE, uniforms and maintenance. Deliver general eligible offers on the future SYNMERON institutional website and personalized offers in the authenticated CRM and app. Do not modify the Li Rocha site or existing apps. Savings must be measurable, not merely advertised discounts. A subscription-value dashboard can compare confirmed savings with subscription fees without guaranteeing profitability.

## 2. Universal segment coverage

| Segment | Examples |
|---|---|
| Cleaning — residential and commercial | microfiber cloths, mops, gloves, commercial cleaners, vacuums |
| Painting | paints, primers, rollers, brushes, sprayers |
| Construction | building materials, cement, tools, machinery |
| Framing | lumber, fasteners, saws, compressors |
| Epoxy Services | approved resins, pigments, abrasives, surface preparation equipment |
| Landscape | mowing equipment, irrigation, garden tools and approved fertilizers |
| All | gasoline, diesel, PPE, uniforms, vehicle/equipment maintenance |

Design for future vertical adapters and tenant-specific category preferences. Existing segment registration is not evidence that every operational adapter has shipped. No promotion of restricted or unsafe products; check approved category rules.

## 3. Supplier and fuel source strategy

Candidate integrations from the prior feasibility study; none selected, connected, contracted or authorized by this record. Availability, quotas, regional coverage, data rights, app and website display rules, costs and approval requirements must be revalidated directly before implementation. Official starting points are for due diligence, not proof of current eligibility.

| Source | Proposed integration / limitations |
|---|---|
| Amazon | Creators API or currently authorized affiliate catalog; verify allowed display, refresh, price history and mobile usage. https://affiliate-program.amazon.com/ |
| Walmart | Affiliate Marketing API or approved feed; verify credentials and scope. https://affiliates.walmart.com/ |
| Home Depot | Authorized affiliate catalog/feed and local inventory where available. https://www.homedepot.com/ |
| Lowe's | Affiliate/creator partnership; verify feed rights. https://www.lowes.com/ |
| Costco and Sam's Club | Commercial partnership research, membership and quantity conditions. https://www.costco.com/ ; https://www.samsclub.com/ |
| Harbor Freight | Authorized integration or direct supplier agreement; no assumption of public price API. https://www.harborfreight.com/ |
| Grainger and Uline | B2B supplier negotiations, approved catalog and volume quotes. https://www.grainger.com/ ; https://www.uline.com/ |
| Local suppliers | First-party supplier portal with verified business identity, moderated offers and expiration. |
| EIA | Regional weekly fuel benchmark, NOT station-level live prices. https://www.eia.gov/petroleum/gasdiesel/ |
| GasBuddy | External price lookup or expressly licensed feed; no assumption of redistributable API. https://www.gasbuddy.com/ |
| OPIS | Candidate licensed commercial station-price data. https://www.opis.com/ |
| Google Places | Evaluate fuel-price fields, coverage, billing and terms; not assumed free. https://developers.google.com/maps/documentation/places/web-service/ |
| SYNMERON Fuel Community | Opt-in first-party station reports, price timestamp, fuel grade, payment/member conditions, moderation and confidence; not guaranteed live coverage. |

No unauthorized scraping, bypass of access restrictions, copied catalogs/images without license, invented inventory, unapproved paid API, credential collection or affiliate enrollment. Start with synthetic fixtures, manually curated authorized offers, partner submissions and permitted public data. Verify source terms before storage, redistribution, deep linking, attribution and history; purge data on license expiry when required. Separate regional averages from station observations. Label paid sponsorship and affiliate relationships clearly; FTC guidance starting point https://www.ftc.gov/business-guidance/advertising-marketing/endorsements-influencers-reviews . Legal review required before launch.

## 4. Functional requirements and UX

- General website offers only when publication and affiliate terms allow; authenticated tenant dashboard/app adds relevant category, preferred stores, ZIP/radius, inventory needs, quantity, budget, price threshold and purchase history where approved. No cross-tenant disclosure. Coordinate Dot and future admin/professional app owners; no changes to those clients now.
- Offer cards: product identity/SKU/GTIN when available, variant, pack size, unit measure, supplier/store, location, current price, substantiated reference price if allowed, discount, shipping, taxes when known, minimum quantity, membership/coupon/payment conditions, availability, source, observed/updated timestamp, validity and official purchase link. Display unknown values as unknown, stale offers clearly or suppress, remove expired offers from discovery.
- Compare only like-for-like variants, units, quantities, condition and eligibility. Normalize total landed cost and unit cost; avoid misleading MSRP comparisons, unavailable prices or exaggerated savings. Show limitations where shipping/tax cannot be determined. Deduplicate same source/store/product/variant; separate regional offers and online vs in-store.
- Categories and watchlists; price history where permitted; personalized alert feed; opt-in notifications, quiet hours, unsubscribe, per-tenant quotas and frequency caps. Do not require background location. Do not automatically buy or commit funds.
- Proposed original navy (#071426)/teal (#00DCC0) visual direction: Smart Savings overview, monthly verified savings, annual projection separately labeled, category filters, eligible deals, source/time, comparison and fuel map/route panel. Use accessible contrast, keyboard support, responsive layouts and independent en-US, pt-BR, es-US language preferences (coordinate WFI-01); USD in initial US market. No reuse of unlicensed supplier imagery.
- Illustrative prototype only: microfiber 50-pack $19.99 vs $29.99 ($10), commercial cleaner 1 gallon $14.99 vs $24.99 ($10), wet/dry vacuum $89.99 vs $129.99 ($40). These are fictional examples, not actual vendor offers, stock or recommendations. Dashboard example $287.50 monthly and $3,450 annualized is hypothetical.

## 5. Smart Fuel Intelligence

Use Smart Logistics/coverage/ETA/route engine where approved, vehicle class/fuel grade and consumption, expected fill gallons, ZIP or explicitly authorized route corridor. Compare total trip cost, not simply cheapest listed gallon. Never expose customer addresses, worker routes or precise location to providers without separate approved privacy/contract review. Prefer coarse geography and local route computation. No off-shift monitoring; no automatic route diversion. Show data freshness, uncertainty, cash vs credit, membership, grade, station opening/availability when verified, and additional miles/time; avoid incompatible fuel.

Proposed formulas:
- gross fuel savings = (comparable baseline USD/gal - candidate USD/gal) * eligible fill gallons.
- incremental fuel cost = incremental round-trip route miles / vehicle MPG * estimated fuel price per gallon; incremental time cost = extra minutes / 60 * approved labor/time cost per hour.
- net fuel savings = gross savings - incremental fuel cost - incremental time cost - incremental fees. Unknown inputs explicitly labeled; distinguish cash savings from opportunity cost; use only comparable grades/payment/discount eligibility and actual route estimates.
- Example stations $2.79, $2.89, $3.09/gal and deviations 0.3, 1.2, 0 miles are fictional, not current prices. The least expensive gallon is not necessarily best net value.
- Community reports: verified station identity, grade/payment conditions, timestamp and source type; confidence, duplicate/fraud/outlier checks and expiration. Evidence receipt images are optional future scope, with personal/card data redaction. Never label weekly EIA benchmark as live station price.

## 6. Inventory and Finance integration

Reuse existing Inventory & Supply Intelligence (10I), Finance Intelligence (10H), Smart Logistics (9C–9H), tenant/licensing (10O) and approved Helena interface when available. Low stock or user watchlist -> approved source search -> normalize/match needed product -> evaluate suitability and landed cost -> display ranked deals -> owner review -> external purchase only by user -> optional receipt-confirmed saving. No automatic inventory adjustment, purchasing, accounting entry, payment, stock reservation or supplier messaging. Future controlled accounting adapter must preserve ledger invariants, deduplication, audit and explicit owner approval.

Chemical suitability: match intended surface/use, product identity, manufacturer instructions, required SDS and label, concentration and approved product list. Flag incompatible or unknown products for human review; do not make substitutions based on price alone, prescribe unverified dilution, mixing or use. Where applicable review EPA/OSHA requirements and supplier labeling with qualified personnel.

Savings calculations (proposed, using integer monetary cents and explicit rounding):
- comparable baseline landed cost minus actual/eligible landed cost = potential savings; use documented like-for-like baseline, not arbitrary list price. Label negative savings honestly.
- confirmed savings = receipt-verified comparable baseline minus actual paid amount including applicable fees, adjusted for returns and rebates once confirmed. No double counting. Potential, claimed, confirmed and reversed/refunded states separate. Keep audit trail and source evidence.
- Monthly projected savings = eligible monthly spending * assumed percentage. Example $600 supplies + $400 chemicals + $500 materials/equipment + $800 fuel = $2,300/month; hypothetical 15% = $345/month, $4,140/year (constant spending assumption). User can adjust categories and 0–40% scenario. Annualization is not a guarantee.
- Dashboard reports confirmed monthly/year-to-date savings, potential savings separately, net subscription-value comparison, and source coverage/last update. Do not count affiliate commission as customer savings.

## 7. Monitoring and architecture proposal

Default initial configuration (proposed, not activated): US/USD; en/pt/es; eligible source polling target every 30 minutes only when licensed and within limits; configurable 20% discount threshold (or explicit unit/net savings threshold when reference price absent), max 10 deals/day per company, ZIP and configurable radius; history per source license; website/app notifications opt-in; automatic buying disabled. Daily/weekly sources stay on actual refresh cadence. “Real time” only when feed supports verified timely updates, otherwise show timestamp and actual cadence.

Use existing PHP/PostgreSQL/React/TypeScript stack and separately approved native app contract. Source adapters (official APIs, licensed feeds, moderated community/partner entries) -> ingestion/normalization and validation -> canonical offers, price observations and freshness policy -> matching/ranking -> tenant-scoped preferences and inventory/fuel adapters -> read-only website/CRM/app API -> opt-in alerts. Prefer modular monolith, no new dependencies or paid service assumed. No external services contacted or scheduled jobs created in this documentation task.

Proposed logical entities (not schema authorization): sources and licensing policy, suppliers/stores, catalog product variants/units, offers, price observations, fuel station/observations, tenant preferences/watchlists, deal matches, alert events and savings evidence. Separate globally redistributable source catalog from tenant-specific business data. Never place tenant-specific purchase history in shared catalog. Enforce backend RBAC/entitlement and tenant boundaries, stable canonical IDs and locale separation. Allowlisted source endpoints, credential isolation, bounded inputs/response, SSRF protection, rate limits, retries with backoff/jitter, cache TTL by source policy, deduplication, idempotent ingestion, job leases and source failure isolation. Do not keep expired source prices as actionable. No arbitrary external URLs or untrusted HTML. Track freshness lag, coverage, error rate, dedup rate and queue depth; log no tokens/PII. Add budget ceilings and per-source kill switches. Define scale/performance/recovery targets before implementation; no throughput or cost guarantee.

## 8. Commercial models (future, optional)

Affiliate commissions, supplier marketplace participation, exclusive negotiated deals, collective purchasing, fuel partnerships and cashback where permitted. Clearly disclose material relationships and sponsored placements; objective savings ranking must not secretly favor commission. Sponsored content separate and labeled. Group buying requires separate agreements, owner opt-in, volume/availability validation and no automatic commitments; settlement, tax, refunds, cashback accounting, contracts and payment processing require separate scope and legal review. No guaranteed revenue, partnerships or free APIs. Commercial costs (feed license, API usage, storage, moderation, notifications and support) remain unverified.

## 9. Proposed roadmap and test targets

SSI is a separate namespace; does not replace approved core, 11F, WFI or Helena roadmaps. Each stage requires explicit exact-scope owner approval, file/service ownership review and current baseline verification. Acceptance targets below are not executed.

| Stage | Proposed scope | Acceptance target |
|---|---|---|
| SSI-01 Smart Deals Engine | Synthetic/manual offers; canonical records, normalized costs, freshness, filters and ranking; no real feeds | exact variant/unit/price arithmetic, validity, stale and duplicate tests, RBAC, safe links |
| SSI-02 Supplier Integration | source registry, licensed adapters, rate/budget controls; synthetic contracts first | source consent/terms, quota, retry, malformed data, outage, secret isolation, no unauthorized external calls |
| SSI-03 Price History & Comparison | permitted observations, comparable reference, price alert thresholds | correct pack/unit/landed cost and history eligibility, dedup, retention, missing data and fair rank |
| SSI-04 Smart Fuel Intelligence | approved regional/station sources and local route net savings | grade/condition/freshness, extra miles/time, baseline vs station, privacy and negative/unknown savings |
| SSI-05 Inventory Savings Integration | read-only stock needs and approved product matching, finance savings preview | tenant and SKU matching, chemical restrictions, no inventory or ledger mutation, receipt/reversal integrity |
| SSI-06 Personalized Deals & Alerts | tenant preferences, category/ZIP/radius, max10/day, in-app inbox | consent, unsubscribe, quiet hours, alert dedup, timezone, failure handling, no external pushes without approval |
| SSI-07 Affiliate & Supplier Marketplace | disclosed links, verified supplier onboarding and moderated offers | eligibility, licensed display, transparent ranking, fraud/moderation, audit, legal review |
| SSI-08 Group Buying Intelligence | opt-in aggregated non-identifying demand, nonbinding volume proposals | tenant privacy, aggregation threshold, quantity/price validity, cancellation, no automatic commitment |
| SSI-09 Helena AI Savings Advisor | coordinated read/preview recommendations, provenance and uncertainty | authorized data only, no unsafe chemical substitution, no autonomous purchase/payments, no unapproved external models |
| SSI-10 Full Savings Homologation 10/10 | integrate approved scope across CRM/site/app contracts and supported verticals | exact GitHub CI, security/privacy, accessibility, source rights, recovery, measured savings and device/manual acceptance |

## 10. Governance, risk and rollback

Verified reference baseline: 11E branch feature/synmeron-experience-11e commit 9f8feedd2cdc3c89b584bd97bd0ec12e1acd45e7, previously confirmed Quality Gate 47221698076 7/7. Baseline is not SSI test evidence. Master SentinelX sxc_390D1H9J rev237, WFI-P0 context sxc_STMTV34S, multi-agent protection context sxc_NKY7F491. Preserve parallel 11F, WFI, Dot and Helena work. Revalidate baseline at future implementation. Apply canonical AGENTS.md, rules 1/2, Engineering Excellence Standard (MIT/Harvard educational practices with traceability, not certification). Exact scope, threat model, dependencies, risks, file list, acceptance tests and rollback require owner approval. No Copilot, paid dependencies, external contracts, API keys, automation schedules, production data, VPS, app, website, backend, database, workflows, merge or deployment changes under this request.

Ten proposed gates: (1) exact scope and isolated branch; (2) schema/contracts/build; (3) offer normalization and mathematical integrity; (4) tenant/RBAC/entitlement; (5) freshness, rate, dedup, concurrency and failure; (6) chemical/product suitability, privacy and source terms; (7) transparent affiliate ranking and audit; (8) responsive/accessibility/localization and notification consent; (9) regression, backup/restore and measured performance where relevant; (10) exact-commit GitHub Quality Gate and documentation/rollback, plus separate manual/legal/provider/device approvals before real release. No weakened tests or unsupported 10/10 claim. For future publication rule 2 requires exact release SHA, paths, hashes, routes, roles, settings, migrations, screens, tests, health/backup/rollback and unchanged systems. Rollback of this documentation is discard isolated branch or authorized revert; no runtime effects. Future rollout requires separately approved feature/source kill switches and recovery procedure.

## 11. Decision log

Owner requested documentation of the preceding Smart Savings concept. SSI-P0 records the proposal, not approval of SSI-01 implementation, source access or pricing/commission agreements. Recommended first deliverable is SSI-01 exact scope on synthetic and authorized manual data after coordination with existing roadmap; actual live integrations follow only after source rights and cost review. All examples and parameters are illustrative/proposed. The public-source candidates above preserve the preceding research direction; access terms were not newly audited in this documentation-only turn.
