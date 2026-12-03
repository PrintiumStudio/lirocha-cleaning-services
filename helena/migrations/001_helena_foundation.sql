BEGIN;
CREATE ROLE helena_runtime LOGIN PASSWORD :'runtime_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
REVOKE ALL ON DATABASE helena_lab FROM PUBLIC;
GRANT CONNECT ON DATABASE helena_lab TO helena_runtime;
CREATE SCHEMA helena;
REVOKE ALL ON SCHEMA helena FROM PUBLIC;
GRANT USAGE ON SCHEMA helena TO helena_runtime;
CREATE TABLE helena.helena_profiles(id text PRIMARY KEY CHECK(id='cleaning'),enabled boolean NOT NULL DEFAULT true);
CREATE TABLE helena.helena_providers(id text PRIMARY KEY CHECK(id='fixture'),enabled boolean NOT NULL DEFAULT true);
CREATE TABLE helena.helena_settings(
 singleton boolean PRIMARY KEY DEFAULT true CHECK(singleton),
 tenant_id uuid UNIQUE NOT NULL, revision integer NOT NULL CHECK(revision>0),
 enabled boolean NOT NULL DEFAULT false, kill_switch boolean NOT NULL DEFAULT true,
 profile_id text NOT NULL REFERENCES helena.helena_profiles(id),
 provider_id text NOT NULL REFERENCES helena.helena_providers(id),
 minute_limit integer NOT NULL CHECK(minute_limit BETWEEN 1 AND 60),
 day_limit integer NOT NULL CHECK(day_limit BETWEEN 1 AND 10000)
);
CREATE TABLE helena.helena_permissions(
 role text NOT NULL CHECK(role IN ('owner','staff','viewer')),
 intent text NOT NULL CHECK(intent IN ('cleaning.help','cleaning.safety','skill.preview')),
 allowed boolean NOT NULL, PRIMARY KEY(role,intent),
 CHECK(role='owner' OR intent<>'skill.preview' OR NOT allowed)
);
CREATE TABLE helena.helena_requests(
 id uuid PRIMARY KEY, actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),
 role text NOT NULL, intent text NOT NULL, locale text NOT NULL CHECK(locale IN ('en-US','pt-BR','es-US')),
 revision integer NOT NULL CHECK(revision>0),
 code text NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 UNIQUE(id,actor_id), FOREIGN KEY(role,intent) REFERENCES helena.helena_permissions(role,intent),
 CHECK((intent='cleaning.help' AND code='help_fixture') OR (intent='cleaning.safety' AND code='safety_handoff') OR (intent='skill.preview' AND code='preview_contract_only'))
);
CREATE TABLE helena.helena_audit_events(
 request_id uuid PRIMARY KEY REFERENCES helena.helena_requests(id),event text NOT NULL CHECK(event='fixture_completed'),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE TABLE helena.helena_evaluations(
 request_id uuid PRIMARY KEY REFERENCES helena.helena_requests(id),verdict text NOT NULL CHECK(verdict='contract_valid'),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp()
);
CREATE TABLE helena.helena_usage(
 request_id uuid PRIMARY KEY,actor_id bigint NOT NULL,units integer NOT NULL CHECK(units=1),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 FOREIGN KEY(request_id,actor_id) REFERENCES helena.helena_requests(id,actor_id)
);
CREATE INDEX helena_usage_actor_time ON helena.helena_usage(actor_id,created_at);
CREATE INDEX helena_usage_time ON helena.helena_usage(created_at);
INSERT INTO helena.helena_profiles(id) VALUES ('cleaning');
INSERT INTO helena.helena_providers(id) VALUES ('fixture');
INSERT INTO helena.helena_settings(tenant_id,revision,profile_id,provider_id,minute_limit,day_limit)
 VALUES (:'tenant_id',1,'cleaning','fixture',4,30);
INSERT INTO helena.helena_permissions(role,intent,allowed) VALUES
 ('owner','cleaning.help',true),('owner','cleaning.safety',true),('owner','skill.preview',true),
 ('staff','cleaning.help',true),('staff','cleaning.safety',true),('viewer','cleaning.help',false);
REVOKE ALL ON ALL TABLES IN SCHEMA helena FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA helena TO helena_runtime;
GRANT INSERT(id,actor_id,role,intent,locale,revision,code) ON helena.helena_requests TO helena_runtime;
GRANT INSERT(request_id,event) ON helena.helena_audit_events TO helena_runtime;
GRANT INSERT(request_id,verdict) ON helena.helena_evaluations TO helena_runtime;
GRANT INSERT(request_id,actor_id,units) ON helena.helena_usage TO helena_runtime;
COMMIT;
