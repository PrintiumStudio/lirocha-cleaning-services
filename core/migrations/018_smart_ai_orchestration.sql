-- 10N: additive deterministic intelligence, private disposable lab only.
CREATE TABLE core.smart_ai_policy_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), version integer NOT NULL CHECK(version BETWEEN 1 AND 1000000), enabled boolean NOT NULL, manifest_hash char(64) NOT NULL CHECK(manifest_hash ~ '^[a-f0-9]{64}$'), UNIQUE(owner_id,version), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.smart_ai_runs(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), intent text NOT NULL CHECK(intent IN ('home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','business-intelligence','crm-overview','coverage-status','automation-status','airbnb-review','enterprise-review','governance-status')), policy_version integer NOT NULL, manifest_hash char(64) NOT NULL CHECK(manifest_hash ~ '^[a-f0-9]{64}$'), params jsonb NOT NULL CHECK(jsonb_typeof(params)='object' AND octet_length(params::text)<=1024), evidence_hash char(64) NOT NULL CHECK(evidence_hash ~ '^[a-f0-9]{64}$'), recommendation text NOT NULL CHECK(recommendation IN ('review_verified_metrics','negative_profit_review','receivable_review','quality_correction_review','stock_review','sla_review','contract_renewal_review','training_review','turnover_readiness_review','no_eligible_options','quote_revision_review')), risk text NOT NULL CHECK(risk IN ('informational','attention')), source_count integer NOT NULL CHECK(source_count BETWEEN 1 AND 5), expires_at timestamptz NOT NULL DEFAULT (clock_timestamp()+interval '15 minutes'), FOREIGN KEY(owner_id,policy_version) REFERENCES core.smart_ai_policy_events(owner_id,version), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.smart_ai_run_sources(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), run_id bigint NOT NULL, ordinal integer NOT NULL CHECK(ordinal BETWEEN 1 AND 5), source text NOT NULL CHECK(source ~ '^(10k:)?[a-z-]{1,40}$'), source_version integer NOT NULL CHECK(source_version=1), evidence jsonb NOT NULL CHECK(jsonb_typeof(evidence)='object' AND octet_length(evidence::text)<=16384), evidence_hash char(64) NOT NULL CHECK(evidence_hash ~ '^[a-f0-9]{64}$'), FOREIGN KEY(run_id,owner_id) REFERENCES core.smart_ai_runs(id,owner_id), UNIQUE(run_id,ordinal), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.smart_ai_review_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), run_id bigint NOT NULL, kind text NOT NULL CHECK(kind IN ('approved','rejected','cancelled','stale')), FOREIGN KEY(run_id,owner_id) REFERENCES core.smart_ai_runs(id,owner_id), UNIQUE(run_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.smart_ai_feedback(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), run_id bigint NOT NULL, useful boolean NOT NULL, FOREIGN KEY(run_id,owner_id) REFERENCES core.smart_ai_runs(id,owner_id), UNIQUE(run_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));

