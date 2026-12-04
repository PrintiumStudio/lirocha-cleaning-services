#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../../.." && pwd)"
cd "$root"
umask 077
export SALES_SECRET_DIR="$(mktemp -d)"
project="helena-sales-$(openssl rand -hex 6)"
export SALES_IMAGE="helena-sales:${project#helena-sales-}"
dc(){ docker compose -p "$project" -f helena/sales/lab/compose.yml "$@"; }
cleanup(){ dc down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "$SALES_IMAGE" >/dev/null 2>&1 || true; rm -rf "$SALES_SECRET_DIR"; }
trap cleanup EXIT
for s in control_admin control_a control_b a_admin a_runtime a_reader a_curator a_memory b_admin b_runtime b_reader b_curator b_memory a_research b_research a_chemical b_chemical a_cleaning b_cleaning a_conversation b_conversation a_sales b_sales; do openssl rand -hex 32 > "$SALES_SECRET_DIR/$s"; chmod 0444 "$SALES_SECRET_DIR/$s"; done
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ && "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
docker build --build-context estimate_config=frontend-v3/src/estimator --build-context estimate_vectors=frontend-v3/tests --build-arg PHP_IMAGE="$PHP_IMAGE" -t "$SALES_IMAGE" core
dc config --quiet
dc up -d --wait control a b
cs(){ dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d helena_control "$@"; }
ts(){ local side="$1"; shift; dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_lab "$@"; }
pw(){ cat "$SALES_SECRET_DIR/$1"; }
{ printf "\\\\set a_password '%s'\n\\\\set b_password '%s'\n" "$(pw control_a)" "$(pw control_b)"; cat helena/orchestration/migrations/001_control.sql; } | cs >/dev/null
[[ "$(cs -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema='orchestration' AND table_type='BASE TABLE'")" == 6 ]]
for side in a b; do
 t=11111111-1111-4111-a111-111111111111; [[ "$side" == a ]] || t=22222222-2222-4222-a222-222222222222
 { printf "\\\\set runtime_password '%s'\n" "$(pw "${side}_runtime")"; cat helena/migrations/001_helena_foundation.sql; } | ts "$side" -v tenant_id="$t" >/dev/null
 { printf "\\\\set reader_password '%s'\n\\\\set curator_password '%s'\n" "$(pw "${side}_reader")" "$(pw "${side}_curator")"; cat helena/knowledge/migrations/001_knowledge.sql; } | ts "$side" >/dev/null
 { printf "\\\\set memory_password '%s'\n" "$(pw "${side}_memory")"; cat helena/orchestration/migrations/002_tenant_memory.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory') AND table_type='BASE TABLE'")" == 19 ]]
 { printf "\\\\set research_password '%s'\n" "$(pw "${side}_research")"; cat helena/research/migrations/001_research.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research') AND table_type='BASE TABLE'")" == 26 ]]
 { printf "\\\\set chemical_password '%s'\n" "$(pw "${side}_chemical")"; cat helena/chemical/migrations/001_chemical.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research','chemical') AND table_type='BASE TABLE'")" == 36 ]]
 { printf "\\\\set cleaning_password '%s'\n" "$(pw "${side}_cleaning")"; cat helena/cleaning/migrations/001_cleaning_skills.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research','chemical','cleaning') AND table_type='BASE TABLE'")" == 46 ]]
 { printf "\\\\set conversation_password '%s'\n" "$(pw "${side}_conversation")"; cat helena/conversation/migrations/001_conversation.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research','chemical','cleaning','conversation') AND table_type='BASE TABLE'")" == 56 ]]
 { printf "\\\\set sales_password '%s'\n" "$(pw "${side}_sales")"; cat helena/sales/migrations/001_sales.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research','chemical','cleaning','conversation','sales') AND table_type='BASE TABLE'")" == 68 ]]
 dc run --rm -T "test-$side" php tests/security-recovery.php paused
 ts "$side" -c 'UPDATE helena.helena_settings SET enabled=true,kill_switch=false,revision=2' >/dev/null
done
for n in control a b; do [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -q "$n")")" == 0 ]]; done
for n in control_a control_b tenant_a tenant_b; do [[ "$(docker network inspect --format '{{.Internal}}' "${project}_$n")" == true ]]; done
dc run --rm -T test-a sh -ec 'find src tests -name "*.php" -exec php -l {} \;'
for side in a b; do
 for t in intake-qualification quote-profit proposal-review followup-consent conversion-metrics integration security-recovery adversarial; do dc run --rm -T "test-$side" php "tests/$t.php"; done
done
id=55555555-5555-4555-a555-555555555555
rid=55555555-5555-4555-a555-555555555556
dc run --rm -T test-a php tests/security-recovery.php race "$id" "$rid" &
first=$!
dc run --rm -T test-a php tests/security-recovery.php race "$id" "$rid" &
second=$!
wait "$first";wait "$second"
dc run --rm -T test-a php tests/security-recovery.php race-check "$id" "$rid"
dc run --rm -T test-b php tests/security-recovery.php peer-absent "$id"
ts a -c "UPDATE sales.sales_opportunities SET created_at=date_trunc('second',statement_timestamp())-interval '31 days',expires_at=date_trunc('second',statement_timestamp())-interval '1 day' WHERE id='$id'" >/dev/null
dc run --rm -T test-a php tests/security-recovery.php expired "$id"
# Separate actor for the recovery fixture keeps original per-minute quotas intact.
id=66666666-6666-4666-a666-666666666666
pid="$(dc run --rm -T test-b php tests/security-recovery.php prepare "$id" | tail -n1)"
[[ "$pid" =~ ^[a-f0-9-]{36}$ ]]
ts b -c "UPDATE sales.sales_proposals SET created_at=date_trunc('second',statement_timestamp())-interval '25 hours',expires_at=date_trunc('second',statement_timestamp())-interval '1 hour' WHERE id='$pid'" >/dev/null
dc run --rm -T test-b php tests/security-recovery.php expire-proposal "$id" "$pid"
for side in a b; do ts "$side" -c 'UPDATE helena.helena_settings SET kill_switch=true,revision=3' >/dev/null; done
dc run --rm -T test-a php tests/security-recovery.php paused
dc run --rm -T test-b php tests/security-recovery.php paused "$id"
digest(){ local service="$1" db="$2"; for tab in sales_opportunities sales_needs sales_qualification sales_estimates sales_proposals sales_reviews sales_followups sales_consents sales_events sales_outcomes sales_routes sales_audit; do dc exec -T "$service" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d "$db" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY row_to_json(t)::text),'')) FROM sales.$tab t"; done; }
for side in a b; do
 peer=a; [[ "$side" == a ]] && peer=b
 orig="$(digest "$side" helena_lab)"; before="$(digest "$peer" helena_lab)"
 dc exec -T "$side" pg_dump -U helena_admin --no-owner -Fc helena_lab > "$SALES_SECRET_DIR/$side.dump"
 dc exec -T "$side" createdb -U helena_admin quarantine
 dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d quarantine -c 'REVOKE ALL ON DATABASE quarantine FROM PUBLIC' >/dev/null
 dc exec -T "$side" pg_restore -U helena_admin --exit-on-error --no-owner -d quarantine < "$SALES_SECRET_DIR/$side.dump"
 [[ "$(digest "$side" quarantine)" == "$orig" && "$(digest "$peer" helena_lab)" == "$before" ]]
 [[ "$(ts "$side" -Atc "SELECT has_database_privilege('sales_runtime','quarantine','CONNECT')")" == f ]]
done
echo 'Twelve sales tables, 68 private per tenant, unchanged six central, independent recovery and quarantine ACL: PASS'
