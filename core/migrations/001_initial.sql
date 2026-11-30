CREATE TABLE core.clients (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, name varchar(120) NOT NULL, email varchar(254), phone varchar(40),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.leads (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, client_id bigint REFERENCES core.clients(id),
 source varchar(30) NOT NULL DEFAULT 'lab', status varchar(20) NOT NULL DEFAULT 'new' CHECK(status IN ('new','contacted','converted','closed')),
 name varchar(120) NOT NULL, email varchar(254) NOT NULL, phone varchar(40) NOT NULL, city varchar(80) NOT NULL, service varchar(120) NOT NULL, message varchar(3000) NOT NULL DEFAULT '',
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX leads_status_created ON core.leads(status,created_at);
CREATE TABLE core.pricing_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, version integer UNIQUE NOT NULL CHECK(version>0), config_json jsonb NOT NULL CHECK(jsonb_typeof(config_json)='object'),
 checksum char(64) NOT NULL CHECK(checksum ~ '^[a-f0-9]{64}$'), status varchar(12) NOT NULL CHECK(status IN ('draft','published')), published_at timestamptz,
 CHECK ((status='published')=(published_at IS NOT NULL))
);
CREATE FUNCTION core.protect_pricing() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF OLD.status='published' THEN RAISE EXCEPTION 'Published pricing is immutable'; END IF;
 IF TG_OP='DELETE' THEN RETURN OLD; END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER immutable_pricing BEFORE UPDATE OR DELETE ON core.pricing_versions FOR EACH ROW EXECUTE FUNCTION core.protect_pricing();
CREATE TABLE core.estimates (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, lead_id bigint REFERENCES core.leads(id), client_id bigint REFERENCES core.clients(id),
 pricing_version_id bigint NOT NULL REFERENCES core.pricing_versions(id), city varchar(80) NOT NULL, service varchar(120) NOT NULL, frequency varchar(30) NOT NULL,
 total_cents bigint NOT NULL CHECK(total_cents>=0), labor_minutes numeric(12,4) NOT NULL CHECK(labor_minutes>=0),
 status varchar(20) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','requested','accepted','declined','expired')), created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.estimate_rooms (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, estimate_id bigint NOT NULL REFERENCES core.estimates(id),
 room_type varchar(15) NOT NULL CHECK(room_type IN ('bedroom','bath','kitchen','living','dining','office','laundry','hall')),
 size char(1) NOT NULL CHECK(size IN ('S','M','L')), heavy boolean NOT NULL DEFAULT false, quantity integer NOT NULL CHECK(quantity>0 AND quantity<=100), position integer NOT NULL CHECK(position>=0), UNIQUE(estimate_id,position)
);
CREATE TABLE core.jobs (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, estimate_id bigint REFERENCES core.estimates(id), client_id bigint NOT NULL REFERENCES core.clients(id),
 status varchar(20) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','scheduled','active','completed','cancelled')), created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.schedules (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, job_id bigint NOT NULL REFERENCES core.jobs(id),
 starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL CHECK(ends_at>starts_at), timezone varchar(80) NOT NULL
);
CREATE INDEX schedules_starts ON core.schedules(starts_at);
CREATE TABLE core.roles (id smallint PRIMARY KEY, name varchar(20) UNIQUE NOT NULL CHECK(name IN ('owner','staff','viewer')));
INSERT INTO core.roles VALUES (1,'owner'),(2,'staff'),(3,'viewer');
CREATE TABLE core.users (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, role_id smallint NOT NULL REFERENCES core.roles(id),
 email varchar(254) UNIQUE NOT NULL CHECK(email=lower(email)), password_hash text NOT NULL, active boolean NOT NULL DEFAULT true, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.auth_sessions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, user_id bigint NOT NULL REFERENCES core.users(id), token_hash char(64) UNIQUE NOT NULL, expires_at timestamptz NOT NULL, revoked_at timestamptz
);
CREATE INDEX auth_sessions_expiry ON core.auth_sessions(expires_at);
CREATE TABLE core.login_attempts (account_hash char(64) PRIMARY KEY, failures integer NOT NULL CHECK(failures>=0), window_start timestamptz NOT NULL DEFAULT now());
CREATE TABLE core.audit_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, actor_id bigint REFERENCES core.users(id), action varchar(40) NOT NULL, entity_type varchar(30) NOT NULL, entity_id bigint,
 outcome varchar(20) NOT NULL CHECK(outcome IN ('success','denied','failed')), created_at timestamptz NOT NULL DEFAULT now(), safe_metadata jsonb NOT NULL DEFAULT '{}'::jsonb
);
CREATE INDEX audit_created ON core.audit_events(created_at);
GRANT USAGE ON SCHEMA core TO core_runtime,core_backup;
GRANT SELECT ON core.roles,core.users,core.leads,core.pricing_versions,core.auth_sessions,core.login_attempts TO core_runtime;
GRANT INSERT ON core.leads,core.auth_sessions,core.login_attempts,core.audit_events TO core_runtime;
GRANT UPDATE (revoked_at) ON core.auth_sessions TO core_runtime;
GRANT UPDATE (failures,window_start) ON core.login_attempts TO core_runtime;
GRANT USAGE ON SEQUENCE core.leads_id_seq,core.auth_sessions_id_seq,core.audit_events_id_seq TO core_runtime;
GRANT SELECT ON ALL TABLES IN SCHEMA core TO core_backup;
GRANT SELECT ON ALL SEQUENCES IN SCHEMA core TO core_backup;