CREATE FUNCTION core.smart_ai_safe_json(v jsonb,depth integer DEFAULT 0) RETURNS boolean LANGUAGE plpgsql IMMUTABLE AS $$
DECLARE k text; x jsonb; s text;
BEGIN
 IF depth>8 THEN RETURN false; END IF;
 CASE jsonb_typeof(v)
 WHEN 'object' THEN
  FOR k,x IN SELECT key,value FROM jsonb_each(v) LOOP
   IF k !~ '^[a-z][a-z0-9_]{0,50}$' OR k IN ('name','label','address','email','phone','token','credential','latitude','longitude','lat','lon','position','note','prompt','password','url','secret','photo','key') OR NOT core.smart_ai_safe_json(x,depth+1) THEN RETURN false; END IF;
  END LOOP;
 WHEN 'array' THEN
  IF jsonb_array_length(v)>50 THEN RETURN false; END IF;
  FOR x IN SELECT value FROM jsonb_array_elements(v) LOOP IF NOT core.smart_ai_safe_json(x,depth+1) THEN RETURN false; END IF; END LOOP;
 WHEN 'string' THEN
  s:=v#>>'{}';
  IF s !~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND s !~ '^[a-f0-9]{64}$' AND s NOT IN ('USD','air','road','page_only','prepared','approved','executed','cancelled','resolved','stale','eligible_for_review','requires_revision') THEN RETURN false; END IF;
 WHEN 'number' THEN IF (v#>>'{}') !~ '^-?[0-9]+$' THEN RETURN false; END IF;
 WHEN 'boolean' THEN NULL;
 WHEN 'null' THEN NULL;
 ELSE RETURN false;
 END CASE;
 RETURN true;
END $$;
CREATE FUNCTION core.smart_ai_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE pol record; run_rec record; last_kind text; expected_fields text[]; param_keys text[];
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('smart-ai:v1:'||NEW.owner_id,0));
 IF NOT EXISTS(SELECT 1 FROM core.service_area s JOIN core.users u ON u.id=s.owner_id AND u.active JOIN core.roles r ON r.id=u.role_id AND r.name='owner' WHERE s.singleton AND s.owner_id=NEW.owner_id) THEN RAISE EXCEPTION 'Invalid Smart AI owner' USING ERRCODE='23514'; END IF;
 SELECT * INTO pol FROM core.smart_ai_policy_events WHERE owner_id=NEW.owner_id ORDER BY version DESC LIMIT 1;
 CASE TG_TABLE_NAME
 WHEN 'smart_ai_policy_events' THEN
  IF NEW.version<>coalesce(pol.version,0)+1 OR NEW.enabled=coalesce(pol.enabled,false) THEN RAISE EXCEPTION 'Invalid policy transition' USING ERRCODE='23514'; END IF;
 WHEN 'smart_ai_runs' THEN
  IF pol.id IS NULL OR NOT pol.enabled OR pol.version<>NEW.policy_version OR pol.manifest_hash<>NEW.manifest_hash OR (SELECT count(*) FROM core.smart_ai_runs WHERE owner_id=NEW.owner_id)>=500 OR (SELECT count(*) FROM core.smart_ai_runs WHERE owner_id=NEW.owner_id AND created_at>clock_timestamp()-interval '24 hours')>=50 THEN RAISE EXCEPTION 'Disabled, stale or quota exceeded' USING ERRCODE='23514'; END IF;
  expected_fields:=CASE NEW.intent WHEN 'home-dna' THEN ARRAY['id'] WHEN 'quality-inspector' THEN ARRAY['days'] WHEN 'finance-analyst' THEN ARRAY['from','through'] WHEN 'business-intelligence' THEN ARRAY['days','from','through'] WHEN 'automation-status' THEN ARRAY['after_id','limit'] WHEN 'airbnb-review' THEN ARRAY['from','through'] WHEN 'enterprise-review' THEN ARRAY['from','through'] ELSE ARRAY[]::text[] END;
  SELECT coalesce(array_agg(key ORDER BY key),ARRAY[]::text[]) INTO param_keys FROM jsonb_object_keys(NEW.params) key;
  IF param_keys<>expected_fields OR NOT core.smart_ai_safe_json(NEW.params) THEN RAISE EXCEPTION 'Unsafe parameters' USING ERRCODE='23514'; END IF;
 WHEN 'smart_ai_run_sources' THEN
  SELECT * INTO run_rec FROM core.smart_ai_runs WHERE id=NEW.run_id AND owner_id=NEW.owner_id;
  IF run_rec.id IS NULL OR NEW.ordinal>run_rec.source_count OR NEW.source NOT IN (run_rec.intent,'10k:'||run_rec.intent) OR NEW.evidence->'partial' IS DISTINCT FROM 'false'::jsonb OR NOT core.smart_ai_safe_json(NEW.evidence) OR EXISTS(SELECT 1 FROM core.smart_ai_review_events WHERE run_id=NEW.run_id) THEN RAISE EXCEPTION 'Unsafe or immutable evidence' USING ERRCODE='23514'; END IF;
 WHEN 'smart_ai_review_events' THEN
  SELECT * INTO run_rec FROM core.smart_ai_runs WHERE id=NEW.run_id AND owner_id=NEW.owner_id;
  IF run_rec.id IS NULL OR (NEW.kind='approved' AND (pol.id IS NULL OR NOT pol.enabled OR pol.version<>run_rec.policy_version OR pol.manifest_hash<>run_rec.manifest_hash OR run_rec.expires_at<=clock_timestamp())) THEN RAISE EXCEPTION 'Review no longer eligible' USING ERRCODE='23514'; END IF;
 WHEN 'smart_ai_feedback' THEN
  SELECT kind INTO last_kind FROM core.smart_ai_review_events WHERE run_id=NEW.run_id AND owner_id=NEW.owner_id;
  IF last_kind IS NULL OR last_kind NOT IN ('approved','rejected') THEN RAISE EXCEPTION 'Feedback requires review' USING ERRCODE='23514'; END IF;
 ELSE RAISE EXCEPTION 'Unexpected table' USING ERRCODE='23514';
 END CASE;
 RETURN NEW;
