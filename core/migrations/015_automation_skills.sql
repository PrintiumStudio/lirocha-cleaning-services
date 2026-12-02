-- Stage 10K: immutable internal review rules and execution evidence; lab only.
CREATE TABLE core.automation_rules (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),
 name varchar(60) NOT NULL CHECK(name ~ '^[A-Za-z0-9][A-Za-z0-9 _-]{0,59}$'),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,request_key),UNIQUE(owner_id,name)
);
CREATE TABLE core.automation_rule_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rule_id bigint NOT NULL,
 version integer NOT NULL CHECK(version BETWEEN 1 AND 1000),
 skill text NOT NULL CHECK(skill IN ('quality-inspector','finance-analyst','inventory-manager','academy-coach')),
 metric text NOT NULL,operator text NOT NULL CHECK(operator IN ('gte','gt','lte','lt','eq')),
 threshold bigint NOT NULL CHECK(threshold BETWEEN -1000000000000 AND 1000000000000),
 params jsonb NOT NULL CHECK(jsonb_typeof(params)='object' AND octet_length(params::text)<=1024),
 manifest_hash char(64) NOT NULL CHECK(manifest_hash ~ '^[a-f0-9]{64}$'),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rule_id),UNIQUE(rule_id,version),UNIQUE(owner_id,request_key),
 FOREIGN KEY(rule_id,owner_id) REFERENCES core.automation_rules(id,owner_id),
 CHECK((skill='quality-inspector' AND metric IN ('rework_bps','open_corrections','overdue_corrections','average_score_bps') AND params ? 'days' AND params-'days'='{}'::jsonb AND params->'days' IN ('30'::jsonb,'90'::jsonb))
 OR (skill='finance-analyst' AND metric IN ('margin_bps','profit_cents','overdue_receivable_cents','overdue_payable_cents') AND params ?& ARRAY['from','through'] AND params-ARRAY['from','through']='{}'::jsonb AND jsonb_typeof(params->'from')='string' AND jsonb_typeof(params->'through')='string' AND params->>'from' ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND params->>'through' ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$')
 OR (skill='inventory-manager' AND metric IN ('low_stock_count','pending_requests','open_orders_count') AND params='{}'::jsonb)
 OR (skill='academy-coach' AND metric IN ('expiring_certificates','practical_pending','recommendation_count') AND params='{}'::jsonb))
);
CREATE TABLE core.automation_rule_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rule_id bigint NOT NULL,version_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('enabled','disabled')),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rule_id),UNIQUE(owner_id,request_key),
 FOREIGN KEY(rule_id,owner_id) REFERENCES core.automation_rules(id,owner_id),
 FOREIGN KEY(version_id,owner_id,rule_id) REFERENCES core.automation_rule_versions(id,owner_id,rule_id)
);
CREATE TABLE core.automation_runs (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),
 skill text NOT NULL CHECK(skill IN ('smart-quote','smart-logistics','smart-booking','home-dna','quality-inspector','finance-analyst','inventory-manager','academy-coach','customer-experience','business-intelligence')),
 skill_version text NOT NULL CHECK(skill_version='1.0.0'),
 manifest_hash char(64) NOT NULL CHECK(manifest_hash ~ '^[a-f0-9]{64}$'),
 rule_id bigint,version_id bigint,state_id bigint,
 params_hash char(64) NOT NULL CHECK(params_hash ~ '^[a-f0-9]{64}$'),
 snapshot jsonb NOT NULL CHECK(jsonb_typeof(snapshot)='object' AND snapshot ?& ARRAY['partial','metrics'] AND snapshot->'partial'='false'::jsonb AND jsonb_typeof(snapshot->'metrics')='object' AND octet_length(snapshot::text)<=8192),
 snapshot_hash char(64) NOT NULL CHECK(snapshot_hash ~ '^[a-f0-9]{64}$'),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 expires_at timestamptz GENERATED ALWAYS AS (((created_at AT TIME ZONE 'UTC') + interval '900 seconds') AT TIME ZONE 'UTC') STORED,
 UNIQUE(id,owner_id),UNIQUE(owner_id,request_key),
 FOREIGN KEY(rule_id,owner_id) REFERENCES core.automation_rules(id,owner_id),
 FOREIGN KEY(version_id,owner_id,rule_id) REFERENCES core.automation_rule_versions(id,owner_id,rule_id),
 FOREIGN KEY(state_id,owner_id,rule_id) REFERENCES core.automation_rule_events(id,owner_id,rule_id),
 CHECK((rule_id IS NULL AND version_id IS NULL AND state_id IS NULL) OR (rule_id IS NOT NULL AND version_id IS NOT NULL AND state_id IS NOT NULL))
);
CREATE TABLE core.automation_run_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,run_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('approved','executed','cancelled','stale','resolved')),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(owner_id,request_key),UNIQUE(run_id,kind),
 FOREIGN KEY(run_id,owner_id) REFERENCES core.automation_runs(id,owner_id)
);
CREATE TABLE core.automation_tasks (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,run_id bigint NOT NULL UNIQUE,
 created_at timestamptz NOT NULL DEFAULT now(),FOREIGN KEY(run_id,owner_id) REFERENCES core.automation_runs(id,owner_id)
);
CREATE INDEX automation_run_owner_page ON core.automation_runs(owner_id,id);
CREATE INDEX automation_rule_owner_page ON core.automation_rules(owner_id,id);
CREATE INDEX automation_rule_state_latest ON core.automation_rule_events(rule_id,id DESC);
CREATE INDEX automation_run_state_latest ON core.automation_run_events(run_id,id DESC);
CREATE FUNCTION core.automation_fresh(r core.automation_runs) RETURNS boolean LANGUAGE sql STABLE SET search_path=pg_catalog,core AS $$
 SELECT coalesce(($1).expires_at>statement_timestamp() AND (($1).rule_id IS NULL OR
 (($1).version_id=(SELECT id FROM core.automation_rule_versions WHERE rule_id=($1).rule_id ORDER BY version DESC LIMIT 1)
 AND ($1).state_id=(SELECT id FROM core.automation_rule_events WHERE rule_id=($1).rule_id ORDER BY id DESC LIMIT 1)
 AND EXISTS(SELECT 1 FROM core.automation_rule_events WHERE id=($1).state_id AND kind='enabled'))),false)
