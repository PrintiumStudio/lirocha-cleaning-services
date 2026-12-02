CREATE SCHEMA platform AUTHORIZATION platform_admin;
REVOKE ALL ON SCHEMA platform FROM PUBLIC;
CREATE TABLE platform.organizations(id uuid PRIMARY KEY,slug text UNIQUE NOT NULL CHECK(slug~'^[a-z][a-z0-9-]{2,39}$'),name text NOT NULL CHECK(length(name) BETWEEN 2 AND 80),segment text NOT NULL CHECK(segment IN ('cleaning','painting','construction','framing','epoxy','landscape')),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.organization_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,organization_id uuid NOT NULL REFERENCES platform.organizations(id),version integer NOT NULL CHECK(version>0),state text NOT NULL CHECK(state IN ('pending','active','suspended','archived')),UNIQUE(organization_id,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.plans(id text PRIMARY KEY CHECK(id~'^[a-z][a-z0-9-]{2,39}$'),name text NOT NULL CHECK(length(name) BETWEEN 2 AND 80),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.plan_versions(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,plan_id text NOT NULL REFERENCES platform.plans(id),version integer NOT NULL CHECK(version>0),seats integer NOT NULL CHECK(seats BETWEEN 1 AND 250),price_cents integer CHECK(price_cents BETWEEN 0 AND 100000000),module_count integer NOT NULL CHECK(module_count BETWEEN 1 AND 18),UNIQUE(plan_id,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.plan_modules(version_id bigint NOT NULL REFERENCES platform.plan_versions(id),module text NOT NULL CHECK(module IN ('crm','home-dna','quote','booking','logistics','coverage','tracking','customer-portal','professional-portal','quality','finance','governance','inventory','academy','airbnb','enterprise','automation','smart-ai')),PRIMARY KEY(version_id,module));
CREATE TABLE platform.licenses(id uuid PRIMARY KEY,organization_id uuid NOT NULL REFERENCES platform.organizations(id),plan_version_id bigint NOT NULL REFERENCES platform.plan_versions(id),kind text NOT NULL CHECK(kind IN ('trial','term')),starts_at timestamptz NOT NULL,ends_at timestamptz NOT NULL CHECK(ends_at>starts_at),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.license_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,license_id uuid NOT NULL REFERENCES platform.licenses(id),version integer NOT NULL CHECK(version>0),state text NOT NULL CHECK(state IN ('active','suspended','revoked')),UNIQUE(license_id,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.branding_versions(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,organization_id uuid NOT NULL REFERENCES platform.organizations(id),version integer NOT NULL CHECK(version>0),name text NOT NULL CHECK(length(name) BETWEEN 2 AND 80),tagline text NOT NULL CHECK(length(tagline)<=100),primary_color char(7) NOT NULL CHECK(primary_color~'^#[0-9a-fA-F]{6}$'),accent_color char(7) NOT NULL CHECK(accent_color~'^#[0-9a-fA-F]{6}$'),monogram text NOT NULL CHECK(monogram~'^[A-Z0-9]{1,4}$'),UNIQUE(organization_id,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.module_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,organization_id uuid NOT NULL REFERENCES platform.organizations(id),module text NOT NULL CHECK(module IN ('crm','home-dna','quote','booking','logistics','coverage','tracking','customer-portal','professional-portal','quality','finance','governance','inventory','academy','airbnb','enterprise','automation','smart-ai')),version integer NOT NULL CHECK(version>0),enabled boolean NOT NULL,UNIQUE(organization_id,module,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.provision_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,organization_id uuid NOT NULL REFERENCES platform.organizations(id),version integer NOT NULL CHECK(version>0),state text NOT NULL CHECK(state IN ('pending','verified','ready','failed')),manifest_hash char(64) CHECK(manifest_hash~'^[a-f0-9]{64}$'),UNIQUE(organization_id,version),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.platform_users(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,email text UNIQUE NOT NULL CHECK(email=lower(email)),password_hash text NOT NULL,role text NOT NULL CHECK(role IN ('admin','auditor')),active boolean NOT NULL DEFAULT true);
CREATE TABLE platform.platform_sessions(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,user_id bigint NOT NULL REFERENCES platform.platform_users(id),token_hash char(64) UNIQUE NOT NULL,expires_at timestamptz NOT NULL,revoked_at timestamptz);
CREATE TABLE platform.platform_login_attempts(account_hash char(64) PRIMARY KEY,failures integer NOT NULL CHECK(failures>=0),window_start timestamptz NOT NULL DEFAULT now());
CREATE TABLE platform.platform_audit_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,actor_id bigint REFERENCES platform.platform_users(id),action text NOT NULL CHECK(action~'^[a-z/-]{1,50}$'),entity text NOT NULL CHECK(length(entity)<=80),request_key uuid UNIQUE,payload_hash char(64),result jsonb NOT NULL DEFAULT '{}'::jsonb CHECK(jsonb_typeof(result)='object' AND octet_length(result::text)<=8192),created_at timestamptz NOT NULL DEFAULT clock_timestamp());
CREATE TABLE platform.tenant_guard_roles(role_name name PRIMARY KEY,organization_id uuid UNIQUE NOT NULL REFERENCES platform.organizations(id));
CREATE FUNCTION platform.immutable() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Immutable platform record' USING ERRCODE='23514'; END $$;
DO $$ DECLARE t text; BEGIN FOREACH t IN ARRAY ARRAY['organizations','organization_events','plans','plan_versions','plan_modules','licenses','license_events','branding_versions','module_events','provision_events','platform_audit_events','tenant_guard_roles'] LOOP EXECUTE format('CREATE TRIGGER immutable BEFORE UPDATE OR DELETE ON platform.%I FOR EACH ROW EXECUTE FUNCTION platform.immutable()',t); END LOOP; END $$;
CREATE FUNCTION platform.validate_event() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,platform AS $$
DECLARE prior integer; old_state text; old_enabled boolean;
BEGIN
 IF TG_TABLE_NAME='organization_events' THEN
  PERFORM pg_advisory_xact_lock(hashtextextended(NEW.organization_id::text,0));
  SELECT version,state INTO prior,old_state FROM platform.organization_events WHERE organization_id=NEW.organization_id ORDER BY version DESC LIMIT 1;
  IF NEW.version<>coalesce(prior,0)+1 OR ((old_state IS NULL AND NEW.state='pending') OR (old_state='pending' AND NEW.state IN ('active','archived')) OR (old_state='active' AND NEW.state IN ('suspended','archived')) OR (old_state='suspended' AND NEW.state IN ('active','archived'))) IS NOT TRUE THEN RAISE EXCEPTION 'Invalid organization transition' USING ERRCODE='23514'; END IF;
  IF NEW.state='active' AND NOT EXISTS(SELECT 1 FROM platform.organizations o WHERE o.id=NEW.organization_id AND o.segment='cleaning' AND (SELECT state FROM platform.provision_events WHERE organization_id=o.id ORDER BY version DESC LIMIT 1)='ready') THEN RAISE EXCEPTION 'Organization not provisioned' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='license_events' THEN
  PERFORM pg_advisory_xact_lock(hashtextextended(NEW.license_id::text,0));
  SELECT version,state INTO prior,old_state FROM platform.license_events WHERE license_id=NEW.license_id ORDER BY version DESC LIMIT 1;
  IF NEW.version<>coalesce(prior,0)+1 OR ((old_state IS NULL AND NEW.state='active') OR (old_state='active' AND NEW.state IN ('suspended','revoked')) OR (old_state='suspended' AND NEW.state IN ('active','revoked'))) IS NOT TRUE THEN RAISE EXCEPTION 'Invalid license transition' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='provision_events' THEN
  SELECT version,state INTO prior,old_state FROM platform.provision_events WHERE organization_id=NEW.organization_id ORDER BY version DESC LIMIT 1;
  IF NEW.version<>coalesce(prior,0)+1 OR ((old_state IS NULL AND NEW.state='pending') OR (old_state='pending' AND NEW.state IN ('verified','failed')) OR (old_state='verified' AND NEW.state IN ('ready','failed'))) IS NOT TRUE OR (NEW.state IN ('verified','ready') AND NEW.manifest_hash IS NULL) THEN RAISE EXCEPTION 'Invalid provisioning transition' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='branding_versions' THEN
  SELECT max(version) INTO prior FROM platform.branding_versions WHERE organization_id=NEW.organization_id;
  IF NEW.version<>coalesce(prior,0)+1 THEN RAISE EXCEPTION 'Branding conflict' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='module_events' THEN
  SELECT version,enabled INTO prior,old_enabled FROM platform.module_events WHERE organization_id=NEW.organization_id AND module=NEW.module ORDER BY version DESC LIMIT 1;
  IF NEW.version<>coalesce(prior,0)+1 OR NEW.enabled=coalesce(old_enabled,true) THEN RAISE EXCEPTION 'Module conflict' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='plan_versions' THEN
  SELECT max(version) INTO prior FROM platform.plan_versions WHERE plan_id=NEW.plan_id;
  IF NEW.version<>coalesce(prior,0)+1 THEN RAISE EXCEPTION 'Plan version conflict' USING ERRCODE='23514'; END IF;
 END IF; RETURN NEW;
END $$;
DO $$ DECLARE t text; BEGIN FOREACH t IN ARRAY ARRAY['organization_events','license_events','provision_events','branding_versions','module_events','plan_versions'] LOOP EXECUTE format('CREATE TRIGGER validate_event BEFORE INSERT ON platform.%I FOR EACH ROW EXECUTE FUNCTION platform.validate_event()',t); END LOOP; END $$;
CREATE FUNCTION platform.check_plan_members() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE n integer; BEGIN
 SELECT count(*) INTO n FROM platform.plan_modules WHERE version_id=NEW.id;
 IF n<>NEW.module_count THEN RAISE EXCEPTION 'Incomplete plan' USING ERRCODE='23514'; END IF; RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER plan_complete AFTER INSERT ON platform.plan_versions DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION platform.check_plan_members();
CREATE FUNCTION platform.limit_plan_members() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN IF (SELECT count(*) FROM platform.plan_modules WHERE version_id=NEW.version_id)>=(SELECT module_count FROM platform.plan_versions WHERE id=NEW.version_id) THEN RAISE EXCEPTION 'Plan membership frozen' USING ERRCODE='23514'; END IF; RETURN NEW; END $$;
CREATE TRIGGER plan_members BEFORE INSERT ON platform.plan_modules FOR EACH ROW EXECUTE FUNCTION platform.limit_plan_members();
CREATE FUNCTION platform.nonoverlap_license() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,platform AS $nonoverlap$
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended(NEW.organization_id::text,0));
 IF NOT EXISTS(SELECT 1 FROM platform.organizations WHERE id=NEW.organization_id AND segment='cleaning') OR EXISTS(SELECT 1 FROM platform.licenses WHERE organization_id=NEW.organization_id AND starts_at<NEW.ends_at AND ends_at>NEW.starts_at) THEN RAISE EXCEPTION 'Overlapping or unsupported license' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END $nonoverlap$;
CREATE TRIGGER license_nonoverlap BEFORE INSERT ON platform.licenses FOR EACH ROW EXECUTE FUNCTION platform.nonoverlap_license();
CREATE FUNCTION platform.context_for(p uuid) RETURNS jsonb LANGUAGE sql STABLE SET search_path=pg_catalog,platform AS $$
 SELECT jsonb_build_object('organization_id',o.id,'slug',o.slug,'segment',o.segment,'state',e.state,'organization_version',e.version,'provision_state',pr.state,'manifest_hash',pr.manifest_hash,'license_id',l.id,'license_state',le.state,'license_kind',l.kind,'starts_at',l.starts_at,'ends_at',l.ends_at,'plan_version_id',pv.id,'seats',pv.seats,'plan_id',pv.plan_id,
 'licensed_modules',coalesce((SELECT jsonb_agg(module ORDER BY module) FROM platform.plan_modules WHERE version_id=pv.id),'[]'::jsonb),
 'disabled_modules',coalesce((SELECT jsonb_agg(module ORDER BY module) FROM (SELECT DISTINCT ON(module) module,enabled FROM platform.module_events WHERE organization_id=o.id ORDER BY module,version DESC) m WHERE NOT m.enabled),'[]'::jsonb),
 'branding',jsonb_build_object('version',coalesce(b.version,0),'name',coalesce(b.name,o.name),'tagline',coalesce(b.tagline,''),'primary',coalesce(b.primary_color,'#081d70'),'accent',coalesce(b.accent_color,'#166534'),'monogram',coalesce(b.monogram,'S')))
 FROM platform.organizations o
 LEFT JOIN LATERAL (SELECT state,version FROM platform.organization_events WHERE organization_id=o.id ORDER BY version DESC LIMIT 1)e ON true
 LEFT JOIN LATERAL (SELECT state,manifest_hash FROM platform.provision_events WHERE organization_id=o.id ORDER BY version DESC LIMIT 1)pr ON true
 LEFT JOIN LATERAL (SELECT * FROM platform.licenses WHERE organization_id=o.id AND starts_at<=statement_timestamp() AND ends_at>statement_timestamp() ORDER BY starts_at DESC LIMIT 1)l ON true
 LEFT JOIN LATERAL (SELECT state FROM platform.license_events WHERE license_id=l.id ORDER BY version DESC LIMIT 1)le ON true
 LEFT JOIN platform.plan_versions pv ON pv.id=l.plan_version_id
 LEFT JOIN LATERAL (SELECT * FROM platform.branding_versions WHERE organization_id=o.id ORDER BY version DESC LIMIT 1)b ON true WHERE o.id=p
$$;
CREATE FUNCTION platform.tenant_context() RETURNS jsonb LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,platform AS $$
 SELECT platform.context_for(organization_id) FROM platform.tenant_guard_roles WHERE role_name=session_user
$$;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA platform FROM PUBLIC;
GRANT USAGE ON SCHEMA platform TO platform_runtime,platform_backup;
GRANT SELECT ON ALL TABLES IN SCHEMA platform TO platform_backup;
GRANT SELECT ON platform.organizations,platform.organization_events,platform.plans,platform.plan_versions,platform.plan_modules,platform.licenses,platform.license_events,platform.branding_versions,platform.module_events,platform.provision_events,platform.platform_users,platform.platform_sessions,platform.platform_login_attempts,platform.platform_audit_events TO platform_runtime;
GRANT INSERT ON platform.organizations,platform.organization_events,platform.plans,platform.plan_versions,platform.plan_modules,platform.licenses,platform.license_events,platform.branding_versions,platform.module_events,platform.platform_sessions,platform.platform_login_attempts,platform.platform_audit_events TO platform_runtime;
GRANT UPDATE(revoked_at) ON platform.platform_sessions TO platform_runtime;
GRANT UPDATE(failures,window_start) ON platform.platform_login_attempts TO platform_runtime;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA platform TO platform_runtime;
GRANT SELECT ON ALL SEQUENCES IN SCHEMA platform TO platform_backup;
GRANT EXECUTE ON FUNCTION platform.context_for(uuid),platform.validate_event(),platform.check_plan_members(),platform.limit_plan_members(),platform.immutable(),platform.nonoverlap_license() TO platform_runtime;
