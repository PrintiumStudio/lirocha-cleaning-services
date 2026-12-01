-- Stage 10D: isolated proposals only; no change to legacy jobs/schedules.
CREATE TABLE core.booking_capacity (
 owner_id bigint NOT NULL REFERENCES core.users(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 revision integer NOT NULL CHECK(revision BETWEEN 1 AND 1000000),
 config jsonb NOT NULL CHECK(jsonb_typeof(config)='object' AND octet_length(config::text)<=4096),
 created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(owner_id,team_id,revision)
);
CREATE TABLE core.booking_series (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 quote_id bigint NOT NULL REFERENCES core.smart_quotes(id),
 property_id bigint NOT NULL REFERENCES core.home_properties(id),
 team_id bigint NOT NULL,
 capacity_revision integer NOT NULL,
 request_key uuid NOT NULL,
 supersedes bigint REFERENCES core.booking_series(id),
 snapshot jsonb NOT NULL CHECK(jsonb_typeof(snapshot)='object' AND octet_length(snapshot::text)<=16384),
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(owner_id,team_id,capacity_revision) REFERENCES core.booking_capacity(owner_id,team_id,revision),
 UNIQUE(owner_id,request_key),
 UNIQUE(supersedes)
);
CREATE TABLE core.booking_slots (
 series_id bigint NOT NULL REFERENCES core.booking_series(id),
 ordinal integer NOT NULL CHECK(ordinal BETWEEN 1 AND 12),
 starts_at timestamptz NOT NULL,
 ends_at timestamptz NOT NULL,
 occupied_from timestamptz NOT NULL,
 occupied_until timestamptz NOT NULL,
 PRIMARY KEY(series_id,ordinal),
 CHECK(occupied_from<=starts_at AND starts_at<ends_at AND ends_at<=occupied_until)
);
CREATE INDEX booking_slots_interval ON core.booking_slots(occupied_from,occupied_until);
CREATE INDEX booking_series_scope ON core.booking_series(owner_id,property_id,id);
CREATE TABLE core.booking_cancellations (
 series_id bigint PRIMARY KEY REFERENCES core.booking_series(id),
 author_id bigint NOT NULL REFERENCES core.users(id),
 reason text NOT NULL CHECK(reason IN ('cancelled','rescheduled','substituted')),
 created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TRIGGER booking_capacity_immutable BEFORE UPDATE OR DELETE ON core.booking_capacity FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER booking_series_immutable BEFORE UPDATE OR DELETE ON core.booking_series FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER booking_slots_immutable BEFORE UPDATE OR DELETE ON core.booking_slots FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER booking_cancellations_immutable BEFORE UPDATE OR DELETE ON core.booking_cancellations FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.booking_capacity,core.booking_series,core.booking_slots,core.booking_cancellations TO core_runtime,core_backup;
GRANT INSERT(owner_id,team_id,revision,config) ON core.booking_capacity TO core_runtime;
GRANT INSERT(owner_id,quote_id,property_id,team_id,capacity_revision,request_key,supersedes,snapshot) ON core.booking_series TO core_runtime;
GRANT INSERT(series_id,ordinal,starts_at,ends_at,occupied_from,occupied_until) ON core.booking_slots TO core_runtime;
GRANT INSERT(series_id,author_id,reason) ON core.booking_cancellations TO core_runtime;
GRANT USAGE ON SEQUENCE core.booking_series_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.booking_series_id_seq TO core_backup;