$$;
CREATE FUNCTION core.automation_validate() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,core AS $$
DECLARE
 r core.automation_runs%ROWTYPE; v core.automation_rule_versions%ROWTYPE; prev text; metric_value numeric; last_id bigint;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('automation-skills:v1',0));
 IF NOT EXISTS(SELECT 1 FROM core.service_area s JOIN core.users u ON u.id=s.owner_id JOIN core.roles rr ON rr.id=u.role_id WHERE s.singleton AND s.owner_id=NEW.owner_id AND u.active AND rr.name='owner') THEN
  RAISE EXCEPTION 'Automation owner scope' USING ERRCODE='23514';
 END IF;
 IF TG_TABLE_NAME='automation_rules' THEN
  IF (SELECT count(*) FROM core.automation_rules WHERE owner_id=NEW.owner_id)>=50 THEN RAISE EXCEPTION 'Rule limit' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='automation_rule_versions' THEN
  IF NEW.version<>coalesce((SELECT max(version) FROM core.automation_rule_versions WHERE rule_id=NEW.rule_id),0)+1 THEN RAISE EXCEPTION 'Version sequence' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='automation_rule_events' THEN
  SELECT id INTO last_id FROM core.automation_rule_versions WHERE rule_id=NEW.rule_id ORDER BY version DESC LIMIT 1;
  SELECT kind INTO prev FROM core.automation_rule_events WHERE rule_id=NEW.rule_id ORDER BY id DESC LIMIT 1;
  IF last_id IS DISTINCT FROM NEW.version_id OR coalesce(prev,'disabled')=NEW.kind THEN RAISE EXCEPTION 'Rule transition' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='automation_runs' THEN
  IF NEW.rule_id IS NOT NULL THEN
   SELECT * INTO v FROM core.automation_rule_versions WHERE id=NEW.version_id AND owner_id=NEW.owner_id AND rule_id=NEW.rule_id;
   IF NOT FOUND OR v.skill<>NEW.skill OR v.manifest_hash<>NEW.manifest_hash
    OR v.id IS DISTINCT FROM (SELECT id FROM core.automation_rule_versions WHERE rule_id=NEW.rule_id ORDER BY version DESC LIMIT 1)
    OR NEW.state_id IS DISTINCT FROM (SELECT id FROM core.automation_rule_events WHERE rule_id=NEW.rule_id ORDER BY id DESC LIMIT 1)
    OR NOT EXISTS(SELECT 1 FROM core.automation_rule_events WHERE id=NEW.state_id AND kind='enabled') THEN RAISE EXCEPTION 'Inactive rule' USING ERRCODE='23514'; END IF;
   IF jsonb_typeof(NEW.snapshot->'metrics'->v.metric) IS DISTINCT FROM 'number' THEN RAISE EXCEPTION 'Missing metric' USING ERRCODE='23514'; END IF;
   metric_value=(NEW.snapshot->'metrics'->>v.metric)::numeric;
   IF trunc(metric_value)<>metric_value OR NOT (CASE v.operator WHEN 'gte' THEN metric_value>=v.threshold WHEN 'gt' THEN metric_value>v.threshold WHEN 'lte' THEN metric_value<=v.threshold WHEN 'lt' THEN metric_value<v.threshold WHEN 'eq' THEN metric_value=v.threshold ELSE false END) THEN RAISE EXCEPTION 'Rule not matched' USING ERRCODE='23514'; END IF;
  END IF;
 ELSE
  SELECT * INTO r FROM core.automation_runs WHERE id=NEW.run_id AND owner_id=NEW.owner_id;
  IF NOT FOUND THEN RAISE EXCEPTION 'Unknown run' USING ERRCODE='23514'; END IF;
  SELECT kind INTO prev FROM core.automation_run_events WHERE run_id=r.id ORDER BY id DESC LIMIT 1;
  prev=coalesce(prev,'prepared');
  IF TG_TABLE_NAME='automation_tasks' THEN
   IF prev<>'approved' OR NOT core.automation_fresh(r) THEN RAISE EXCEPTION 'Task requires fresh approval' USING ERRCODE='23514'; END IF;
  ELSIF NOT (
    (NEW.kind='approved' AND prev='prepared' AND core.automation_fresh(r)) OR
    (NEW.kind='executed' AND prev='approved' AND core.automation_fresh(r) AND EXISTS(SELECT 1 FROM core.automation_tasks WHERE run_id=r.id)) OR
    (NEW.kind IN ('cancelled','stale') AND prev IN ('prepared','approved') AND NOT EXISTS(SELECT 1 FROM core.automation_tasks WHERE run_id=r.id)) OR
    (NEW.kind='resolved' AND prev='executed' AND EXISTS(SELECT 1 FROM core.automation_tasks WHERE run_id=r.id))
   ) THEN RAISE EXCEPTION 'Invalid run transition' USING ERRCODE='23514'; END IF;
 END IF;
 RETURN NEW;
