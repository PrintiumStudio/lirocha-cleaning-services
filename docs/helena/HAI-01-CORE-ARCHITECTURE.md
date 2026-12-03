# HAI-01 — Helena AI Core Architecture
Owner authorization: exact 17 additive paths, eight isolated tables, engineering standard, test and document; base 11D 4502892268a1fe825f552d95f7af2cdd3711bc03, run47171037183 success 7/7 and 32/32 advanced cases. No new application dependency, external model/service, internet research, Copilot, production, VPS, merge or deployment. Preserve Dot's website/customer Android and all existing files. Separate visual approval docs branch is not merged or altered.

## Architecture and bounded behavior
Trusted server adapter (future; not implemented) → Actor + strict structured request → policy → tenant-bound ledger + quota → fixed skill bridge contract / AI gateway → deterministic fixture provider → validated enum response and atomic audit/evaluation/usage. Actor is a trusted in-process object only; no HTTP route, credentials or real model. The test adapter constructs synthetic identities. Production authentication, entitlement checks, conversation, real RAG, chemical knowledge, user consent/retention and model selection are later separately authorized stages. No free-text prompt or user instructions, no arbitrary code, URLs, SQL, tool calls or business mutations. Ten existing 10K skills are read/preview interface descriptors, not invoked. No raw prompt, customer data or provider credential is stored. Language codes are contract-only, not proof of translated conversation. Safety returns handoff, no chemical recipe; no claim of protection against real-model injection.

## Database and authorization
Eight tables: settings, profiles, providers, permissions, requests, audit_events, evaluations, usage (all helena_ prefix in private helena schema). Two separate PostgreSQL18 clusters/volumes/internal networks with distinct ephemeral runtime credentials, fixed tenant UUID, no host ports or cross-tenant database selection. Default paused and kill switch active. Only trusted lab admin enables policy revision; runtime selects configuration and inserts bounded metadata, cannot update/delete or alter schema. Lock serializes admissions per tenant. Unique request IDs reject replay (no cached response), quota 4/minute per actor and 30/24h per lab tenant, one fixture unit/request. Atomic rollback on provider/storage failure. Denials return bounded codes, not persisted; successful fixture events only. Policy changes concurrent with admitted work are not instant cancellation; production policy transactions/revocation and auth adapter remain later work. No production migrations, preserve Core 18 migrations and manifest. Quarantine restore verifies all eight table digests and peer unchanged, not a complete disaster recovery certification.

## Engineering Excellence — source to practice to evidence
MIT 6.102 Software Construction (https://web.mit.edu/6.102/www/): explicit types, representation invariants, defensive inputs and tests → Contracts, Policy, PostgreSQL constraints, negative tests.
Harvard CS50 Web testing/CI (https://cs50.harvard.edu/web/notes/7/) and security/scalability (https://cs50.harvard.edu/web/weeks/8/): small isolated contracts, least privilege, repeatable integration → private disposable lab, role grants, exact-scope GitHub check and existing mandatory Quality Gate. No university certification or claim that general course material validates an AI system. AI-specific research, red teaming and human evaluation deferred.

## Ten acceptance criteria — evidence required, not pre-certified
1. Exact 17 additive files and original 11D ancestry.
2. PHP lint and registry/typed request/response checks.
3. Eight PostgreSQL tables, constraints and atomic metadata.
4. Two tenant instance boundaries and foreign identity rejection.
5. Role denial, paused state, stale policy and kill switch.
6. Structured input/injection rejection and provider fail-closed.
7. Ten existing skill identifiers; preview contract only.
8. Concurrent quota and backup/restore digests, runtime ACL.
9. Exact-SHA Helena workflow and existing seven-job Quality Gate success.
10. Documentation, audit evidence, SentinelX synchronization and reversible branch scope.
All must be verified after actual CI. No skip or pass assumption. Backup here is disposable only; rollback abandon isolated branch and its disposable volumes. No site, app or real data modified. Owner approval for production separately required.
