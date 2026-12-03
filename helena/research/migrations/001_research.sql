BEGIN;
CREATE ROLE research_runtime LOGIN PASSWORD :'research_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO research_runtime;
CREATE SCHEMA research;
REVOKE ALL ON SCHEMA research FROM PUBLIC;
GRANT USAGE ON SCHEMA research,helena TO research_runtime;
GRANT SELECT(tenant_id,enabled,kill_switch,singleton) ON helena.helena_settings TO research_runtime;
CREATE TABLE research.research_sources(
 id text PRIMARY KEY, institution text NOT NULL,canonical_url text UNIQUE NOT NULL,
 kind text NOT NULL CHECK(kind IN ('fixture','academic','regulatory','public_health','professional')),
 enabled boolean NOT NULL DEFAULT false,
 CHECK(NOT enabled OR (kind='fixture' AND ((id='fixture-manual' AND canonical_url='https://manual.example.invalid/cleaning') OR (id='fixture-safety' AND canonical_url='https://safety.example.invalid/cleaning'))))
);
CREATE TABLE research.research_jobs(
 id uuid PRIMARY KEY,actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),
 template text NOT NULL CHECK(template IN ('manual','safety')),locale text NOT NULL CHECK(locale IN ('en-US','pt-BR','es-US')),
 assist boolean NOT NULL,state text NOT NULL CHECK(state IN ('queued','complete','expired')),
 created_at timestamptz NOT NULL DEFAULT statement_timestamp(),expires_at timestamptz NOT NULL,
 CHECK(expires_at<=created_at+interval '300 seconds'),UNIQUE(id,locale)
);
CREATE TABLE research.research_artifacts(
 id uuid PRIMARY KEY,job_id uuid NOT NULL,source_id text NOT NULL REFERENCES research.research_sources(id),locale text NOT NULL,
 variant text NOT NULL CHECK(variant IN ('valid','alternate','conflict','rights_unknown','expired','retracted')),
 raw_body text NOT NULL CHECK(octet_length(raw_body) BETWEEN 1 AND 65536),
 metadata text NOT NULL CHECK(octet_length(metadata) BETWEEN 1 AND 4096 AND jsonb_typeof(metadata::jsonb)='object'),
 raw_sha256 text NOT NULL CHECK(raw_sha256 ~ '^[a-f0-9]{64}$'),normalized_sha256 text NOT NULL CHECK(normalized_sha256 ~ '^[a-f0-9]{64}$'),metadata_sha256 text NOT NULL CHECK(metadata_sha256 ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),FOREIGN KEY(job_id,locale) REFERENCES research.research_jobs(id,locale),UNIQUE(source_id,locale,raw_sha256)
);
CREATE TABLE research.research_excerpts(
 artifact_id uuid NOT NULL REFERENCES research.research_artifacts(id),ordinal int NOT NULL CHECK(ordinal BETWEEN 1 AND 8),
 start_byte int NOT NULL CHECK(start_byte>=0),length_bytes int NOT NULL CHECK(length_bytes BETWEEN 1 AND 1600),
 body text NOT NULL CHECK(octet_length(body)=length_bytes),sha256 text NOT NULL CHECK(sha256 ~ '^[a-f0-9]{64}$'),PRIMARY KEY(artifact_id,ordinal)
);
CREATE TABLE research.research_assessments(
 artifact_id uuid PRIMARY KEY REFERENCES research.research_artifacts(id),eligible boolean NOT NULL,
 reason text NOT NULL CHECK(reason IN ('eligible_for_review','retracted','conflicting_evidence','rights_unverified','expired','safety_precedence')),
 evidence_rank text NOT NULL CHECK(evidence_rank IN ('primary_label_fixture','study_fixture')),assisted boolean NOT NULL,
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),CHECK(eligible=(reason='eligible_for_review'))
);
CREATE TABLE research.research_reviews(
 artifact_id uuid NOT NULL REFERENCES research.research_artifacts(id),seq int NOT NULL CHECK(seq IN (1,2)),reviewer_id bigint NOT NULL CHECK(reviewer_id BETWEEN 1 AND 9007199254740991),
 decision text NOT NULL CHECK((seq=1 AND decision IN ('approve','reject')) OR(seq=2 AND decision='revoke')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),PRIMARY KEY(artifact_id,seq)
);
CREATE TABLE research.research_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),object_id uuid NOT NULL,event text NOT NULL CHECK(event IN ('queued','collected','closed','assessed','approve','reject','revoke','draft_linked','recall_pending')),
 actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),created_at timestamptz NOT NULL DEFAULT clock_timestamp(),UNIQUE(object_id,event)
);
INSERT INTO research.research_sources(id,institution,canonical_url,kind,enabled) VALUES
 ('fixture-manual','Synthetic manual','https://manual.example.invalid/cleaning','fixture',true),
 ('fixture-safety','Synthetic safety','https://safety.example.invalid/cleaning','fixture',true),
 ('epa','EPA','https://www.epa.gov/pesticide-registration/selected-epa-registered-disinfectants','regulatory',false),
 ('osha','OSHA','https://www.osha.gov/hazcom/','regulatory',false),
 ('cdc','CDC','https://www.cdc.gov/hygiene/about/when-and-how-to-clean-and-disinfect-a-facility.html','public_health',false),
 ('niosh','NIOSH','https://www.cdc.gov/niosh/cleaning-custodial-services/about/index.html','public_health',false),
 ('pubmed','PubMed','https://pubmed.ncbi.nlm.nih.gov/about/','academic',false),
 ('mit','MIT','https://web.mit.edu/6.102/www/','academic',false),
 ('harvard','Harvard','https://cs50.harvard.edu/web/notes/7/','academic',false),
 ('yale-chemical','Yale','https://ehs.yale.edu/chemical','academic',false),
 ('yale-sds','Yale','https://ehs.yale.edu/safety-data-sheets','academic',false),
 ('yale-hygiene','Yale','https://ehs.yale.edu/safer-yale-practices','academic',false),
 ('yale-public-health','Yale','https://ysph.yale.edu/research/interdepartmental-foci/environmental-health/','academic',false),
 ('yale-medicine','Yale','https://medicine.yale.edu/pediatrics/education/fellowships/infectious-diseases/infection-prevention-fellowship/','academic',false),
 ('yale-facilities','Yale','https://facilities.yale.edu/returning-yale-facilities-information/frequently-asked-questions','academic',false),
 ('issa','ISSA','https://www.issa.com/','professional',false),
 ('iicrc','IICRC','https://iicrc.org/','professional',false);
REVOKE ALL ON ALL TABLES IN SCHEMA research FROM PUBLIC;
GRANT SELECT ON ALL TABLES IN SCHEMA research TO research_runtime;
GRANT INSERT(id,actor_id,template,locale,assist,state,expires_at),UPDATE(state) ON research.research_jobs TO research_runtime;
GRANT INSERT(id,job_id,source_id,locale,variant,raw_body,metadata,raw_sha256,normalized_sha256,metadata_sha256) ON research.research_artifacts TO research_runtime;
GRANT INSERT(artifact_id,ordinal,start_byte,length_bytes,body,sha256) ON research.research_excerpts TO research_runtime;
GRANT INSERT(artifact_id,eligible,reason,evidence_rank,assisted) ON research.research_assessments TO research_runtime;
GRANT INSERT(artifact_id,seq,reviewer_id,decision) ON research.research_reviews TO research_runtime;
GRANT INSERT(object_id,event,actor_id) ON research.research_audit TO research_runtime;
COMMIT;
