#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../../.." && pwd)"
cd "$root"
umask 077
export ORCH_SECRET_DIR="$(mktemp -d)"
project="helena-orch-$(openssl rand -hex 6)"
export ORCH_IMAGE="helena-orch:${project#helena-orch-}"
dc(){ docker compose -p "$project" -f helena/orchestration/lab/compose.yml "$@"; }
cleanup(){ dc down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "$ORCH_IMAGE" >/dev/null 2>&1 || true; rm -rf "$ORCH_SECRET_DIR"; }
trap cleanup EXIT
for s in control_admin control_a control_b a_admin a_runtime a_reader a_curator a_memory b_admin b_runtime b_reader b_curator b_memory; do openssl rand -hex 32 > "$ORCH_SECRET_DIR/$s"; chmod 0444 "$ORCH_SECRET_DIR/$s"; done
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ && "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
docker build --build-context estimate_config=frontend-v3/src/estimator --build-context estimate_vectors=frontend-v3/tests --build-arg PHP_IMAGE="$PHP_IMAGE" -t "$ORCH_IMAGE" core
dc config --quiet
dc up -d --wait control a b
cs(){ dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d helena_control "$@"; }
ts(){ local side="$1"; shift; dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_lab "$@"; }
pw(){ cat "$ORCH_SECRET_DIR/$1"; }
{ printf "\\\\set a_password '%s'\n\\\\set b_password '%s'\n" "$(pw control_a)" "$(pw control_b)"; cat helena/orchestration/migrations/001_control.sql; } | cs >/dev/null
[[ "$(cs -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema='orchestration' AND table_type='BASE TABLE'")" == 6 ]]
for side in a b; do
 t=11111111-1111-4111-a111-111111111111; [[ "$side" == a ]] || t=22222222-2222-4222-a222-222222222222
 { printf "\\\\set runtime_password '%s'\n" "$(pw "${side}_runtime")"; cat helena/migrations/001_helena_foundation.sql; } | ts "$side" -v tenant_id="$t" >/dev/null
 { printf "\\\\set reader_password '%s'\n\\\\set curator_password '%s'\n" "$(pw "${side}_reader")" "$(pw "${side}_curator")"; cat helena/knowledge/migrations/001_knowledge.sql; } | ts "$side" >/dev/null
 { printf "\\\\set memory_password '%s'\n" "$(pw "${side}_memory")"; cat helena/orchestration/migrations/002_tenant_memory.sql; } | ts "$side" >/dev/null
 [[ "$(ts "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge','memory') AND table_type='BASE TABLE'")" == 19 ]]
 dc run --rm -T "test-$side" php tests/security-recovery.php paused
 ts "$side" -c 'UPDATE helena.helena_settings SET enabled=true,kill_switch=false,revision=2' >/dev/null
done
for n in control a b; do [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -q "$n")")" == 0 ]]; done
for n in control_a control_b tenant_a tenant_b; do [[ "$(docker network inspect --format '{{.Internal}}' "${project}_$n")" == true ]]; done
dc run --rm -T test-a sh -ec 'find src tests -name "*.php" -exec php -l {} \; && php tests/routing.php'
# Reset only synthetic circuit state between scenarios, never usage.
cs -c "UPDATE orchestration.api_providers SET blocked_until='-infinity',failure_count=0" >/dev/null
for side in a b; do dc run --rm -T "test-$side" php tests/learning.php; dc run --rm -T "test-$side" php tests/security-recovery.php; done
# Set a synthetic remaining global daily budget for one worst-case remote request.
cs -c "UPDATE orchestration.api_quota_policies SET micro_limit=(SELECT COALESCE(max(micro),0)+400 FROM orchestration.api_quota_windows WHERE scope_key='global' AND seconds=86400) WHERE scope_key='global' AND seconds=86400; UPDATE orchestration.api_providers SET blocked_until='-infinity'" >/dev/null
x=33333333-3333-4333-a333-333333333333; y=44444444-4444-4444-a444-444444444444
dc run --rm -T test-a php tests/quotas.php enqueue "$x"
dc run --rm -T test-b php tests/quotas.php enqueue "$y"
dc run --rm -T test-a php tests/quotas.php race "$x" > "$ORCH_SECRET_DIR/result-a" & pa=$!
dc run --rm -T test-b php tests/quotas.php race "$y" > "$ORCH_SECRET_DIR/result-b" & pb=$!
wait "$pa"; wait "$pb"
[[ "$(head -1 "$ORCH_SECRET_DIR/result-a")" == reserved && "$(head -1 "$ORCH_SECRET_DIR/result-b")" == deferred ]]
[[ "$(cs -Atc "SELECT count(*) FROM orchestration.api_attempts WHERE job_id IN ('$x','$y')")" == 1 ]]
[[ "$(cs -Atc "SELECT count(*) FROM orchestration.api_quota_windows w JOIN orchestration.api_quota_policies p USING(scope_key,seconds) WHERE w.requests>p.request_limit OR w.tokens>p.token_limit OR w.micro>p.micro_limit")" == 0 ]]
dc run --rm -T test-b php tests/quotas.php foreign "$x"
cs -c "UPDATE orchestration.api_jobs SET expires_at=clock_timestamp()-interval '1 second' WHERE id='$y'" >/dev/null
dc run --rm -T test-b php tests/quotas.php expired "$y"
echo 'Concurrent cross-tenant global budget, atomic reservation, FIFO and TTL: PASS'
for side in a b; do ts "$side" -c 'UPDATE helena.helena_settings SET kill_switch=true,revision=3' >/dev/null; dc run --rm -T "test-$side" php tests/security-recovery.php paused; done
digest(){ local service="$1" db="$2" user="$3" schema="$4"; shift 4; for tab in "$@"; do dc exec -T "$service" psql -X -v ON_ERROR_STOP=1 -U "$user" -d "$db" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY row_to_json(t)::text),'')) FROM $schema.$tab t"; done; }
ct=(api_providers api_quota_policies api_quota_windows api_jobs api_attempts api_events)
mt=(interaction_memory interaction_feedback learning_candidates learning_reviews memory_audit)
for service in control a b; do
 db=helena_lab; user=helena_admin; schema=memory; tabs=("${mt[@]}")
 if [[ "$service" == control ]]; then db=helena_control;user=control_admin;schema=orchestration;tabs=("${ct[@]}");fi
 orig="$(digest "$service" "$db" "$user" "$schema" "${tabs[@]}")"
 dc exec -T "$service" pg_dump -U "$user" --no-owner -Fc "$db" > "$ORCH_SECRET_DIR/$service.dump"
 dc exec -T "$service" createdb -U "$user" quarantine
 dc exec -T "$service" psql -X -v ON_ERROR_STOP=1 -U "$user" -d quarantine -c 'REVOKE ALL ON DATABASE quarantine FROM PUBLIC' >/dev/null
 dc exec -T "$service" pg_restore -U "$user" --exit-on-error --no-owner -d quarantine < "$ORCH_SECRET_DIR/$service.dump"
 [[ "$(digest "$service" quarantine "$user" "$schema" "${tabs[@]}")" == "$orig" ]]
 role=memory_runtime; [[ "$service" != control ]] || role=api_tenant_a
 [[ "$(dc exec -T "$service" psql -X -U "$user" -d "$db" -Atc "SELECT has_database_privilege('$role','quarantine','CONNECT')")" == f ]]
done
echo 'Six central plus five private tables; three quarantine recovery digests and ACL: PASS'
