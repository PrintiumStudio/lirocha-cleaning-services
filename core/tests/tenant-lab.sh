#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root/core"
[[ "$#" = 1 && "$1" =~ ^lirocha-admin-lab-[a-f0-9]{12}$ ]]
baseline="$1"
[[ "$CORE_IMAGE" =~ ^lirocha-admin-lab:[a-f0-9]{12}$ ]]
umask 077
work="$(mktemp -d)"
export CONTROL_PROJECT="synmeron-control-$(openssl rand -hex 6)"
export PLATFORM_SECRET_DIR="$work/platform"
a_project="$CONTROL_PROJECT-a"; b_project="$CONTROL_PROJECT-b"
a_id=""; b_id=""; a_role=""; b_role=""
mkdir -m 0700 "$PLATFORM_SECRET_DIR" "$work/a" "$work/b"
for role in platform_admin platform_runtime platform_backup; do openssl rand -hex 32 > "$PLATFORM_SECRET_DIR/$role"; chmod 0444 "$PLATFORM_SECRET_DIR/$role"; done
for t in a b; do for role in admin migrator runtime backup tenant_guard; do openssl rand -hex 32 > "$work/$t/$role"; chmod 0444 "$work/$t/$role"; done; done
export LR_PLATFORM_PW="$(openssl rand -hex 24)" LR_PLATFORM_AUDITOR_PW="$(openssl rand -hex 24)" LR_TENANT_B_PW="$(openssl rand -hex 24)"
pc(){ docker compose -p "$CONTROL_PROJECT" -f "$root/core/platform-lab/compose.control.yaml" "$@"; }
ta(){ TENANT_ID="$a_id" TENANT_GUARD_ROLE="$a_role" TENANT_SECRET_DIR="$work/a" TENANT_GUARD_NETWORK="${CONTROL_PROJECT}_guard_a" docker compose -p "$a_project" -f "$root/core/platform-lab/compose.tenant.yaml" "$@"; }
tb(){ TENANT_ID="$b_id" TENANT_GUARD_ROLE="$b_role" TENANT_SECRET_DIR="$work/b" TENANT_GUARD_NETWORK="${CONTROL_PROJECT}_guard_b" docker compose -p "$b_project" -f "$root/core/platform-lab/compose.tenant.yaml" "$@"; }
src(){ docker compose -p "$baseline" -f "$root/core/compose.yaml" -f "$root/admin-lab/compose.yaml" "$@"; }
cleanup(){ if [[ -n "$a_id" && -n "$a_role" ]]; then ta down -v --remove-orphans >/dev/null 2>&1 || true; fi; if [[ -n "$b_id" && -n "$b_role" ]]; then tb down -v --remove-orphans >/dev/null 2>&1 || true; fi; pc down -v --remove-orphans >/dev/null 2>&1 || true; rm -rf "$work"; }
trap cleanup EXIT
node --check "$root/admin-lab/public/platform.js"
node --check "$root/admin-lab/public/tenant-brand.js"
node --check "$root/core/tests/tenant-isolation.mjs"
wait_url(){ local url="$1"; for i in {1..40}; do if curl -fsS --max-time 2 "$url/" >/dev/null; then break; fi; sleep 1; done; curl -fsS "$url/" >/dev/null; }
port_url(){ local binding; binding="$("$1" port "$2" 8080)"; [[ "$binding" =~ ^127\.0\.0\.1:[0-9]{1,5}$ ]]; printf 'http://%s' "$binding"; }
# Preserve the original browser lab database as a read-only migration source.
# Stop its disposable API/gateway/routing to freeze writes and free runner resources.
src stop api admin routing routing-fixture
pc config --quiet
pc up -d --wait control-db
pc up -d platform-cli
pc exec -T -u 0 platform-cli sh -c 'chown 10001:10001 /lab-backups && chmod 0700 /lab-backups'
pc exec -T platform-cli php bin/platform-bootstrap.php initialize
printf '%s\n' "$LR_PLATFORM_PW" | pc exec -T platform-cli php bin/platform-bootstrap.php user platform@example.invalid admin
printf '%s\n' "$LR_PLATFORM_AUDITOR_PW" | pc exec -T platform-cli php bin/platform-bootstrap.php user auditor@example.invalid auditor
printf '%s\n%s\n' "$LR_PLATFORM_PW" "$LR_PLATFORM_AUDITOR_PW" | pc exec -T platform-cli php tests/platform-control.php
pc up -d platform-api platform-gateway
export LR_PLATFORM_URL="$(port_url pc platform-gateway)"
wait_url "$LR_PLATFORM_URL"
node tests/tenant-isolation.mjs setup > "$work/organizations.json"
a_id="$(node -e 'console.log(require(process.argv[1]).A.organization_id)' "$work/organizations.json")"
b_id="$(node -e 'console.log(require(process.argv[1]).B.organization_id)' "$work/organizations.json")"
export LR_TENANT_A_ID="$a_id" LR_TENANT_B_ID="$b_id"
export LR_TENANT_A_LICENSE="$(node -e 'console.log(require(process.argv[1]).A.license_id)' "$work/organizations.json")"
export LR_TENANT_B_LICENSE="$(node -e 'console.log(require(process.argv[1]).B.license_id)' "$work/organizations.json")"
a_role="$(pc exec -T platform-cli php bin/platform-bootstrap.php register "$a_id" < "$work/a/tenant_guard")"
b_role="$(pc exec -T platform-cli php bin/platform-bootstrap.php register "$b_id" < "$work/b/tenant_guard")"
[[ "$a_role" =~ ^tenant_guard_[a-f0-9]{32}$ && "$b_role" =~ ^tenant_guard_[a-f0-9]{32}$ && "$a_role" != "$b_role" ]]
for t in ta tb; do "$t" config --quiet; "$t" up -d --wait db; "$t" up -d tenant-cli; "$t" exec -T -u 0 tenant-cli sh -c 'chown 10001:10001 /lab-backups && chmod 0700 /lab-backups'; done
# A is an ACL-preserving copy of the populated 10N synthetic browser lab. The
# source remains intact. Initialize only roles/empty schema in the destination.
ta exec -T tenant-cli php -r 'require "src/Database.php"; LiRocha\Core\Database::initialize();'
ta exec -T db psql -v ON_ERROR_STOP=1 -U core_admin -d core_lab -c 'DROP SCHEMA core' >/dev/null
src exec -T db pg_dump -U core_admin -d core_lab --schema=core --format=custom > "$work/legacy.dump"
test -s "$work/legacy.dump"
ta exec -T db pg_restore -U core_admin -d core_lab --exit-on-error < "$work/legacy.dump"
digest(){ local command="$1" table="$2"; "$command" exec -T db psql -v ON_ERROR_STOP=1 -Atq -U core_admin -d core_lab -c "SELECT md5(coalesce(string_agg(payload::text,',' ORDER BY payload::text),'')) FROM (SELECT to_jsonb(x) payload FROM core.$table x) z"; }
for table in clients leads estimates jobs schedules home_properties home_revisions finance_entries enterprise_tickets smart_ai_runs schema_migrations; do [[ "$(digest src "$table")" = "$(digest ta "$table")" ]]; done
echo 'PASS populated 10N migration copy, business digests and ACL-preserving archive'
# B is independently initialized from unchanged exact 18 migrations.
tb exec -T tenant-cli php bin/migrate.php --initialize-lab
printf '%s\n' "$LR_TENANT_B_PW" | tb exec -T tenant-cli php bin/bootstrap-user.php owner@example.invalid owner >/dev/null
tb exec -T tenant-cli php -r 'require "src/Database.php";$p=LiRocha\Core\Database::connect("migrator");$raw=file_get_contents("estimator-config.json");$q=$p->prepare("INSERT INTO core.pricing_versions(version,config_json,checksum,status,published_at) VALUES (1,?,?,?,now())");$q->execute([$raw,hash("sha256",$raw),"published"]);$p->exec("INSERT INTO core.us_localities(key,state,name,kind,vintage) VALUES (\x27lab-manual\x27,\x27NH\x27,\x27Manchester\x27,\x27manual\x27,\x27manual\x27); INSERT INTO core.service_area(owner_id,base_state,base_key,base_lat,base_lon,states,included,excluded,mode,max_miles,max_minutes) VALUES (1,\x27NH\x27,\x27lab-manual\x27,43,-71,\x27[\"NH\"]\x27,\x27[]\x27,\x27[]\x27,\x27air\x27,40,60)");'
a_owner="$(ta exec -T db psql -v ON_ERROR_STOP=1 -Atq -U core_admin -d core_lab -c "SELECT id FROM core.users WHERE email='owner@example.invalid'")"
b_owner="$(tb exec -T db psql -v ON_ERROR_STOP=1 -Atq -U core_admin -d core_lab -c "SELECT id FROM core.users WHERE email='owner@example.invalid'")"
[[ "$a_owner" =~ ^[0-9]+$ && "$b_owner" = 1 ]]
ta exec -T tenant-cli php bin/tenant-provision.php "$a_id" "$a_owner" migrated-copy > "$work/attestation-a.json"
tb exec -T tenant-cli php bin/tenant-provision.php "$b_id" "$b_owner" fresh > "$work/attestation-b.json"
pc exec -T platform-cli php bin/platform-bootstrap.php ready "$a_id" < "$work/attestation-a.json"
pc exec -T platform-cli php bin/platform-bootstrap.php ready "$b_id" < "$work/attestation-b.json"
for table in clients leads estimates jobs schedules home_properties home_revisions finance_entries enterprise_tickets smart_ai_runs schema_migrations; do [[ "$(digest src "$table")" = "$(digest ta "$table")" ]]; done
# Guard can read only its scoped function; no arbitrary organization argument or
# direct access to control-plane metadata, no platform API/other tenant route.
for t in ta tb; do
 "$t" exec -T tenant-cli php -r 'require "src/TenantGuard.php";$p=LiRocha\Core\PlatformDatabase::connect("tenant_guard");$v=json_decode($p->query("SELECT platform.tenant_context()")->fetchColumn(),true);if($v["organization_id"]!==getenv("SYNMERON_ORGANIZATION_ID"))exit(1);foreach(["SELECT * FROM platform.organizations","SELECT * FROM platform.platform_users","SELECT platform.context_for(NULL::uuid)","SELECT * FROM platform.tenant_guard_roles"] as $sql){try{$p->query($sql);exit(2);}catch(PDOException $e){if($e->getCode()!=="42501")exit(3);}}echo "PASS guard-only scoped SQL\n";'
 "$t" exec -T tenant-cli php -r 'require "src/Database.php";require "src/TenantGuard.php";$p=LiRocha\Core\Database::connect();putenv("SYNMERON_MODE=legacy");try{(new LiRocha\Core\TenantGuard($p))->configured();exit(1);}catch(LiRocha\Core\PlatformFault $e){if($e->status!==503)exit(2);}echo "PASS installed binding denies legacy bypass\n";'
 "$t" up -d api admin routing
