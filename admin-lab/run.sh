#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root/core"
umask 077
export LAB_SECRET_DIR="$(mktemp -d)"
export LR_MAP_DIR="$(mktemp -d)"
export LR_LOCAL_MAP=0
export LR_ROUTING_DIR="$(mktemp -d)"
export LR_ROAD_ROUTING=1
export LR_OSRM_IMAGE="ghcr.io/project-osrm/osrm-backend@sha256:5116c66d814485be70bc7b239be890e4d36f62b1025a2f1c8139c20fa2697309"
project="lirocha-admin-lab-$(openssl rand -hex 6)"
export CORE_IMAGE="lirocha-admin-lab:$(openssl rand -hex 6)"
dc(){ docker compose -p "$project" -f compose.yaml -f ../admin-lab/compose.yaml "$@"; }
cleanup(){ dc down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "$CORE_IMAGE" >/dev/null 2>&1 || true; rm -rf "$LAB_SECRET_DIR" "$LR_MAP_DIR" "$LR_ROUTING_DIR"; }
trap cleanup EXIT
# Download only the public regional archives; no GPS, account or address inputs.
python3 "$root/admin-lab/bin/build-road-tiles.py" "$LR_MAP_DIR"
chmod -R a+rX "$LR_MAP_DIR"
# The bind root must be traversable by the isolated PHP container.
chmod a+rx "$LR_MAP_DIR"
bash "$root/admin-lab/bin/build-routing.sh" "$LR_ROUTING_DIR"
for name in admin migrator runtime backup; do openssl rand -hex 32 > "$LAB_SECRET_DIR/$name"; chmod 0444 "$LAB_SECRET_DIR/$name"; done
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
export PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ ]]
[[ "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
printf 'Resolved admin lab images: %s %s\n' "$PG_IMAGE" "$PHP_IMAGE"
dc config --quiet
dc build migrate
dc up -d --wait db
dc run --rm -T migrate
dc up -d api admin routing routing-fixture
# Real engine, fixture directionality, failure cases and no mock fallback.
dc run --rm -T test php tests/routing.php
dc run --rm -T test php tests/eta.php
# Engine loss must fail closed, then restore only the disposable service.
dc stop routing
dc run --rm -T test php tests/routing.php --unavailable
dc run --rm -T test php tests/eta.php --unavailable
dc up -d routing
dc run --rm -T test php tests/routing.php --ready
dc stop routing-fixture
for service in routing routing-fixture; do
 test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -aq "$service")")" = 0
 test "$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/data"}}{{.RW}}{{end}}{{end}}' "$(dc ps -aq "$service")")" = false
done
 test "$(docker network inspect --format '{{.Internal}}' "${project}_routing_private")" = true
for role in owner staff viewer; do
  pw="$(openssl rand -hex 24)"
  printf '%s\n' "$pw" | dc run --rm -T test php bin/bootstrap-user.php "$role@example.invalid" "$role" >/dev/null
  case "$role" in owner) export LR_OWNER_PW="$pw";; staff) export LR_STAFF_PW="$pw";; viewer) export LR_VIEWER_PW="$pw";; esac
done
# Publish exactly the canonical pricing version into the synthetic lab.
dc run --rm -T test php -r 'require "src/Database.php"; $p=LiRocha\Core\Database::connect("migrator");$raw=file_get_contents("estimator-config.json");$q=$p->prepare("INSERT INTO core.pricing_versions(version,config_json,checksum,status,published_at) VALUES (1,?,?,?,now()) RETURNING id");$q->execute([$raw,hash("sha256",$raw),"published"]);if((int)$q->fetchColumn()!==1)exit(1);'
# The migration grants only the explicitly reviewed lab operations.
dc run --rm -T test php -r 'require "src/Database.php"; $p=LiRocha\Core\Database::connect();if($p->query("SELECT has_table_privilege(current_user, '\''core.clients'\'', '\''DELETE'\'')")->fetchColumn()!==false)exit(1);if($p->query("SELECT has_column_privilege(current_user, '\''core.audit_events'\'', '\''safe_metadata'\'', '\''SELECT'\'')")->fetchColumn()!==false)exit(1);'
# Governance privileges are deliberately narrow and lab-only.
dc run --rm -T test php -r 'require "src/Database.php"; $p=LiRocha\Core\Database::connect();foreach(["billing_drafts","team_members","job_assignments","content_drafts","consent_events","notification_drafts"] as $t){$q=$p->prepare("SELECT has_table_privilege(current_user, ?, ?)");$q->execute(["core.".$t,"DELETE"]);if($q->fetchColumn()!==false)exit(1);}'
for service in db api; do
  test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -q "$service")")" = 0
