BEGIN;
CREATE ROLE chemical_runtime LOGIN PASSWORD :'chemical_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO chemical_runtime;
CREATE SCHEMA chemical;
REVOKE ALL ON SCHEMA chemical FROM PUBLIC;
GRANT USAGE ON SCHEMA chemical,helena TO chemical_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,singleton) ON helena.helena_settings TO chemical_runtime;
CREATE TABLE chemical.chemical_products(id uuid PRIMARY KEY,name text NOT NULL CHECK(name='Fictional laboratory marker'),synthetic boolean NOT NULL CHECK(synthetic),created_at timestamptz NOT NULL DEFAULT statement_timestamp());
CREATE TABLE chemical.chemical_versions(
 product_id uuid NOT NULL REFERENCES chemical.chemical_products(id),version int NOT NULL CHECK(version BETWEEN 1 AND 10000),
 kind text NOT NULL CHECK(kind IN ('benign','rtu','final_volume','unknown_ph','prohibited_surface','hazard_flag')),
 formulation text NOT NULL CHECK(formulation=(product_id::text||':'||version::text)),
 ph text NOT NULL CHECK(octet_length(ph) BETWEEN 1 AND 2048 AND jsonb_typeof(ph::jsonb)='object'),
 author_id bigint NOT NULL CHECK(author_id BETWEEN 1 AND 9007199254740991),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT statement_timestamp(),expires_at timestamptz NOT NULL CHECK(expires_at<=created_at+interval '1 hour'),PRIMARY KEY(product_id,version)
);
CREATE TABLE chemical.chemical_sds(
 product_id uuid NOT NULL,version int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 32768 AND jsonb_typeof(payload::jsonb)='object'),
 sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(product_id,version),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_labels(
 product_id uuid NOT NULL,version int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 32768 AND jsonb_typeof(payload::jsonb)='object'),
 sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(product_id,version),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_surfaces(
 product_id uuid NOT NULL,version int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 32768 AND jsonb_typeof(payload::jsonb)='object'),
 sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(product_id,version),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_hazards(
 product_id uuid NOT NULL,version int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 32768 AND jsonb_typeof(payload::jsonb)='object'),
 sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(product_id,version),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_evidence(
 product_id uuid NOT NULL,version int NOT NULL,payload text NOT NULL CHECK(octet_length(payload) BETWEEN 1 AND 32768 AND jsonb_typeof(payload::jsonb)='object'),
 sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(product_id,version),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_reviews(
 product_id uuid NOT NULL,version int NOT NULL,seq int NOT NULL CHECK(seq IN (1,2)),
 reviewer_id bigint NOT NULL CHECK(reviewer_id BETWEEN 1 AND 9007199254740991),
 decision text NOT NULL CHECK((seq=1 AND decision IN ('approve','reject')) OR(seq=2 AND decision='revoke')),
 created_at timestamptz NOT NULL DEFAULT statement_timestamp(),PRIMARY KEY(product_id,version,seq),
 FOREIGN KEY(product_id,version) REFERENCES chemical.chemical_versions(product_id,version)
);
CREATE TABLE chemical.chemical_decisions(
 id uuid PRIMARY KEY,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),request_sha256 text NOT NULL CHECK(request_sha256 ~ '^[a-f0-9]{64}$'),
 product_id uuid,version int NOT NULL CHECK(version BETWEEN 1 AND 10000),evidence_sha256 text CHECK(evidence_sha256 ~ '^[a-f0-9]{64}$'),
 outcome text NOT NULL CHECK(outcome IN ('fixture_validated','review','blocked')),reason text NOT NULL CHECK(reason ~ '^[a-z_]{1,64}$'),created_at timestamptz NOT NULL DEFAULT statement_timestamp()
);
CREATE TABLE chemical.chemical_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),object_id uuid NOT NULL,version int NOT NULL CHECK(version BETWEEN 1 AND 10000),
 actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),event text NOT NULL CHECK(event IN ('candidate','approve','reject','revoke','evaluated')),created_at timestamptz NOT NULL DEFAULT statement_timestamp(),UNIQUE(object_id,version,event)
);
REVOKE ALL ON ALL TABLES IN SCHEMA chemical FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA chemical TO chemical_runtime;
GRANT INSERT(id,name,synthetic) ON chemical.chemical_products TO chemical_runtime;
GRANT INSERT(product_id,version,kind,formulation,ph,author_id,sha256,expires_at) ON chemical.chemical_versions TO chemical_runtime;
GRANT INSERT(product_id,version,payload,sha256) ON chemical.chemical_sds TO chemical_runtime;
GRANT INSERT(product_id,version,payload,sha256) ON chemical.chemical_labels TO chemical_runtime;
GRANT INSERT(product_id,version,payload,sha256) ON chemical.chemical_surfaces TO chemical_runtime;
GRANT INSERT(product_id,version,payload,sha256) ON chemical.chemical_hazards TO chemical_runtime;
GRANT INSERT(product_id,version,payload,sha256) ON chemical.chemical_evidence TO chemical_runtime;
GRANT INSERT(product_id,version,seq,reviewer_id,decision) ON chemical.chemical_reviews TO chemical_runtime;
GRANT INSERT(id,actor_id,request_sha256,product_id,version,evidence_sha256,outcome,reason) ON chemical.chemical_decisions TO chemical_runtime;
GRANT INSERT(object_id,version,actor_id,event) ON chemical.chemical_audit TO chemical_runtime;
COMMIT;
