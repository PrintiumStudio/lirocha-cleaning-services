# HAI-11 · Administrative access pilot

Isolated local laboratory based on homologated HAI-10 commit `f2005b9a856d272206812eb9c413c5de9449574e`. A server-supplied synthetic session binds one fixture owner to one tenant. Authorization rejects missing, malformed, future or expired sessions, unassigned owners, other tenants and other roles. Locale selection is the sole input forwarded from the query to rendering. Authorized reads reuse the HAI-10 view and stylesheet. No live authentication, external services, persistence, actions, customer data, or changes to the existing Admin, website or Android apps.

## Local preview

Generate an ephemeral 32-byte hexadecimal token and an issued timestamp. Set `HELENA_HAI11_SESSION_TOKEN` and `HELENA_HAI11_SESSION_ISSUED` (Unix seconds) in the local process environment. Start `php -S 127.0.0.1:8111 -t helena/admin-access-pilot/lab helena/admin-access-pilot/lab/index.php`. Supply the generated value in the `helena_admin_fixture` cookie to view `http://127.0.0.1:8111/?lang=pt-BR`. Use a disposable local profile. The simulated session expires after 15 minutes. Stop the PHP process at the end of the test.

## Validation and rollback

The dedicated gate validates the exact additive scope, PHP syntax, access matrix, HTTP authorization and stylesheet, existing multilingual HAI-10 tests, and HAI-09 integration. Technical approval requires the dedicated and general Quality Gates on the same commit. To roll back, abandon the isolated branch and stop the local preview.

## Approved paths

- `.github/workflows/helena-admin-access-pilot-quality-gate.yml`
- `docs/helena/HAI-11-ADMIN-ACCESS-PILOT.md`
- `helena/admin-access-pilot/lab/index.php`
- `helena/admin-access-pilot/src/AccessPolicy.php`
- `helena/admin-access-pilot/tests/access-policy.php`
- `helena/admin-access-pilot/tests/admin-flow.php`
