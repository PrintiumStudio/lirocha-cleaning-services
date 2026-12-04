BEGIN;
CREATE ROLE booking_runtime LOGIN PASSWORD :'booking_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO booking_runtime;
CREATE SCHEMA booking;
REVOKE ALL ON SCHEMA booking FROM PUBLIC;
GRANT USAGE ON SCHEMA booking,helena,sales TO booking_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,revision,singleton) ON helena.helena_settings TO booking_runtime;
GRANT SELECT(id,actor_id,owner_id,state,revision,expires_at) ON sales.sales_opportunities TO booking_runtime;
GRANT SELECT(opportunity_id,revision,payload,sha256) ON sales.sales_needs TO booking_runtime;
GRANT SELECT(id,opportunity_id,version,property_revision,policy_version,decision,payload,sha256,expires_at) ON sales.sales_estimates TO booking_runtime;
GRANT SELECT(id,opportunity_id,version,estimate_id,estimate_sha256,author_id,reviewer_id,payload,sha256,expires_at) ON sales.sales_proposals TO booking_runtime;
GRANT SELECT(proposal_id,seq,reviewer_id,decision) ON sales.sales_reviews TO booking_runtime;
GRANT SELECT(opportunity_id,proposal_id,outcome,value_cents,evidence,created_at) ON sales.sales_outcomes TO booking_runtime;
CREATE TABLE booking.booking_resources(
 id uuid PRIMARY KEY,owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),resource_code text NOT NULL CHECK(resource_code ~ '^FIXTURE-[0-9]{1,6}$'),staff_id bigint CHECK(staff_id BETWEEN 1 AND 9007199254740991),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),UNIQUE(owner_id,resource_code),UNIQUE(id,owner_id)
);
CREATE TABLE booking.booking_capacity(
 resource_id uuid NOT NULL REFERENCES booking.booking_resources(id),version int NOT NULL CHECK(version BETWEEN 1 AND 5),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 1024 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),PRIMARY KEY(resource_id,version)
);
CREATE TABLE booking.booking_coverage(
 owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),resource_id uuid,version int NOT NULL CHECK(version BETWEEN 1 AND 5),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 1024 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),UNIQUE NULLS NOT DISTINCT(owner_id,resource_id,version),FOREIGN KEY(resource_id,owner_id) REFERENCES booking.booking_resources(id,owner_id)
);
CREATE TABLE booking.booking_calendar(
 resource_id uuid NOT NULL REFERENCES booking.booking_resources(id),local_date date NOT NULL,version int NOT NULL CHECK(version BETWEEN 1 AND 5),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 4096 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '15 minutes'),PRIMARY KEY(resource_id,local_date,version)
);
CREATE INDEX booking_calendar_day ON booking.booking_calendar(local_date,resource_id,version DESC);
CREATE TABLE booking.booking_requests(
 id uuid PRIMARY KEY,owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),actor_id bigint NOT NULL CHECK(actor_id=owner_id),opportunity_id uuid NOT NULL UNIQUE,sales_proposal_id uuid NOT NULL,property_key uuid NOT NULL,sales_sha256 text NOT NULL CHECK(sales_sha256 ~ '^[a-f0-9]{64}$'),spec text NOT NULL CHECK(octet_length(spec) BETWEEN 1 AND 256 AND jsonb_typeof(spec::jsonb)='object'),revision int NOT NULL DEFAULT 1 CHECK(revision=1),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),UNIQUE(id,owner_id)
);
CREATE INDEX booking_property ON booking.booking_requests(property_key);
CREATE TABLE booking.booking_proposals(
 id uuid PRIMARY KEY,request_id uuid NOT NULL REFERENCES booking.booking_requests(id),version int NOT NULL CHECK(version BETWEEN 1 AND 5),resource_id uuid NOT NULL REFERENCES booking.booking_resources(id),city text NOT NULL CHECK(city IN('Manchester','Bedford','Goffstown','Hooksett','Auburn','Derry','Nashua','Salem')),reviewer_id bigint NOT NULL CHECK(reviewer_id BETWEEN 1 AND 9007199254740991),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 8192 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),state text NOT NULL DEFAULT 'proposed' CHECK(state IN('proposed','reviewed','rejected','revoked','cancelled','superseded','expired')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),supersedes uuid,UNIQUE(request_id,version),UNIQUE(id,request_id),UNIQUE(id,reviewer_id),FOREIGN KEY(supersedes,request_id) REFERENCES booking.booking_proposals(id,request_id)
);
CREATE INDEX booking_proposals_active ON booking.booking_proposals(resource_id,state,expires_at);
CREATE TABLE booking.booking_slots(
 proposal_id uuid NOT NULL REFERENCES booking.booking_proposals(id),ordinal int NOT NULL CHECK(ordinal BETWEEN 1 AND 12),local_date date NOT NULL,starts_at timestamptz NOT NULL,ends_at timestamptz NOT NULL,occupied_from timestamptz NOT NULL,occupied_until timestamptz NOT NULL,CHECK(occupied_from<=starts_at AND starts_at<ends_at AND ends_at<=occupied_until),CHECK((starts_at AT TIME ZONE 'America/New_York')::date=local_date),PRIMARY KEY(proposal_id,ordinal)
);
CREATE INDEX booking_slots_overlap ON booking.booking_slots(occupied_from,occupied_until);
CREATE TABLE booking.booking_reviews(
 proposal_id uuid NOT NULL,seq int NOT NULL CHECK(seq IN(1,2)),reviewer_id bigint NOT NULL,decision text NOT NULL CHECK((seq=1 AND decision IN('approve','reject')) OR (seq=2 AND decision='revoke')),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(proposal_id,seq),FOREIGN KEY(proposal_id,reviewer_id) REFERENCES booking.booking_proposals(id,reviewer_id)
);
CREATE TABLE booking.booking_events(
 request_id uuid NOT NULL,proposal_id uuid NOT NULL,seq int NOT NULL CHECK(seq BETWEEN 1 AND 20),state text NOT NULL CHECK(state IN('proposed','reviewed','rejected','revoked','cancelled','superseded','expired')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(proposal_id,seq),FOREIGN KEY(proposal_id,request_id) REFERENCES booking.booking_proposals(id,request_id)
);
CREATE TABLE booking.booking_turnovers(
 id uuid PRIMARY KEY,owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),property_key uuid NOT NULL,version int NOT NULL CHECK(version BETWEEN 1 AND 5),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 8192 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),UNIQUE(owner_id,property_key,version)
);
CREATE TABLE booking.booking_routes(
 id uuid NOT NULL,request_id uuid,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),role text NOT NULL CHECK(role IN('owner','staff')),intent text NOT NULL CHECK(intent IN('booking.request','booking.coverage','booking.availability','booking.preview','booking.review','booking.reschedule','booking.cancel','booking.recurring','booking.dispatch','booking.turnover','booking.status','booking.handoff')),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),event text NOT NULL CHECK(event IN('admitted','complete','pending','denied','unknown')),child_id uuid NOT NULL,created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(id,event)
);
CREATE UNIQUE INDEX booking_terminal ON booking.booking_routes(id) WHERE event<>'admitted';
CREATE TABLE booking.booking_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),request_id uuid REFERENCES booking.booking_requests(id),event text NOT NULL CHECK(event IN('resource','capacity','coverage','calendar','turnover','request','proposed','reviewed','rejected','revoked','cancelled','superseded','expired')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp())
);
REVOKE ALL ON ALL TABLES IN SCHEMA booking FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA booking TO booking_runtime;
GRANT INSERT(id,owner_id,resource_code,staff_id) ON booking.booking_resources TO booking_runtime;
GRANT INSERT(resource_id,version,payload,sha256,expires_at) ON booking.booking_capacity TO booking_runtime;
GRANT INSERT(owner_id,resource_id,version,payload,sha256,expires_at) ON booking.booking_coverage TO booking_runtime;
GRANT INSERT(resource_id,local_date,version,payload,sha256,expires_at) ON booking.booking_calendar TO booking_runtime;
GRANT INSERT(id,owner_id,actor_id,opportunity_id,sales_proposal_id,property_key,sales_sha256,spec,expires_at) ON booking.booking_requests TO booking_runtime;
GRANT INSERT(id,request_id,version,resource_id,city,reviewer_id,payload,sha256,expires_at,supersedes),UPDATE(state) ON booking.booking_proposals TO booking_runtime;
GRANT INSERT(proposal_id,ordinal,local_date,starts_at,ends_at,occupied_from,occupied_until) ON booking.booking_slots TO booking_runtime;
GRANT INSERT(proposal_id,seq,reviewer_id,decision,sha256) ON booking.booking_reviews TO booking_runtime;
GRANT INSERT(request_id,proposal_id,seq,state) ON booking.booking_events TO booking_runtime;
GRANT INSERT(id,owner_id,property_key,version,payload,sha256) ON booking.booking_turnovers TO booking_runtime;
GRANT INSERT(id,request_id,actor_id,role,intent,locale,sha256,event,child_id) ON booking.booking_routes TO booking_runtime;
GRANT INSERT(owner_id,request_id,event) ON booking.booking_audit TO booking_runtime;
COMMIT;