done
export LR_TENANT_A_URL="$(port_url ta admin)" LR_TENANT_B_URL="$(port_url tb admin)"
wait_url "$LR_TENANT_A_URL"; wait_url "$LR_TENANT_B_URL"
# Pending organizations fail closed before activation.
for url in "$LR_TENANT_A_URL" "$LR_TENANT_B_URL"; do test "$(curl -s -o /dev/null -w '%{http_code}' "$url/api/v1/leads")" = 401; curl -fsS "$url/api/v1/tenant/context" | node -e 'let s="";process.stdin.on("data",c=>s+=c).on("end",()=>{if(JSON.parse(s).active!==false)process.exit(1)})'; done
node tests/tenant-isolation.mjs activate
# Fixture job and team records used by real tracking issue endpoints (synthetic only).
seed_tracking(){ "$1" exec -T tenant-cli php -r 'require "src/Database.php";$p=LiRocha\Core\Database::connect("migrator");$c=(int)$p->query("INSERT INTO core.clients(name) VALUES (\x27Synthetic tracking tenant\x27) RETURNING id")->fetchColumn();$t=(int)$p->query("INSERT INTO core.team_members(display_name,work_role) VALUES (\x27Synthetic tracking crew\x27,\x27Contractor\x27) RETURNING id")->fetchColumn();$j=(int)$p->query("INSERT INTO core.jobs(client_id,status) VALUES ($c,\x27scheduled\x27) RETURNING id")->fetchColumn();$p->exec("INSERT INTO core.schedules(job_id,starts_at,ends_at,timezone) VALUES ($j,now()-interval \x2710 minutes\x27,now()+interval \x272 hours\x27,\x27America/New_York\x27); INSERT INTO core.job_assignments(job_id,team_id) VALUES ($j,$t)");echo $j;'; }
export LR_TENANT_A_JOB="$(seed_tracking ta)" LR_TENANT_B_JOB="$(seed_tracking tb)"
node tests/tenant-isolation.mjs test
# All three origins must be distinct; no database/API/routing host bindings.
for t in ta tb; do for svc in db api routing; do test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$("$t" ps -q "$svc")")" = 0; done; done
for svc in control-db platform-api platform-cli; do test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(pc ps -q "$svc")")" = 0; done
for net in "${CONTROL_PROJECT}_guard_a" "${CONTROL_PROJECT}_guard_b" "${a_project}_tenant_private" "${b_project}_tenant_private"; do test "$(docker network inspect --format '{{.Internal}}' "$net")" = true; done
# Verify direct Core HTTP cannot bypass license guard, including missing auth.
for t in ta tb; do "$t" exec -T tenant-cli php -r '$ctx=stream_context_create(["http"=>["ignore_errors"=>true,"timeout"=>5]]);$r=file_get_contents("http://api:8080/v1/leads",false,$ctx);if(!preg_match("/ 401 /",$http_response_header[0]??""))exit(1);echo "PASS direct Core still authenticates\n";'; done
pc stop control-db
node tests/tenant-isolation.mjs unavailable
pc up -d --wait control-db
# Browser checks use real isolated gateways and no simulated transport.
cd "$root/frontend-v3"
npx playwright test --config=tests/admin-lab/playwright.tenant.config.ts --reporter=line
# Mandatory 11B workspace validation on the same isolated real tenants.
# The existing Core and proxy services are disposable and opt in here only.
export SYNMERON_HELENA_COMMAND_PILOT=1
for t in ta tb; do "$t" up -d api admin; done
export LR_TENANT_A_URL="$(port_url ta admin)" LR_TENANT_B_URL="$(port_url tb admin)"
wait_url "$LR_TENANT_A_URL"; wait_url "$LR_TENANT_B_URL"
ta exec -T tenant-cli php <<'PHP'
<?php
require 'src/Database.php';
$p = LiRocha\Core\Database::connect('migrator');
$token = bin2hex(random_bytes(32));
$id = $p->query("SELECT id FROM core.users WHERE email='owner@example.invalid'")->fetchColumn();
$insert = $p->prepare("INSERT INTO core.auth_sessions(user_id,token_hash,expires_at) VALUES (?,?,now()-interval '1 second') RETURNING id");
$insert->execute([$id,hash('sha256',$token)]);
$sid = $insert->fetchColumn();
try {
    $ctx = stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>5,'header'=>'Authorization: Bearer '.$token]]);
    file_get_contents('http://api:8080/v1/admin/helena/command-center', false, $ctx);
    if (!preg_match('/ 401 /', $http_response_header[0] ?? '')) {
        throw new RuntimeException('Expired pilot session was not rejected');
    }
    echo "HELENA expired Core session: PASS\n";
} finally {
    $p->prepare('DELETE FROM core.auth_sessions WHERE id=?')->execute([$sid]);
}
PHP
node experience/lab/run.mjs
cd "$root/core"
# Back up each company separately, test wrong-tenant archive rejection and
# restore each into quarantine while the other database stays untouched.
ta exec -T tenant-cli php bin/tenant-recovery.php backup a
tb exec -T tenant-cli php bin/tenant-recovery.php backup b
pc exec -T platform-cli php bin/tenant-recovery.php backup platform
a_cli="$(ta ps -q tenant-cli)"; b_cli="$(tb ps -q tenant-cli)"
docker cp "$a_cli:/lab-backups/a.dump" "$work/cross.dump"
docker cp "$a_cli:/lab-backups/a.json" "$work/cross.json"
docker cp "$work/cross.dump" "$b_cli:/lab-backups/cross.dump"
docker cp "$work/cross.json" "$b_cli:/lab-backups/cross.json"
tb exec -T -u 0 tenant-cli sh -c 'chown 10001:10001 /lab-backups/cross.dump /lab-backups/cross.json && chmod 0600 /lab-backups/cross.dump /lab-backups/cross.json'
if tb exec -T tenant-cli php bin/tenant-recovery.php restore-check cross; then echo 'Cross tenant restore was accepted' >&2; exit 1; fi
b_before="$(digest tb leads)"; ta exec -T tenant-cli php bin/tenant-recovery.php restore-check a; ta exec -T tenant-cli php tests/tenant-recovery.php; [[ "$(digest tb leads)" = "$b_before" ]]
a_before="$(digest ta leads)"; tb exec -T tenant-cli php bin/tenant-recovery.php restore-check b; tb exec -T tenant-cli php tests/tenant-recovery.php; [[ "$(digest ta leads)" = "$a_before" ]]
pc exec -T platform-cli php bin/tenant-recovery.php restore-check platform
pc exec -T platform-cli php tests/tenant-recovery.php
echo 'PASS two independent tenant restores and separate control-plane restore'
echo 'SYNMERON Multi-Tenant & Licensing lab: PASS'
