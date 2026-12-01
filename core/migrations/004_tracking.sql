-- Disposable laboratory only. Never apply to production without separate approval.
CREATE TABLE core.tracking_sessions (
 job_id bigint PRIMARY KEY REFERENCES core.jobs(id), owner_id bigint NOT NULL REFERENCES core.users(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL CHECK(ends_at>starts_at),
 cleaner_hash char(64) NOT NULL UNIQUE, customer_hash char(64) NOT NULL UNIQUE,
 status text NOT NULL DEFAULT 'scheduled' CHECK(status IN ('scheduled','en_route','arrived','in_progress','completed','stopped')),
 dest_lat double precision NOT NULL CHECK(dest_lat BETWEEN -90 AND 90),
 dest_lon double precision NOT NULL CHECK(dest_lon BETWEEN -180 AND 180),
 lat double precision CHECK(lat BETWEEN -90 AND 90), lon double precision CHECK(lon BETWEEN -180 AND 180),
 accuracy double precision CHECK(accuracy BETWEEN 0 AND 100), fix_at timestamptz, updated_at timestamptz NOT NULL DEFAULT now(),
 CHECK((lat IS NULL)=(lon IS NULL) AND (lat IS NULL)=(fix_at IS NULL) AND (lat IS NULL)=(accuracy IS NULL))
);
GRANT SELECT ON core.tracking_sessions TO core_runtime,core_backup;
GRANT INSERT ON core.tracking_sessions TO core_runtime;
GRANT UPDATE(status,lat,lon,accuracy,fix_at,updated_at) ON core.tracking_sessions TO core_runtime;
