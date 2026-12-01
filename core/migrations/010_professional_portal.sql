-- 10F: disposable lab only; separate professional identity and append-only evidence.
CREATE TABLE core.professional_accounts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 credential_hash char(64) UNIQUE NOT NULL CHECK(credential_hash ~ '^[a-f0-9]{64}$'),
 expires_at timestamptz NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,team_id)
);
CREATE TABLE core.professional_revocations (
 account_id bigint PRIMARY KEY REFERENCES core.professional_accounts(id),
 author_id bigint NOT NULL REFERENCES core.users(id), created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.professional_sessions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 account_id bigint NOT NULL REFERENCES core.professional_accounts(id),
 token_hash char(64) UNIQUE NOT NULL CHECK(token_hash ~ '^[a-f0-9]{64}$'),
 expires_at timestamptz NOT NULL, revoked_at timestamptz
);
CREATE INDEX professional_sessions_account ON core.professional_sessions(account_id);
CREATE TABLE core.professional_instructions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 job_id bigint NOT NULL REFERENCES core.jobs(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 assignment_id bigint NOT NULL REFERENCES core.job_assignments(id),
 assignment_updated_at timestamptz NOT NULL,
 schedule_id bigint NOT NULL REFERENCES core.schedules(id),
 starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL,
 property_id bigint NOT NULL, property_revision integer NOT NULL,
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(property_id,property_revision) REFERENCES core.home_revisions(property_id,revision)
);
CREATE INDEX professional_instructions_job ON core.professional_instructions(job_id,id DESC);
CREATE TABLE core.professional_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 account_id bigint NOT NULL, owner_id bigint NOT NULL, team_id bigint NOT NULL,
 job_id bigint REFERENCES core.jobs(id), assignment_id bigint REFERENCES core.job_assignments(id),
 assignment_updated_at timestamptz, schedule_id bigint REFERENCES core.schedules(id),
 starts_at timestamptz, ends_at timestamptz,
 request_key uuid NOT NULL,
 kind text NOT NULL CHECK(kind IN ('check_in','pause','resume','check_out','checklist','incident','availability','location_consent','location_withdraw')),
 observed_at bigint NOT NULL CHECK(observed_at>0),
 code text, available_from date, available_until date,
 payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(account_id,owner_id,team_id) REFERENCES core.professional_accounts(id,owner_id,team_id),
 UNIQUE(owner_id,team_id,request_key),
 CHECK((kind='availability' AND job_id IS NULL AND assignment_id IS NULL AND assignment_updated_at IS NULL AND schedule_id IS NULL AND starts_at IS NULL AND ends_at IS NULL AND available_from IS NOT NULL AND available_until>=available_from AND code IN ('available','unavailable')) OR
 (kind<>'availability' AND job_id IS NOT NULL AND assignment_id IS NOT NULL AND assignment_updated_at IS NOT NULL AND schedule_id IS NOT NULL AND starts_at IS NOT NULL AND ends_at>starts_at AND available_from IS NULL AND available_until IS NULL)),
 CHECK((kind IN ('checklist','incident','availability') AND code IS NOT NULL) OR (kind NOT IN ('checklist','incident','availability') AND code IS NULL))
);
CREATE INDEX professional_events_job ON core.professional_events(owner_id,team_id,job_id,id DESC);
CREATE TRIGGER professional_accounts_immutable BEFORE UPDATE OR DELETE ON core.professional_accounts FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER professional_revocations_immutable BEFORE UPDATE OR DELETE ON core.professional_revocations FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER professional_instructions_immutable BEFORE UPDATE OR DELETE ON core.professional_instructions FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER professional_events_immutable BEFORE UPDATE OR DELETE ON core.professional_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.professional_accounts,core.professional_revocations,core.professional_sessions,core.professional_instructions,core.professional_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,team_id,credential_hash,expires_at) ON core.professional_accounts TO core_runtime;
GRANT INSERT(account_id,author_id) ON core.professional_revocations TO core_runtime;
GRANT INSERT(account_id,token_hash,expires_at) ON core.professional_sessions TO core_runtime;
GRANT UPDATE(revoked_at) ON core.professional_sessions TO core_runtime;
GRANT INSERT(owner_id,job_id,team_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,property_id,property_revision) ON core.professional_instructions TO core_runtime;
GRANT INSERT(account_id,owner_id,team_id,job_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,request_key,kind,observed_at,code,available_from,available_until,payload_hash) ON core.professional_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.professional_accounts_id_seq,core.professional_sessions_id_seq,core.professional_instructions_id_seq,core.professional_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.professional_accounts_id_seq,core.professional_sessions_id_seq,core.professional_instructions_id_seq,core.professional_events_id_seq TO core_backup;
