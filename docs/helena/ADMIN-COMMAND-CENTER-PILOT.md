# HELENA Command Center · SYNMERON Admin pilot

Candidate based on the reconciled Admin 11F and HAI-12 commit `08b1062a75931128360adc68dd680afb028bc2ab`. The owner-only company dashboard displays an executive summary, alert and source validity indicators using deterministic synthetic data scoped to the server-verified company. This is a Core-local fixture implementing a bounded view, without a database connection to the HAI-09 command ledger. Existing HAI-09 through HAI-12 laboratories remain independent.

The same-origin read endpoint is `GET /api/v1/admin/helena/command-center`. The tenant Core uses its existing guard, active license and effective `smart-ai` membership before validating the current owner session. Query, body and browser-selected company identifiers are excluded. The response is non-cacheable, is decoded strictly and must match the company bound to the current UI session. The Admin clears the view on access refresh, expiration, sign-out or offline events and discards stale responses.

The route defaults to disabled in the disposable Core and proxy. The tenant test harness opts in using `SYNMERON_HELENA_COMMAND_PILOT=1` with `CORE_LAB=1` and tenant mode. The opt-in is required at both layers. Turning it off and restarting the disposable containers is the rollback. No migrations, production application settings, added libraries, or external data sources are involved.

## Acceptance

The general GitHub Quality Gate runs the real Core tenant fixtures and the Admin browser suites. Verify expired and revoked sessions, staff rejection, two-company token and response scoping, rejection of writes, removal of module access, sign-out clearing and the existing Admin regressions. Approval of this pilot does not complete pending 11F scenario evidence or promote a branch.
