BEGIN;
CREATE ROLE conversation_runtime LOGIN PASSWORD :'conversation_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO conversation_runtime;
CREATE SCHEMA conversation;
REVOKE ALL ON SCHEMA conversation FROM PUBLIC;
GRANT USAGE ON SCHEMA conversation,helena TO conversation_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,revision,singleton) ON helena.helena_settings TO conversation_runtime;
CREATE TABLE conversation.conversation_sessions(
 id uuid PRIMARY KEY,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),policy_revision int NOT NULL CHECK(policy_revision>0),state text NOT NULL DEFAULT 'open' CHECK(state IN('open','closed')),turn_seq int NOT NULL DEFAULT 0 CHECK(turn_seq BETWEEN 0 AND 20),created_at timestamptz NOT NULL DEFAULT statement_timestamp(),last_at timestamptz NOT NULL DEFAULT statement_timestamp(),hard_expires_at timestamptz NOT NULL CHECK(hard_expires_at<=created_at+interval '24 hours' AND hard_expires_at>created_at)
);
CREATE INDEX conversation_session_actor ON conversation.conversation_sessions(actor_id,state,last_at);
CREATE TABLE conversation.conversation_turns(
 id uuid PRIMARY KEY,session_id uuid NOT NULL REFERENCES conversation.conversation_sessions(id) ON DELETE CASCADE,seq int NOT NULL CHECK(seq BETWEEN 1 AND 20),semantic_sha256 text NOT NULL CHECK(semantic_sha256 ~ '^[a-f0-9]{64}$'),intent text NOT NULL CHECK(intent IN('greeting','help','knowledge.lookup','research.request','chemical.safety','cleaning.sop','cleaning.equipment','cleaning.productivity','academy.training','quality.inspect','conversation.clarify','handoff.request')),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),created_at timestamptz NOT NULL DEFAULT statement_timestamp(),UNIQUE(session_id,seq)
);
CREATE TABLE conversation.conversation_contexts(
 session_id uuid NOT NULL,turn_seq int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 180 AND jsonb_typeof(payload::jsonb)='object'),PRIMARY KEY(session_id,turn_seq),FOREIGN KEY(session_id,turn_seq) REFERENCES conversation.conversation_turns(session_id,seq) ON DELETE CASCADE
);
CREATE TABLE conversation.conversation_memory(
 session_id uuid PRIMARY KEY REFERENCES conversation.conversation_sessions(id) ON DELETE CASCADE,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 180 AND jsonb_typeof(payload::jsonb)='object'),expires_at timestamptz NOT NULL
);
CREATE TABLE conversation.conversation_consents(
 session_id uuid NOT NULL REFERENCES conversation.conversation_sessions(id) ON DELETE CASCADE,seq int NOT NULL CHECK(seq BETWEEN 1 AND 20),decision text NOT NULL CHECK(decision IN('grant','revoke')),created_at timestamptz NOT NULL DEFAULT statement_timestamp(),PRIMARY KEY(session_id,seq)
);
CREATE TABLE conversation.conversation_routes(
 turn_id uuid NOT NULL REFERENCES conversation.conversation_turns(id) ON DELETE CASCADE,module text NOT NULL CHECK(module IN('foundation','assistance','assistance_tick','knowledge','research','chemical','cleaning')),event text NOT NULL CHECK(event IN('admitted','complete','pending','denied','unknown')),child_id uuid,created_at timestamptz NOT NULL DEFAULT statement_timestamp(),PRIMARY KEY(turn_id,module,event)
);
CREATE UNIQUE INDEX conversation_route_terminal ON conversation.conversation_routes(turn_id,module) WHERE event<>'admitted';
CREATE TABLE conversation.conversation_evidence(
 turn_id uuid NOT NULL REFERENCES conversation.conversation_turns(id) ON DELETE CASCADE,ordinal int NOT NULL CHECK(ordinal BETWEEN 1 AND 5),document_id uuid NOT NULL,version int NOT NULL CHECK(version BETWEEN 1 AND 10000),chunk int NOT NULL CHECK(chunk BETWEEN 1 AND 8),source_id text NOT NULL CHECK(source_id IN('fixture-manual','fixture-safety')),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),excerpt_sha256 text NOT NULL CHECK(excerpt_sha256 ~ '^[a-f0-9]{64}$'),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),PRIMARY KEY(turn_id,ordinal)
);
CREATE TABLE conversation.conversation_responses(
 turn_id uuid PRIMARY KEY REFERENCES conversation.conversation_turns(id) ON DELETE CASCADE,code text NOT NULL CHECK(code IN('greeting','help','clarify','unsupported','references','research_pending','insufficient','chemical_preview','cleaning_preview','productivity','training','inspection','blocked','emergency_911','emergency_poison','review','assistance_pending','assistance_complete','replay_review')),status text NOT NULL CHECK(status IN('blocked','emergency','pending','review','clarify','fixture_response')),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),created_at timestamptz NOT NULL DEFAULT statement_timestamp()
);
CREATE TABLE conversation.conversation_handoffs(
 turn_id uuid PRIMARY KEY REFERENCES conversation.conversation_turns(id) ON DELETE CASCADE,reason text NOT NULL CHECK(reason IN('review','insufficient','blocked','replay_review','emergency_911','emergency_poison')),created_at timestamptz NOT NULL DEFAULT statement_timestamp()
);
CREATE TABLE conversation.conversation_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),session_id uuid NOT NULL REFERENCES conversation.conversation_sessions(id) ON DELETE CASCADE,event text NOT NULL CHECK(event IN('open','admit','finish','consent_grant','consent_revoke','close')),created_at timestamptz NOT NULL DEFAULT statement_timestamp()
);
-- Trusted adapter supplies actor/tenant after server-side identity check. No direct DELETE grant.
CREATE FUNCTION conversation.clear_memory(p_tenant uuid,p_actor bigint,p_session uuid) RETURNS boolean
 LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,conversation AS $$
 BEGIN
  IF NOT EXISTS(SELECT 1 FROM helena.helena_settings WHERE singleton AND tenant_id=p_tenant) OR NOT EXISTS(SELECT 1 FROM conversation.conversation_sessions WHERE id=p_session AND actor_id=p_actor) THEN RETURN false; END IF;
  DELETE FROM conversation.conversation_memory WHERE session_id=p_session; RETURN true;
 END $$;
