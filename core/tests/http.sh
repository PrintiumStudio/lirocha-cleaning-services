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
  docker rm -f "$project-home-dna" >/dev/null 2>&1 || true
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
# Home DNA private HTTP gateway: isolated network, no host ports or credentials.
node --check ../admin-lab/public/home-dna.js
node --check ../admin-lab/public/smart-quote.js
node --check ../admin-lab/public/smart-booking.js
node --check ../admin-lab/public/customer-portal.js
node --check ../admin-lab/public/professional-portal.js
node --check ../admin-lab/public/professional-offline.js
node --check ../admin-lab/public/professional-sw.js
node --check ../admin-lab/public/quality.js
node --check ../admin-lab/public/finance.js
node --check ../admin-lab/public/inventory.js
node --check ../admin-lab/public/academy.js
node --check ../admin-lab/public/automation.js
node --check ../admin-lab/public/airbnb.js
node --check ../admin-lab/public/enterprise.js
node --check ../admin-lab/public/smart-ai.js
# Registry is immutable in the lab image; verify exact source documents before building it.
python3 - <<'PY'
import hashlib,json,pathlib,re
manifest=pathlib.Path('src/skills-v1.json')
raw=manifest.read_bytes()
assert len(raw)<=32768
data=json.loads(raw)
assert set(data)=={'schema','skills'} and data['schema']==1
skills=data['skills']
assert len(skills)==20 and len({s['id'] for s in skills})==20
dev={'saas-architect','github-debugger','quality-gate','database-migration','security-auditor','backup-restore','routing-cache','documentation','sentinel-sync','regression-testing'}
biz={'smart-quote','smart-logistics','smart-booking','home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','customer-experience','business-intelligence'}
assert {s['id'] for s in skills}==dev|biz
root=pathlib.Path('../.github/skills')
assert not root.is_symlink()
assert {str(p.relative_to(root)) for p in root.rglob('*') if p.is_file()}=={s['id']+'/SKILL.md' for s in skills}
for s in skills:
    assert set(s)=={'id','kind','version','description','sha256','handler'}
    path=root/s['id']/'SKILL.md'
    assert not path.is_symlink() and not path.parent.is_symlink()
    body=path.read_bytes()
    assert len(body)<=8192 and hashlib.sha256(body).hexdigest()==s['sha256']
    assert hashlib.sha256(body+b'\n').hexdigest()!=s['sha256'], 'tampered content must not match'
    kind='development' if s['id'] in dev else 'business'
    assert s['kind']==kind and s['version']=='1.0.0' and s['handler']==(None if kind=='development' else s['id'])
    expected=['---','name: '+s['id'],'description: '+s['description'],'metadata:','  version: "1.0.0"','  kind: '+kind,'---']
    assert body.decode('utf-8').splitlines()[:7]==expected
print('PASS: exact 20 skill documents, metadata, SHA256 and tampered-content rejection')
PY
docker run -d --name "$project-home-dna" --network "${project}_core_private" --read-only --tmpfs /tmp --cap-drop ALL --security-opt no-new-privileges -e CORE_LAB=1 -v "$(cd ../admin-lab/public && pwd):/admin:ro" "$CORE_IMAGE" php -S 0.0.0.0:8080 -t /admin /admin/router.php >/dev/null
test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$project-home-dna")" = 0
test "$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/admin"}}{{.RW}}{{end}}{{end}}' "$project-home-dna")" = false
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/home-dna.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/profit-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/smart-booking.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/customer-portal.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/professional-portal.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/quality-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/finance-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/inventory-supply.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/academy-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/automation-skills.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/airbnb-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/enterprise-intelligence.php
dc run --rm -T -e HOME_DNA_GATEWAY="$project-home-dna" test php tests/smart-ai-orchestration.php
docker rm -f "$project-home-dna" >/dev/null
# Confirm neither service publishes a host port.
for service in db api; do
  container="$(dc ps -q "$service")"
  test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$container")" = 0
done
echo 'Isolated Core lab: PASS'
# Import official public Census files into this disposable DB only, after synthetic tests.
# No customer data or query sent to Census. SHA recorded for review, not an independent signature.
catalog_dir="$(mktemp -d)"
trap 'rm -rf "$catalog_dir"; cleanup' EXIT
for kind in place cousubs; do
  curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' --max-time 90 --max-filesize 10000000 "https://www2.census.gov/geo/docs/maps-data/data/gazetteer/2026_Gazetteer/2026_Gaz_${kind}_national.zip" -o "$catalog_dir/$kind.zip"
  python3 - "$catalog_dir/$kind.zip" "$catalog_dir/$kind.tsv" <<'PY'
import sys, zipfile, pathlib
with zipfile.ZipFile(sys.argv[1]) as z:
    files=[i for i in z.infolist() if not i.is_dir() and i.filename.lower().endswith('.txt')]
    assert len(files)==1 and files[0].file_size<40000000
    pathlib.Path(sys.argv[2]).write_bytes(z.read(files[0]))
PY
  chmod 0444 "$catalog_dir/$kind.tsv"
done
chmod 0755 "$catalog_dir"
place_sha="$(sha256sum "$catalog_dir/place.tsv" | cut -d' ' -f1)"
cousub_sha="$(sha256sum "$catalog_dir/cousubs.tsv" | cut -d' ' -f1)"
printf 'Census 2026 TSV SHA256: %s %s\n' "$place_sha" "$cousub_sha"
dc run --rm -T -v "$catalog_dir:/catalog:ro" test php bin/import-us-localities.php /catalog/place.tsv "$place_sha" /catalog/cousubs.tsv "$cousub_sha"
dc run --rm -T test php -r 'require "src/Database.php";$p=LiRocha\Core\Database::connect();if((int)$p->query("SELECT count(*) FROM core.us_states")->fetchColumn()!==51)exit(1);if((int)$p->query("SELECT count(*) FROM core.us_localities WHERE vintage=\x272026\x27")->fetchColumn()<20000)exit(1);echo "National catalogue count validated\n";'
rm -rf "$catalog_dir"
trap cleanup EXIT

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
