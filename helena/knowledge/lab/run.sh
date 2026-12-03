#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../../.." && pwd)"
cd "$root"
umask 077
work="$(mktemp -d)"
project="helena-knowledge-$(openssl rand -hex 6)"
export KNOWLEDGE_IMAGE="helena-knowledge:${project#helena-knowledge-}"
a="11111111-1111-4111-a111-111111111111"; b="22222222-2222-4222-a222-222222222222"
dc(){ local side="$1"; shift; local t="$a" other="$b"; if [[ "$side" == b ]]; then t="$b"; other="$a"; fi
 HELENA_TENANT="$t" HELENA_OTHER_TENANT="$other" KNOWLEDGE_SIDE="$side" KNOWLEDGE_SECRET_DIR="$work/$side" docker compose -p "$project-$side" -f helena/knowledge/lab/compose.yml "$@"; }
cleanup(){ for side in a b; do dc "$side" down -v --remove-orphans >/dev/null 2>&1 || true; done; docker image rm "$KNOWLEDGE_IMAGE" >/dev/null 2>&1 || true; rm -rf "$work"; }
trap cleanup EXIT
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ && "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
for side in a b; do mkdir -m 0700 "$work/$side"; for role in admin runtime reader curator; do openssl rand -hex 32 > "$work/$side/$role"; chmod 0444 "$work/$side/$role"; done; done
printf 'Reviewed lab images: %s %s\n' "$PG_IMAGE" "$PHP_IMAGE"
docker build --build-context estimate_config=frontend-v3/src/estimator --build-context estimate_vectors=frontend-v3/tests --build-arg PHP_IMAGE="$PHP_IMAGE" -t "$KNOWLEDGE_IMAGE" core
sql(){ local side="$1"; shift; dc "$side" exec -T db psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_lab "$@"; }
for side in a b; do
 dc "$side" config --quiet; dc "$side" up -d --wait db
 [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$(dc "$side" ps -q db)")" == 0 ]]
 [[ "$(docker network inspect --format '{{.Internal}}' "$project-$side"_private)" == true ]]
 t="$a"; [[ "$side" == a ]] || t="$b"
 { printf "\\\\set runtime_password '%s'\n" "$(cat "$work/$side/runtime")"; cat helena/migrations/001_helena_foundation.sql; } | sql "$side" -v tenant_id="$t" >/dev/null
 { printf "\\\\set reader_password '%s'\n\\\\set curator_password '%s'\n" "$(cat "$work/$side/reader")" "$(cat "$work/$side/curator")"; cat helena/knowledge/migrations/001_knowledge.sql; } | sql "$side" >/dev/null
 [[ "$(sql "$side" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema IN ('helena','knowledge') AND table_type='BASE TABLE'")" == 14 ]]
 [[ "$(sql "$side" -Atc "SELECT count(*) FROM pg_indexes WHERE schemaname='knowledge' AND indexname='knowledge_chunks_search_gin' AND indexdef LIKE '%USING gin%'")" == 1 ]]
 dc "$side" run --rm -T test php tests/security.php paused
 sql "$side" -c 'UPDATE helena.helena_settings SET enabled=true,kill_switch=false,revision=2' >/dev/null
 dc "$side" run --rm -T test sh -ec 'find src tests -name "*.php" -exec php -l {} \; && php tests/retrieval.php && php tests/security.php && php tests/persistence.php'
 dc "$side" run --rm -T test sh -ec 'pids=""; for n in 1 2 3 4; do php tests/persistence.php race > "/tmp/race-$n" & pids="$pids $!"; done; for p in $pids; do wait "$p"; done; test "$(grep -hxc ADMITTED /tmp/race-* | awk "{s+=\$1} END{print s}")" = 1; test "$(grep -hxc CONFLICT /tmp/race-* | awk "{s+=\$1} END{print s}")" = 3; php tests/persistence.php count'
 sql "$side" -c "UPDATE knowledge.knowledge_sources SET enabled=false WHERE id='fixture-safety'" >/dev/null
 dc "$side" run --rm -T test php tests/security.php source-disabled
 sql "$side" -c 'UPDATE helena.helena_settings SET kill_switch=true,revision=3' >/dev/null
 dc "$side" run --rm -T test php tests/security.php paused
done
digest(){ local side="$1" db="$2"; for table in knowledge_sources knowledge_documents knowledge_versions knowledge_chunks knowledge_reviews knowledge_audit; do dc "$side" exec -T db psql -X -v ON_ERROR_STOP=1 -U helena_admin -d "$db" -Atc "SELECT md5(COALESCE(string_agg(row_to_json(t)::text, E'\\n' ORDER BY row_to_json(t)::text),'')) FROM knowledge.$table t"; done; }
for side in a b; do
 peer=a; [[ "$side" == a ]] && peer=b
 before="$(digest "$peer" helena_lab)"; original="$(digest "$side" helena_lab)"
 dc "$side" exec -T db pg_dump -U helena_admin --no-owner -Fc helena_lab > "$work/$side.dump"
 dc "$side" exec -T db createdb -U helena_admin helena_quarantine
 dc "$side" exec -T db psql -X -v ON_ERROR_STOP=1 -U helena_admin -d helena_quarantine -c 'REVOKE ALL ON DATABASE helena_quarantine FROM PUBLIC' >/dev/null
 dc "$side" exec -T db pg_restore -U helena_admin --exit-on-error --no-owner -d helena_quarantine < "$work/$side.dump"
 [[ "$(digest "$side" helena_quarantine)" == "$original" && "$(digest "$peer" helena_lab)" == "$before" ]]
 [[ "$(sql "$side" -Atc "SELECT has_database_privilege('knowledge_reader','helena_quarantine','CONNECT') OR has_database_privilege('knowledge_curator','helena_quarantine','CONNECT')")" == f ]]
done
echo '14 tables per tenant, six knowledge table recovery digests, separate networks and quarantine ACL: PASS'
