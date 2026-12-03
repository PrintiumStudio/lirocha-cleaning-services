BEGIN;
CREATE ROLE memory_runtime LOGIN PASSWORD :'memory_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO memory_runtime;
CREATE SCHEMA memory;
REVOKE ALL ON SCHEMA memory FROM PUBLIC;
GRANT USAGE ON SCHEMA memory,helena TO memory_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,revision,singleton) ON helena.helena_settings TO memory_runtime;
GRANT SELECT(revision) ON helena.helena_settings TO knowledge_reader,knowledge_curator;
CREATE TABLE memory.interaction_memory(
 id uuid PRIMARY KEY,actor_id bigint NOT NULL CHECK(actor_id>0),purpose text NOT NULL CHECK(purpose IN ('cleaning.help','cleaning.safety','skill.preview')),
 locale text NOT NULL CHECK(locale IN ('en-US','pt-BR','es-US')),provider text NOT NULL CHECK(provider IN ('fixture-a','fixture-b','fixture-local')),
 model_version text NOT NULL CHECK(model_version='fixture-v1'),
 question_summary text CHECK(question_summary IN ('synthetic_help','synthetic_safety_handoff','synthetic_preview')),
 response_summary text CHECK(response_summary IN ('synthetic_help','synthetic_safety_handoff','synthetic_preview')),
 decision_code text NOT NULL CHECK(decision_code='validated_fixture'),expires_at timestamptz NOT NULL,created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 CHECK(question_summary IS NOT DISTINCT FROM response_summary),CHECK(expires_at<=created_at+interval '1 hour')
);
CREATE TABLE memory.interaction_feedback(
 interaction_id uuid PRIMARY KEY REFERENCES memory.interaction_memory(id) ON DELETE CASCADE,actor_id bigint NOT NULL CHECK(actor_id>0),rating text NOT NULL CHECK(rating IN ('useful','not_useful')),created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE TABLE memory.learning_candidates(
 id uuid PRIMARY KEY,interaction_id uuid NOT NULL REFERENCES memory.interaction_memory(id) ON DELETE CASCADE,
 author_id bigint NOT NULL CHECK(author_id>0),source_document uuid NOT NULL,source_version int NOT NULL CHECK(source_version>0),source_ordinal int NOT NULL CHECK(source_ordinal BETWEEN 1 AND 8),
 source_id text NOT NULL CHECK(source_id IN ('fixture-manual','fixture-safety')),source_hash text NOT NULL CHECK(source_hash ~ '^[a-f0-9]{64}$'),excerpt_hash text NOT NULL CHECK(excerpt_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),UNIQUE(source_document,source_version,source_ordinal)
);
CREATE TABLE memory.learning_reviews(
 candidate_id uuid NOT NULL REFERENCES memory.learning_candidates(id) ON DELETE CASCADE,seq int NOT NULL CHECK(seq IN (1,2)),reviewer_id bigint NOT NULL CHECK(reviewer_id>0),decision text NOT NULL CHECK((seq=1 AND decision IN ('approve','reject')) OR(seq=2 AND decision='revoke')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),PRIMARY KEY(candidate_id,seq)
);
CREATE TABLE memory.memory_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),object_id uuid NOT NULL,event text NOT NULL CHECK(event IN ('recorded','feedback','purged','candidate','approve','reject','revoke','draft_linked')),created_at timestamptz NOT NULL DEFAULT clock_timestamp(),UNIQUE(object_id,event)
);
REVOKE ALL ON ALL TABLES IN SCHEMA memory FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA memory TO memory_runtime;
GRANT INSERT(id,actor_id,purpose,locale,provider,model_version,question_summary,response_summary,decision_code,expires_at),DELETE ON memory.interaction_memory TO memory_runtime;
GRANT INSERT(interaction_id,actor_id,rating) ON memory.interaction_feedback TO memory_runtime;
GRANT INSERT(id,interaction_id,author_id,source_document,source_version,source_ordinal,source_id,source_hash,excerpt_hash) ON memory.learning_candidates TO memory_runtime;
GRANT INSERT(candidate_id,seq,reviewer_id,decision) ON memory.learning_reviews TO memory_runtime;
GRANT INSERT(object_id,event) ON memory.memory_audit TO memory_runtime;
COMMIT;
