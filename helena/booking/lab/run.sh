#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../../.." && pwd)"
cd "$root"
umask 077
export BOOKING_SECRET_DIR="$(mktemp -d)"
project="helena-booking-$(openssl rand -hex 6)"
export BOOKING_IMAGE="helena-booking:${project#helena-booking-}"
dc(){ docker compose -p "$project" -f helena/booking/lab/compose.yml "$@"; }
cleanup(){ dc down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "$BOOKING_IMAGE" >/dev/null 2>&1 || true; rm -rf "$BOOKING_SECRET_DIR"; }
trap cleanup EXIT
for s in control_admin control_a control_b a_admin a_runtime a_reader a_curator a_memory b_admin b_runtime b_reader b_curator b_memory a_research b_research a_chemical b_chemical a_cleaning b_cleaning a_conversation b_conversation a_sales b_sales a_booking b_booking; do openssl rand -hex 32 > "$BOOKING_SECRET_DIR/$s"; chmod 0444 "$BOOKING_SECRET_DIR/$s"; done
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ && "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
docker build --build-context estimate_config=frontend-v3/src/estimator --build-context estimate_vectors=frontend-v3/tests --build-arg PHP_IMAGE="$PHP_IMAGE" -t "$BOOKING_IMAGE" core
dc config --quiet
dc up -d --wait control a b
cs(){ dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d helena_control "$@"; }
ts(){ local side="$1"; shift; dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_lab "$@"; }
pw(){ cat "$BOOKING_SECRET_DIR/$1"; }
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
 { printf "\\\\set booking_password '%s'\n" "$(pw "${side}_booking")"; cat helena/booking/migrations/001_booking.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory','research','chemical','cleaning','conversation','sales','booking') AND table_type='BASE TABLE'")" == 80 ]]
 dc run --rm -T "test-$side" php tests/security-recovery.php paused
 ts "$side" -c 'UPDATE helena.helena_settings SET enabled=true,kill_switch=false,revision=2' >/dev/null
done
for n in control a b; do [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -q "$n")")" == 0 ]]; done
for n in control_a control_b tenant_a tenant_b; do [[ "$(docker network inspect --format '{{.Internal}}' "${project}_$n")" == true ]]; done
dc run --rm -T test-a sh -ec 'find src tests -name "*.php" -exec php -l {} \;'
for side in a b; do
 for t in contracts-locale sales-finance calendar-recurrence coverage-routing capacity-conflicts proposal-lifecycle integration-turnover security-recovery; do dc run --rm -T "test-$side" php "tests/$t.php"; done
done
# Administrator-only adversarial synthetic mutation in disposable lab; no previous schema or role changed.
ts a -c "INSERT INTO sales.sales_reviews(proposal_id,seq,reviewer_id,decision) SELECT p.id,2,p.reviewer_id,'revoke' FROM sales.sales_proposals p JOIN booking.booking_requests r ON r.sales_proposal_id=p.id WHERE r.owner_id=63" >/dev/null
dc run --rm -T test-a php tests/security-recovery.php sales-revoked
id=55555555-5555-4555-a555-555555555555
r1=55555555-5555-4555-a555-555555555556
r2=55555555-5555-4555-a555-555555555557
fixture="$(dc run --rm -T test-a php tests/security-recovery.php prepare "$id" | tail -n1)"
dc run --rm -T test-a php tests/security-recovery.php race "$fixture" "$r1" &
first=$!
dc run --rm -T test-a php tests/security-recovery.php race "$fixture" "$r2" &
second=$!
wait "$first";wait "$second"
dc run --rm -T test-a php tests/security-recovery.php race-check "$id"
dc run --rm -T test-b php tests/security-recovery.php peer-absent "$id"
pid="$(ts a -Atc "SELECT id FROM booking.booking_proposals WHERE request_id='$id'")"
[[ "$pid" =~ ^[a-f0-9-]{36}$ ]]
ts a -c "UPDATE booking.booking_proposals SET created_at=date_trunc('second',statement_timestamp())-interval '16 minutes',expires_at=date_trunc('second',statement_timestamp())-interval '1 minute' WHERE id='$pid'" >/dev/null
dc run --rm -T test-a php tests/security-recovery.php expired "$id" "$pid"
for side in a b; do ts "$side" -c 'UPDATE helena.helena_settings SET kill_switch=true,revision=3' >/dev/null; done
dc run --rm -T test-a php tests/security-recovery.php paused "$id" "$pid"
dc run --rm -T test-b php tests/security-recovery.php paused
digest(){ local service="$1" db="$2"; for tab in booking_resources booking_capacity booking_coverage booking_calendar booking_requests booking_proposals booking_slots booking_reviews booking_events booking_turnovers booking_routes booking_audit; do dc exec -T "$service" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d "$db" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY row_to_json(t)::text),'')) FROM booking.$tab t"; done; }
for side in a b; do
 peer=a; [[ "$side" == a ]] && peer=b
 orig="$(digest "$side" helena_lab)"; before="$(digest "$peer" helena_lab)"
 dc exec -T "$side" pg_dump -U helena_admin --no-owner -Fc helena_lab > "$BOOKING_SECRET_DIR/$side.dump"
 dc exec -T "$side" createdb -U helena_admin quarantine
 dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d quarantine -c 'REVOKE ALL ON DATABASE quarantine FROM PUBLIC' >/dev/null
 dc exec -T "$side" pg_restore -U helena_admin --exit-on-error --no-owner -d quarantine < "$BOOKING_SECRET_DIR/$side.dump"
 [[ "$(digest "$side" quarantine)" == "$orig" && "$(digest "$peer" helena_lab)" == "$before" ]]
 [[ "$(ts "$side" -Atc "SELECT has_database_privilege('booking_runtime','quarantine','CONNECT')")" == f ]]
done
control_digest(){ dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d "$1" -Atc "SELECT table_name FROM information_schema.tables WHERE table_schema='orchestration' AND table_type='BASE TABLE' ORDER BY table_name" | while read -r t; do dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d "$1" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY row_to_json(t)::text),'')) FROM orchestration.$t t" </dev/null; done; }
orig="$(control_digest helena_control)"
dc exec -T control pg_dump -U control_admin --no-owner -Fc helena_control > "$BOOKING_SECRET_DIR/control.dump"
dc exec -T control createdb -U control_admin quarantine
dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d quarantine -c 'REVOKE ALL ON DATABASE quarantine FROM PUBLIC' >/dev/null
dc exec -T control pg_restore -U control_admin --exit-on-error --no-owner -d quarantine < "$BOOKING_SECRET_DIR/control.dump"
[[ "$(control_digest quarantine)" == "$orig" && "$(control_digest helena_control)" == "$orig" ]]
[[ "$(cs -Atc "SELECT has_database_privilege('api_tenant_a','quarantine','CONNECT') OR has_database_privilege('api_tenant_b','quarantine','CONNECT')")" == f ]]
echo 'Twelve booking tables, 80 private per tenant, six central unchanged; independent tenant/control recovery and quarantine ACL: PASS'
