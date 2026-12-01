#!/usr/bin/env bash
set -euo pipefail
if [[ "${1:-}" == --inside ]]; then
  # Synthetic credentials only; never print token or response body.
  umask 077
  tmp="$(mktemp -d)"
  trap 'rm -rf "$tmp"' EXIT
  for i in {1..30}; do if curl -fsS --max-time 2 http://api:8080/health >/dev/null; then break; fi; sleep 1; done
  curl -fsS http://api:8080/health >/dev/null
  pw="$(php -r 'echo bin2hex(random_bytes(24));')"
  printf '%s\n' "$pw" | php bin/bootstrap-user.php http-test@example.invalid staff >/dev/null
  printf '%s' "$pw" | php -r 'echo json_encode(["email"=>"http-test@example.invalid","password"=>stream_get_contents(STDIN)]);' > "$tmp/login.json"
  status="$(curl -sS -o "$tmp/response" -w '%{http_code}' -H 'Content-Type: application/json' --data-binary @"$tmp/login.json" http://api:8080/v1/auth/login)"
  test "$status" = 200
  token="$(php -r '$a=json_decode(file_get_contents($argv[1]),true);if(!preg_match("/^[a-f0-9]{64}$/D",$a["token"]??""))exit(1);echo $a["token"];' "$tmp/response")"
  printf 'Authorization: Bearer %s\n' "$token" > "$tmp/auth"
  test "$(curl -sS -o /dev/null -w '%{http_code}' http://api:8080/v1/leads)" = 401
  test "$(curl -sS -o "$tmp/response" -w '%{http_code}' -H @"$tmp/auth" http://api:8080/v1/me)" = 200
  php -r '$a=json_decode(file_get_contents($argv[1]),true);exit(($a["role"]??"")==="staff"?0:1);' "$tmp/response"
  test "$(curl -sS -o /dev/null -w '%{http_code}' -H @"$tmp/auth" -H 'Content-Type: application/json' --data '{"name":"HTTP Synthetic","email":"http-lead@example.invalid","phone":"5550100","city":"Manchester","service":"Residential Cleaning"}' http://api:8080/v1/leads)" = 201
  php tests/estimate.php
  printf '%s' '{"version":1,"rooms":[{"id":1,"type":"bedroom","size":"M","heavy":false,"position":0}],"service":"residential","frequency":"onetime","city":"Manchester"}' > "$tmp/estimate.json"
  test "$(curl -sS -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data-binary @"$tmp/estimate.json" http://api:8080/v1/estimates/calculate)" = 401
  test "$(curl -sS -o "$tmp/response" -w '%{http_code}' -H @"$tmp/auth" -H 'Content-Type: application/json' --data-binary @"$tmp/estimate.json" http://api:8080/v1/estimates/calculate)" = 200
  php -r '$r=json_decode(file_get_contents($argv[1]),true);exit(($r["price"]??null)===120&&($r["time"]??null)==="0h 25m"?0:1);' "$tmp/response"
  php -r '$r=json_decode(file_get_contents($argv[1]),true);$r["estimated_price"]=1;echo json_encode($r);' "$tmp/estimate.json" > "$tmp/tamper.json"
  test "$(curl -sS -o /dev/null -w '%{http_code}' -H @"$tmp/auth" -H 'Content-Type: application/json' --data-binary @"$tmp/tamper.json" http://api:8080/v1/estimates/calculate)" = 400
  echo 'Estimator private HTTP calculation, authorization and tamper rejection: PASS'
  test "$(curl -sS -o /dev/null -w '%{http_code}' -H @"$tmp/auth" -H 'Content-Type: application/json' --data '{}' http://api:8080/v1/auth/logout)" = 200
  test "$(curl -sS -o /dev/null -w '%{http_code}' -H @"$tmp/auth" http://api:8080/v1/me)" = 401
  echo 'Private HTTP smoke: PASS (health, login, anonymous deny, me, create, logout, revoked token)'
  exit 0
fi
# Only a uniquely named disposable Compose project. No host service/ports or real data.
cd "$(dirname "$0")/.."
umask 077
export LAB_SECRET_DIR="$(mktemp -d)"
project="lirocha-core-lab-$(openssl rand -hex 6)"
export CORE_IMAGE="lirocha-core-lab:${project#lirocha-core-lab-}"
pricing_projects=()
cleanup(){
  for isolated in "${pricing_projects[@]}"; do
    docker compose -p "$isolated" -f compose.yaml down -v --remove-orphans >/dev/null 2>&1 || true
  done
  docker compose -p "$project" -f compose.yaml down -v --remove-orphans >/dev/null 2>&1 || true
  docker image rm "$CORE_IMAGE" >/dev/null 2>&1 || true
  rm -rf "$LAB_SECRET_DIR"
}
trap cleanup EXIT
for name in admin migrator runtime backup; do openssl rand -hex 32 > "$LAB_SECRET_DIR/$name"; chmod 0444 "$LAB_SECRET_DIR/$name"; done
# Resolve official images to immutable repository digests BEFORE the build.
# CI output records exact references; independent digest approval remains required for release.
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
export PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ ]]
[[ "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
printf 'Resolved lab images: %s %s\n' "$PG_IMAGE" "$PHP_IMAGE"
dc(){ docker compose -p "$project" -f compose.yaml "$@"; }
dc config --quiet
dc build migrate
dc up -d --wait db
dc run --rm -T migrate
dc up -d api
dc run --rm -T test bash -o pipefail -c 'php -v | head -n1; /usr/lib/postgresql/18/bin/pg_dump --version; find src public bin tests -name "*.php" -print0 | xargs -0 -n1 php -l && php tests/run.php && bash tests/http.sh --inside && php tests/admin-operations.php && php tests/admin-governance.php && php tests/logistics.php && php tests/tracking.php && php tests/service-areas.php'
# Confirm neither service publishes a host port.
for service in db api; do
  container="$(dc ps -q "$service")"
  test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$container")" = 0
done
echo 'Isolated Core lab: PASS'

# Each published fixture gets a fresh database/volume and private Compose
# network. Never disable triggers, edit migrations, reuse production data,
# or delete/replace a published pricing record to set up the next scenario.
for mode in wrong-checksum wrong-json self-consistent-altered canonical; do
  isolated="$project-price-$mode"
  pricing_projects+=("$isolated")
  pc(){ docker compose -p "$isolated" -f compose.yaml "$@"; }
  pc config --quiet
  pc up -d --wait db
  pc run --rm -T migrate
  pc up -d api
  for service in db api; do
    container="$(pc ps -q "$service")"
    test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$container")" = 0
  done
  pc run --rm -T test php tests/pricing-integrity.php "$mode"
  pc down -v --remove-orphans
done
echo 'Published pricing integrity: all four independent disposable scenarios PASS'
