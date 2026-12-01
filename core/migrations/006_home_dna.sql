-- Stage 10B: disposable lab only; additive identity, snapshots and ACL history.
CREATE TABLE core.home_properties (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 client_id bigint NOT NULL REFERENCES core.clients(id),
 owner_id bigint NOT NULL REFERENCES core.users(id),
 request_key uuid NOT NULL,
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(owner_id,request_key)
);
CREATE INDEX home_properties_owner_client ON core.home_properties(owner_id,client_id,id);
CREATE TABLE core.home_revisions (
 property_id bigint NOT NULL REFERENCES core.home_properties(id),
 revision integer NOT NULL CHECK(revision BETWEEN 1 AND 1000000),
 author_id bigint NOT NULL REFERENCES core.users(id),
 profile jsonb NOT NULL CHECK(jsonb_typeof(profile)='object' AND octet_length(profile::text)<=16384),
 created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(property_id,revision)
);
CREATE TABLE core.home_access_events (
 property_id bigint NOT NULL REFERENCES core.home_properties(id),
 staff_id bigint NOT NULL REFERENCES core.users(id),
 revision integer NOT NULL CHECK(revision BETWEEN 1 AND 1000000),
 allowed boolean NOT NULL,
 author_id bigint NOT NULL REFERENCES core.users(id),
 created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(property_id,staff_id,revision)
);
CREATE INDEX home_access_staff ON core.home_access_events(staff_id,property_id,revision DESC);
CREATE FUNCTION core.home_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 RAISE EXCEPTION 'Home DNA records are append-only';
END $$;
CREATE TRIGGER home_properties_immutable BEFORE UPDATE OR DELETE ON core.home_properties FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER home_revisions_immutable BEFORE UPDATE OR DELETE ON core.home_revisions FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER home_access_immutable BEFORE UPDATE OR DELETE ON core.home_access_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.home_properties,core.home_revisions,core.home_access_events TO core_runtime,core_backup;
GRANT INSERT (client_id,owner_id,request_key) ON core.home_properties TO core_runtime;
GRANT INSERT (property_id,revision,author_id,profile) ON core.home_revisions TO core_runtime;
GRANT INSERT (property_id,staff_id,revision,allowed,author_id) ON core.home_access_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.home_properties_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.home_properties_id_seq TO core_backup;