CREATE FUNCTION conversation.purge_owned(p_tenant uuid,p_actor bigint,p_session uuid) RETURNS boolean
 LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,conversation AS $$
 BEGIN
  IF NOT EXISTS(SELECT 1 FROM helena.helena_settings WHERE singleton AND tenant_id=p_tenant) THEN RETURN false; END IF;
  DELETE FROM conversation.conversation_sessions WHERE id=p_session AND actor_id=p_actor; RETURN FOUND;
 END $$;
CREATE FUNCTION conversation.purge_expired(p_tenant uuid,p_limit integer) RETURNS integer
 LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,conversation AS $$
 DECLARE n integer;
 BEGIN
  IF p_limit<1 OR p_limit>50 OR p_limit IS NULL OR NOT EXISTS(SELECT 1 FROM helena.helena_settings WHERE singleton AND tenant_id=p_tenant) THEN RETURN 0; END IF;
  DELETE FROM conversation.conversation_sessions WHERE id IN(SELECT id FROM conversation.conversation_sessions WHERE state='closed' OR hard_expires_at<=statement_timestamp() OR last_at<=statement_timestamp()-interval '30 minutes' ORDER BY last_at,id LIMIT p_limit);
  GET DIAGNOSTICS n=ROW_COUNT; RETURN n;
 END $$;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA conversation FROM PUBLIC;
GRANT EXECUTE ON FUNCTION conversation.clear_memory(uuid,bigint,uuid),conversation.purge_owned(uuid,bigint,uuid),conversation.purge_expired(uuid,integer) TO conversation_runtime;
REVOKE ALL ON ALL TABLES IN SCHEMA conversation FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA conversation TO conversation_runtime;
GRANT INSERT(id,actor_id,locale,policy_revision,hard_expires_at),UPDATE(state,turn_seq,last_at,locale) ON conversation.conversation_sessions TO conversation_runtime;
GRANT INSERT(id,session_id,seq,semantic_sha256,intent,locale) ON conversation.conversation_turns TO conversation_runtime;
GRANT INSERT(session_id,turn_seq,payload) ON conversation.conversation_contexts TO conversation_runtime;
GRANT INSERT(session_id,payload,expires_at),UPDATE(payload,expires_at) ON conversation.conversation_memory TO conversation_runtime;
GRANT INSERT(session_id,seq,decision) ON conversation.conversation_consents TO conversation_runtime;
GRANT INSERT(turn_id,module,event,child_id) ON conversation.conversation_routes TO conversation_runtime;
GRANT INSERT(turn_id,ordinal,document_id,version,chunk,source_id,sha256,excerpt_sha256,locale) ON conversation.conversation_evidence TO conversation_runtime;
GRANT INSERT(turn_id,code,status,locale) ON conversation.conversation_responses TO conversation_runtime;
GRANT INSERT(turn_id,reason) ON conversation.conversation_handoffs TO conversation_runtime;
GRANT INSERT(session_id,event) ON conversation.conversation_audit TO conversation_runtime;
COMMIT;
