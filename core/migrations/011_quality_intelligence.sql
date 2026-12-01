-- 10G: isolated synthetic laboratory only. No real photos or customer data.
CREATE TABLE core.quality_inspections (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 job_id bigint NOT NULL REFERENCES core.jobs(id),
 client_id bigint NOT NULL REFERENCES core.clients(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 assignment_id bigint NOT NULL REFERENCES core.job_assignments(id),
 assignment_updated_at timestamptz NOT NULL,
 schedule_id bigint NOT NULL REFERENCES core.schedules(id),
 starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL CHECK(ends_at>starts_at),
 property_id bigint NOT NULL, property_revision integer NOT NULL,
 policy_version integer NOT NULL CHECK(policy_version=1),
 checklist jsonb NOT NULL CHECK(jsonb_typeof(checklist)='array' AND jsonb_array_length(checklist) BETWEEN 1 AND 200 AND octet_length(checklist::text)<=65536),
 request_key uuid NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(property_id,property_revision) REFERENCES core.home_revisions(property_id,revision),
 UNIQUE(owner_id,job_id), UNIQUE(owner_id,request_key)
);
CREATE INDEX quality_inspections_client ON core.quality_inspections(owner_id,client_id,id);
CREATE INDEX quality_inspections_team ON core.quality_inspections(owner_id,team_id,id);
CREATE TABLE core.quality_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 inspection_id bigint NOT NULL REFERENCES core.quality_inspections(id),
 actor_kind text NOT NULL CHECK(actor_kind IN ('owner','professional','customer')),
 actor_id bigint NOT NULL CHECK(actor_id>0),
 request_key uuid NOT NULL,
 kind text NOT NULL CHECK(kind IN ('self_check','assess','claim','verify','finalize','reopen','publish','consent','withdraw','feedback','evidence')),
 item_key varchar(80),
 data jsonb NOT NULL CHECK(jsonb_typeof(data)='object' AND octet_length(data::text)<=4096),
 payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(inspection_id,actor_kind,actor_id,request_key)
);
CREATE INDEX quality_events_inspection ON core.quality_events(inspection_id,id);
CREATE TRIGGER quality_inspections_immutable BEFORE UPDATE OR DELETE ON core.quality_inspections FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER quality_events_immutable BEFORE UPDATE OR DELETE ON core.quality_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.quality_inspections,core.quality_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,job_id,client_id,team_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,property_id,property_revision,policy_version,checklist,request_key) ON core.quality_inspections TO core_runtime;
GRANT INSERT(inspection_id,actor_kind,actor_id,request_key,kind,item_key,data,payload_hash) ON core.quality_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.quality_inspections_id_seq,core.quality_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.quality_inspections_id_seq,core.quality_events_id_seq TO core_backup;
