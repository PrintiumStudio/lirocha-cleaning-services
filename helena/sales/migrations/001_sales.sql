BEGIN;
CREATE ROLE sales_runtime LOGIN PASSWORD :'sales_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO sales_runtime;
CREATE SCHEMA sales;
REVOKE ALL ON SCHEMA sales FROM PUBLIC;
GRANT USAGE ON SCHEMA sales,helena TO sales_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,revision,singleton) ON helena.helena_settings TO sales_runtime;
CREATE TABLE sales.sales_opportunities(
 id uuid PRIMARY KEY,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),owner_id bigint NOT NULL CHECK(owner_id BETWEEN 1 AND 9007199254740991),state text NOT NULL DEFAULT 'draft' CHECK(state IN('draft','qualified','estimate_ready','proposal_review','reviewed','simulated_won','simulated_lost')),revision int NOT NULL DEFAULT 1 CHECK(revision BETWEEN 1 AND 5),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '30 days')
);
CREATE INDEX sales_cohort ON sales.sales_opportunities(owner_id,created_at);
CREATE TABLE sales.sales_needs(
 opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),revision int NOT NULL CHECK(revision BETWEEN 1 AND 5),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 4608 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(opportunity_id,revision)
);
CREATE TABLE sales.sales_qualification(
 opportunity_id uuid NOT NULL,revision int NOT NULL,decision text NOT NULL CHECK(decision IN('incomplete','manual_review','qualified')),payload text NOT NULL CHECK(octet_length(payload)<=1024 AND jsonb_typeof(payload::jsonb)='object'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(opportunity_id,revision),FOREIGN KEY(opportunity_id,revision) REFERENCES sales.sales_needs(opportunity_id,revision)
);
CREATE TABLE sales.sales_estimates(
 id uuid PRIMARY KEY,opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),version int NOT NULL CHECK(version BETWEEN 1 AND 5),property_revision int NOT NULL,policy_version int NOT NULL CHECK(policy_version=1),decision text NOT NULL CHECK(decision IN('eligible_for_review','requires_revision')),payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 8192 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),UNIQUE(opportunity_id,version),UNIQUE(id,opportunity_id),FOREIGN KEY(opportunity_id,property_revision) REFERENCES sales.sales_needs(opportunity_id,revision)
);
CREATE TABLE sales.sales_proposals(
 id uuid PRIMARY KEY,opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),version int NOT NULL CHECK(version BETWEEN 1 AND 5),estimate_id uuid NOT NULL,estimate_sha256 text NOT NULL CHECK(estimate_sha256 ~ '^[a-f0-9]{64}$'),author_id bigint NOT NULL CHECK(author_id BETWEEN 1 AND 9007199254740991),reviewer_id bigint NOT NULL CHECK(reviewer_id BETWEEN 1 AND 9007199254740991 AND reviewer_id<>author_id),payload text NOT NULL CHECK(octet_length(payload)<=2048 AND jsonb_typeof(payload::jsonb)='object'),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),expires_at timestamptz NOT NULL CHECK(expires_at>created_at AND expires_at<=created_at+interval '24 hours'),UNIQUE(opportunity_id,version),UNIQUE(id,opportunity_id),UNIQUE(id,reviewer_id),FOREIGN KEY(estimate_id,opportunity_id) REFERENCES sales.sales_estimates(id,opportunity_id)
);
CREATE TABLE sales.sales_reviews(
 proposal_id uuid NOT NULL,seq int NOT NULL CHECK(seq IN(1,2)),reviewer_id bigint NOT NULL,decision text NOT NULL CHECK((seq=1 AND decision IN('approve','reject')) OR (seq=2 AND decision='revoke')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(proposal_id,seq),FOREIGN KEY(proposal_id,reviewer_id) REFERENCES sales.sales_proposals(id,reviewer_id)
);
CREATE TABLE sales.sales_followups(
 id uuid PRIMARY KEY,opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),proposal_id uuid NOT NULL,channel text NOT NULL CHECK(channel IN('email','sms','phone')),consent_seq int NOT NULL CHECK(consent_seq BETWEEN 1 AND 20),due_at timestamptz NOT NULL,created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),CHECK(due_at>created_at AND due_at<=created_at+interval '31 days'),FOREIGN KEY(proposal_id,opportunity_id) REFERENCES sales.sales_proposals(id,opportunity_id)
);
CREATE TABLE sales.sales_consents(
 opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),channel text NOT NULL CHECK(channel IN('email','sms','phone')),seq int NOT NULL CHECK(seq BETWEEN 1 AND 20),decision text NOT NULL CHECK(decision IN('grant','revoke')),purpose text NOT NULL DEFAULT 'quote_followup' CHECK(purpose='quote_followup'),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(opportunity_id,channel,seq)
);
ALTER TABLE sales.sales_followups ADD FOREIGN KEY(opportunity_id,channel,consent_seq) REFERENCES sales.sales_consents(opportunity_id,channel,seq);
CREATE TABLE sales.sales_events(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),state text NOT NULL CHECK(state IN('draft','qualified','estimate_ready','proposal_review','reviewed','simulated_won','simulated_lost')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp())
);
CREATE INDEX sales_events_cohort ON sales.sales_events(opportunity_id,state,created_at);
CREATE TABLE sales.sales_outcomes(
 opportunity_id uuid PRIMARY KEY REFERENCES sales.sales_opportunities(id),proposal_id uuid NOT NULL,outcome text NOT NULL CHECK(outcome IN('won','lost')),value_cents bigint NOT NULL CHECK(value_cents BETWEEN 0 AND 2000000000),evidence text NOT NULL CHECK((outcome='won' AND evidence='synthetic_acceptance') OR (outcome='lost' AND evidence='synthetic_decline' AND value_cents=0)),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),FOREIGN KEY(proposal_id,opportunity_id) REFERENCES sales.sales_proposals(id,opportunity_id)
);
-- Durable admission can precede creation of the opportunity; deliberately no FK here.
CREATE TABLE sales.sales_routes(
 request_id uuid NOT NULL,opportunity_id uuid,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),role text NOT NULL CHECK(role IN('owner','staff')),intent text NOT NULL CHECK(intent IN('sales.intake','sales.qualify','sales.scope','sales.estimate','sales.proposal','sales.review','sales.followup','sales.optout','sales.status','sales.conversion','sales.metrics','sales.handoff')),locale text NOT NULL CHECK(locale IN('en-US','pt-BR','es-US')),semantic_sha256 text NOT NULL CHECK(semantic_sha256 ~ '^[a-f0-9]{64}$'),event text NOT NULL CHECK(event IN('admitted','complete','pending','denied','unknown')),child_id uuid NOT NULL,created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp()),PRIMARY KEY(request_id,event)
);
CREATE UNIQUE INDEX sales_route_terminal ON sales.sales_routes(request_id) WHERE event<>'admitted';
CREATE TABLE sales.sales_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),opportunity_id uuid NOT NULL REFERENCES sales.sales_opportunities(id),event text NOT NULL CHECK(event IN('draft','qualified','estimate_ready','proposal_review','reviewed','simulated_won','simulated_lost','consent','optout','followup','review_revoked')),created_at timestamptz NOT NULL DEFAULT date_trunc('second',statement_timestamp())
);
REVOKE ALL ON ALL TABLES IN SCHEMA sales FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA sales TO sales_runtime;
GRANT INSERT(id,actor_id,owner_id,expires_at),UPDATE(state,revision) ON sales.sales_opportunities TO sales_runtime;
GRANT INSERT(opportunity_id,revision,payload,sha256) ON sales.sales_needs TO sales_runtime;
GRANT INSERT(opportunity_id,revision,decision,payload) ON sales.sales_qualification TO sales_runtime;
GRANT INSERT(id,opportunity_id,version,property_revision,policy_version,decision,payload,sha256,expires_at) ON sales.sales_estimates TO sales_runtime;
GRANT INSERT(id,opportunity_id,version,estimate_id,estimate_sha256,author_id,reviewer_id,payload,sha256,expires_at) ON sales.sales_proposals TO sales_runtime;
GRANT INSERT(proposal_id,seq,reviewer_id,decision) ON sales.sales_reviews TO sales_runtime;
GRANT INSERT(id,opportunity_id,proposal_id,channel,consent_seq,due_at) ON sales.sales_followups TO sales_runtime;
GRANT INSERT(opportunity_id,channel,seq,decision) ON sales.sales_consents TO sales_runtime;
GRANT INSERT(opportunity_id,state) ON sales.sales_events TO sales_runtime;
GRANT INSERT(opportunity_id,proposal_id,outcome,value_cents,evidence) ON sales.sales_outcomes TO sales_runtime;
GRANT INSERT(request_id,opportunity_id,actor_id,role,intent,locale,semantic_sha256,event,child_id) ON sales.sales_routes TO sales_runtime;
GRANT INSERT(opportunity_id,event) ON sales.sales_audit TO sales_runtime;
COMMIT;
