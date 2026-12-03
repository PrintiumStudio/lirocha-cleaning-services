#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../../.." && pwd)"
cd "$root"
umask 077
export RESEARCH_SECRET_DIR="$(mktemp -d)"
project="helena-research-$(openssl rand -hex 6)"
export RESEARCH_IMAGE="helena-research:${project#helena-research-}"
dc(){ docker compose -p "$project" -f helena/research/lab/compose.yml "$@"; }
cleanup(){ dc down -v --remove-orphans >/dev/null 2>&1 || true; docker image rm "$RESEARCH_IMAGE" >/dev/null 2>&1 || true; rm -rf "$RESEARCH_SECRET_DIR"; }
trap cleanup EXIT
for s in control_admin control_a control_b a_admin a_runtime a_reader a_curator a_memory b_admin b_runtime b_reader b_curator b_memory a_research b_research; do openssl rand -hex 32 > "$RESEARCH_SECRET_DIR/$s"; chmod 0444 "$RESEARCH_SECRET_DIR/$s"; done
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ && "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
docker build --build-context estimate_config=frontend-v3/src/estimator --build-context estimate_vectors=frontend-v3/tests --build-arg PHP_IMAGE="$PHP_IMAGE" -t "$RESEARCH_IMAGE" core
dc config --quiet
dc up -d --wait control a b
cs(){ dc exec -T control psql -X -v ON_ERROR_STOP=1 -U control_admin -d helena_control "$@"; }
ts(){ local side="$1"; shift; dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_lab "$@"; }
pw(){ cat "$RESEARCH_SECRET_DIR/$1"; }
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
 dc run --rm -T "test-$side" php tests/security-recovery.php paused
 ts "$side" -c 'UPDATE helena.helena_settings SET enabled=true,kill_switch=false,revision=2' >/dev/null
done
for n in control a b; do [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc ps -q "$n")")" == 0 ]]; done
for n in control_a control_b tenant_a tenant_b; do [[ "$(docker network inspect --format '{{.Internal}}' "${project}_$n")" == true ]]; done
dc run --rm -T test-a sh -ec 'find src tests -name "*.php" -exec php -l {} \; && php tests/extraction.php'
for side in a b; do
 dc run --rm -T "test-$side" php tests/provenance.php
 dc run --rm -T "test-$side" php tests/integration.php
 dc run --rm -T "test-$side" php tests/security-recovery.php
done
# One shared control plane; exhaust synthetic remote budget and verify no assisted approval.
cs -c "UPDATE orchestration.api_quota_policies SET micro_limit=0 WHERE scope_key='global' AND seconds=86400" >/dev/null
dc run --rm -T test-a php tests/integration.php quota
# Expire the deferred job in control plane so it cannot block the next explicit tick.
cs -c "UPDATE orchestration.api_jobs SET expires_at=clock_timestamp()-interval '1 second' WHERE state='queued'; UPDATE orchestration.api_quota_policies SET micro_limit=10000 WHERE scope_key='global' AND seconds=86400" >/dev/null
dc run --rm -T test-b php tests/integration.php unknown
id=55555555-5555-4555-a555-555555555555
dc run --rm -T test-a php tests/security-recovery.php isolation-create "$id"
dc run --rm -T test-b php tests/security-recovery.php foreign "$id"
id=66666666-6666-4666-a666-666666666666
dc run --rm -T test-a php tests/security-recovery.php ttl-create "$id"
ts a -c "UPDATE research.research_jobs SET expires_at=clock_timestamp()-interval '1 second' WHERE id='$id'" >/dev/null
dc run --rm -T test-a php tests/security-recovery.php expired "$id"
ts a -c "UPDATE research.research_sources SET enabled=false WHERE id='fixture-manual'" >/dev/null
dc run --rm -T test-a php tests/security-recovery.php source-disabled
for side in a b; do ts "$side" -c 'UPDATE helena.helena_settings SET kill_switch=true,revision=3' >/dev/null; dc run --rm -T "test-$side" php tests/security-recovery.php paused; done
digest(){ local service="$1" db="$2"; for tab in research_sources research_jobs research_artifacts research_excerpts research_assessments research_reviews research_audit; do dc exec -T "$service" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d "$db" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text,E'\\n' ORDER BY row_to_json(t)::text),'')) FROM research.$tab t"; done; }
for side in a b; do
 peer=a; [[ "$side" == a ]] && peer=b
 orig="$(digest "$side" helena_lab)"; before="$(digest "$peer" helena_lab)"
 dc exec -T "$side" pg_dump -U helena_admin --no-owner -Fc helena_lab > "$RESEARCH_SECRET_DIR/$side.dump"
 dc exec -T "$side" createdb -U helena_admin quarantine
 dc exec -T "$side" psql -X -v ON_ERROR_STOP=1 -U helena_admin -d quarantine -c 'REVOKE ALL ON DATABASE quarantine FROM PUBLIC' >/dev/null
 dc exec -T "$side" pg_restore -U helena_admin --exit-on-error --no-owner -d quarantine < "$RESEARCH_SECRET_DIR/$side.dump"
 [[ "$(digest "$side" quarantine)" == "$orig" && "$(digest "$peer" helena_lab)" == "$before" ]]
 [[ "$(ts "$side" -Atc "SELECT has_database_privilege('research_runtime','quarantine','CONNECT')")" == f ]]
done
echo 'Seven research tables, 26 private tables per tenant and unchanged six central, independent recovery and quarantine ACL: PASS'