END $$;
CREATE FUNCTION core.smart_ai_complete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF (SELECT count(*) FROM core.smart_ai_run_sources WHERE run_id=NEW.id AND owner_id=NEW.owner_id)<>NEW.source_count THEN RAISE EXCEPTION 'Incomplete evidence' USING ERRCODE='23514'; END IF;
 RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER smart_ai_complete AFTER INSERT ON core.smart_ai_runs DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION core.smart_ai_complete();
CREATE TRIGGER smart_ai_guard BEFORE INSERT ON core.smart_ai_policy_events FOR EACH ROW EXECUTE FUNCTION core.smart_ai_guard();
CREATE TRIGGER smart_ai_immutable BEFORE UPDATE OR DELETE ON core.smart_ai_policy_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.smart_ai_policy_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,version,enabled,manifest_hash) ON core.smart_ai_policy_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_ai_policy_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_ai_policy_events_id_seq TO core_backup;
CREATE TRIGGER smart_ai_guard BEFORE INSERT ON core.smart_ai_runs FOR EACH ROW EXECUTE FUNCTION core.smart_ai_guard();
CREATE TRIGGER smart_ai_immutable BEFORE UPDATE OR DELETE ON core.smart_ai_runs FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.smart_ai_runs TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,intent,policy_version,manifest_hash,params,evidence_hash,recommendation,risk,source_count) ON core.smart_ai_runs TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_ai_runs_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_ai_runs_id_seq TO core_backup;
CREATE TRIGGER smart_ai_guard BEFORE INSERT ON core.smart_ai_run_sources FOR EACH ROW EXECUTE FUNCTION core.smart_ai_guard();
CREATE TRIGGER smart_ai_immutable BEFORE UPDATE OR DELETE ON core.smart_ai_run_sources FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.smart_ai_run_sources TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,run_id,ordinal,source,source_version,evidence,evidence_hash) ON core.smart_ai_run_sources TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_ai_run_sources_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_ai_run_sources_id_seq TO core_backup;
CREATE TRIGGER smart_ai_guard BEFORE INSERT ON core.smart_ai_review_events FOR EACH ROW EXECUTE FUNCTION core.smart_ai_guard();
CREATE TRIGGER smart_ai_immutable BEFORE UPDATE OR DELETE ON core.smart_ai_review_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.smart_ai_review_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,run_id,kind) ON core.smart_ai_review_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_ai_review_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_ai_review_events_id_seq TO core_backup;
CREATE TRIGGER smart_ai_guard BEFORE INSERT ON core.smart_ai_feedback FOR EACH ROW EXECUTE FUNCTION core.smart_ai_guard();
CREATE TRIGGER smart_ai_immutable BEFORE UPDATE OR DELETE ON core.smart_ai_feedback FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.smart_ai_feedback TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,run_id,useful) ON core.smart_ai_feedback TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_ai_feedback_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_ai_feedback_id_seq TO core_backup;
