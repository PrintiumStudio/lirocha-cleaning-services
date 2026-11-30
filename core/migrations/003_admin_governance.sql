-- Disposable lab only. No edits to prior migrations or role membership.
CREATE TABLE core.billing_drafts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 estimate_id bigint NOT NULL UNIQUE REFERENCES core.estimates(id),
 client_id bigint NOT NULL REFERENCES core.clients(id),
 total_cents bigint NOT NULL CHECK(total_cents BETWEEN 0 AND 1000000000),
 currency char(3) NOT NULL DEFAULT 'USD' CHECK(currency='USD'),
 status varchar(12) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','recorded','void')),
 recorded_reason varchar(240), void_reason varchar(240),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
 CHECK(status<>'recorded' OR recorded_reason IS NOT NULL),
 CHECK(status<>'void' OR void_reason IS NOT NULL)
);
CREATE TABLE core.team_members (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 display_name varchar(120) NOT NULL, work_role varchar(80) NOT NULL,
 active boolean NOT NULL DEFAULT true, created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.job_assignments (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 job_id bigint NOT NULL UNIQUE REFERENCES core.jobs(id),
 team_id bigint NOT NULL REFERENCES core.team_members(id),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX admin_assignment_team ON core.job_assignments(team_id);
CREATE TABLE core.content_drafts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 slot varchar(12) NOT NULL CHECK(slot IN ('home','about','service','contact')),
 revision integer NOT NULL CHECK(revision>0), title varchar(120) NOT NULL, body varchar(2000) NOT NULL,
 status varchar(12) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','discarded')),
 created_at timestamptz NOT NULL DEFAULT now(), discarded_at timestamptz,
 UNIQUE(slot,revision), CHECK((status='discarded')=(discarded_at IS NOT NULL))
);
CREATE TABLE core.consent_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, client_id bigint NOT NULL REFERENCES core.clients(id),
 channel varchar(8) NOT NULL CHECK(channel IN ('email','sms')),
 decision varchar(12) NOT NULL CHECK(decision IN ('opt_in','withdraw')),
 reason varchar(240) NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,client_id,channel)
);
CREATE INDEX admin_consent_latest ON core.consent_events(client_id,channel,id DESC);
CREATE TABLE core.notification_drafts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, client_id bigint NOT NULL REFERENCES core.clients(id),
 channel varchar(8) NOT NULL CHECK(channel IN ('email','sms')), consent_id bigint NOT NULL,
 body varchar(500) NOT NULL, status varchar(12) NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','cancelled')),
 created_at timestamptz NOT NULL DEFAULT now(), cancelled_at timestamptz,
 FOREIGN KEY(consent_id,client_id,channel) REFERENCES core.consent_events(id,client_id,channel),
 CHECK((status='cancelled')=(cancelled_at IS NOT NULL))
);
GRANT SELECT ON core.billing_drafts,core.team_members,core.job_assignments,core.content_drafts,core.consent_events,core.notification_drafts TO core_runtime,core_backup;
GRANT INSERT (estimate_id,client_id,total_cents) ON core.billing_drafts TO core_runtime;
GRANT UPDATE (status,recorded_reason,void_reason,updated_at) ON core.billing_drafts TO core_runtime;
GRANT INSERT (display_name,work_role) ON core.team_members TO core_runtime;
GRANT UPDATE (display_name,work_role,active,updated_at) ON core.team_members TO core_runtime;
GRANT INSERT (job_id,team_id) ON core.job_assignments TO core_runtime;
GRANT UPDATE (team_id,updated_at) ON core.job_assignments TO core_runtime;
GRANT INSERT (slot,revision,title,body) ON core.content_drafts TO core_runtime;
GRANT UPDATE (status,discarded_at) ON core.content_drafts TO core_runtime;
GRANT INSERT (client_id,channel,decision,reason) ON core.consent_events TO core_runtime;
GRANT INSERT (client_id,channel,consent_id,body) ON core.notification_drafts TO core_runtime;
GRANT UPDATE (status,cancelled_at) ON core.notification_drafts TO core_runtime;
GRANT USAGE ON SEQUENCE core.billing_drafts_id_seq,core.team_members_id_seq,core.job_assignments_id_seq,core.content_drafts_id_seq,core.consent_events_id_seq,core.notification_drafts_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.billing_drafts_id_seq,core.team_members_id_seq,core.job_assignments_id_seq,core.content_drafts_id_seq,core.consent_events_id_seq,core.notification_drafts_id_seq TO core_backup;