END $$;
DO $$
DECLARE t text;
BEGIN
 FOREACH t IN ARRAY ARRAY['rules','rule_versions','rule_events','runs','run_events','tasks'] LOOP
  EXECUTE format('CREATE TRIGGER automation_validate BEFORE INSERT ON core.%I FOR EACH ROW EXECUTE FUNCTION core.automation_validate()','automation_'||t);
  EXECUTE format('CREATE TRIGGER automation_immutable BEFORE UPDATE OR DELETE ON core.%I FOR EACH ROW EXECUTE FUNCTION core.home_immutable()','automation_'||t);
  EXECUTE format('GRANT SELECT ON core.%I TO core_runtime,core_backup','automation_'||t);
  EXECUTE format('GRANT USAGE ON SEQUENCE core.%I TO core_runtime','automation_'||t||'_id_seq');
  EXECUTE format('GRANT SELECT ON SEQUENCE core.%I TO core_backup','automation_'||t||'_id_seq');
 END LOOP;
END $$;
GRANT INSERT(owner_id,name,request_key,payload_hash) ON core.automation_rules TO core_runtime;
GRANT INSERT(owner_id,rule_id,version,skill,metric,operator,threshold,params,manifest_hash,request_key,payload_hash) ON core.automation_rule_versions TO core_runtime;
GRANT INSERT(owner_id,rule_id,version_id,kind,request_key,payload_hash) ON core.automation_rule_events TO core_runtime;
GRANT INSERT(owner_id,skill,skill_version,manifest_hash,rule_id,version_id,state_id,params_hash,snapshot,snapshot_hash,request_key,payload_hash) ON core.automation_runs TO core_runtime;
GRANT INSERT(owner_id,run_id,kind,request_key,payload_hash) ON core.automation_run_events TO core_runtime;
GRANT INSERT(owner_id,run_id) ON core.automation_tasks TO core_runtime;