done
test "$(docker inspect --format '{{len .Mounts}}' "$(dc ps -q admin)")" = 2 || docker inspect --format '{{range .Mounts}}{{println .Destination .RW}}{{end}}' "$(dc ps -q admin)"
test "$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/admin"}}{{.RW}}{{end}}{{end}}' "$(dc ps -q admin)")" = false
 test "$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/maps"}}{{.RW}}{{end}}{{end}}' "$(dc ps -q admin)")" = false
binding="$(dc port admin 8080)"
[[ "$binding" =~ ^127\.0\.0\.1:[0-9]{1,5}$ ]]
export LR_ADMIN_URL="http://$binding"
for i in {1..40}; do if curl -fsS --max-time 2 "$LR_ADMIN_URL/" >/dev/null; then break; fi; sleep 1; done
curl -fsS "$LR_ADMIN_URL/" >/dev/null
# Both SaaS pages must be accessible in the same disposable gateway.
curl -fsS "$LR_ADMIN_URL/tracking" >/dev/null
curl -fsS "$LR_ADMIN_URL/tracking.css" >/dev/null
curl -fsS "$LR_ADMIN_URL/service-areas" >/dev/null
# Verify the disabled flag rejects an actual existing road tile before enabling.
sample="$(python3 -c 'import math; z=2**14; print(f"14/{int((-71.4548+180)/360*z)}/{int((1-math.asinh(math.tan(math.radians(42.9956)))/math.pi)/2*z)}.png")')"
test -s "$LR_MAP_DIR/tiles/$sample"
test "$(curl -s -o /dev/null -w '%{http_code}' "$LR_ADMIN_URL/tracking-map/$sample")" = 404
export LR_LOCAL_MAP=1
dc up -d --no-deps --force-recreate admin
binding="$(dc port admin 8080)"
[[ "$binding" =~ ^127\.0\.0\.1:[0-9]{1,5}$ ]]
export LR_ADMIN_URL="http://$binding"
for i in {1..40}; do if curl -fsS --max-time 2 "$LR_ADMIN_URL/" >/dev/null; then break; fi; sleep 1; done
curl -fsS "$LR_ADMIN_URL/tracking-map/$sample" | cmp "$LR_MAP_DIR/tiles/$sample" -
test "$(curl -s -o /dev/null -w '%{http_code}' "$LR_ADMIN_URL/tracking-map/14/1/1.png")" = 404
test "$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/maps"}}{{.RW}}{{end}}{{end}}' "$(dc ps -q admin)")" = false
echo 'Smart Maps disabled/enabled real tile and read-only mount: PASS'
dc exec -T admin php -l /admin/router.php
dc exec -T api php -l /app/src/RoadRouting.php
dc exec -T api php -l /app/src/SmartETA.php
cd "$root/frontend-v3"
node --check ../admin-lab/public/app.js
node --check ../admin-lab/public/service-areas.js
node --check ../admin-lab/public/tracking.js
npx playwright test --config=tests/admin-lab/playwright.config.ts --reporter=line
echo 'Private admin lab: PASS (Core remains unexposed)'

# Mandatory multi-tenant gate after all original browser scenarios; no production services.
cd "$root/core"
bash "$root/core/tests/tenant-lab.sh" "$project"
