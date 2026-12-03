BEGIN;
CREATE ROLE knowledge_reader LOGIN PASSWORD :'reader_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
CREATE ROLE knowledge_curator LOGIN PASSWORD :'curator_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT ON DATABASE helena_lab TO knowledge_reader,knowledge_curator;
CREATE SCHEMA knowledge;
REVOKE ALL ON SCHEMA knowledge FROM PUBLIC;
GRANT USAGE ON SCHEMA knowledge,helena TO knowledge_reader,knowledge_curator;
GRANT SELECT(tenant_id,enabled,kill_switch,singleton) ON helena.helena_settings TO knowledge_reader,knowledge_curator;
CREATE TABLE knowledge.knowledge_sources(
 id text PRIMARY KEY CHECK(id IN ('fixture-manual','fixture-safety')),
 canonical_url text UNIQUE NOT NULL, enabled boolean NOT NULL DEFAULT true,
 CHECK((id='fixture-manual' AND canonical_url='https://manual.example.invalid/cleaning') OR (id='fixture-safety' AND canonical_url='https://safety.example.invalid/cleaning'))
);
CREATE TABLE knowledge.knowledge_documents(
 id uuid PRIMARY KEY,source_id text NOT NULL REFERENCES knowledge.knowledge_sources(id),
 category text NOT NULL CHECK(category IN ('residential','commercial','products','surfaces','equipment','safety'))
);
CREATE TABLE knowledge.knowledge_versions(
 document_id uuid NOT NULL REFERENCES knowledge.knowledge_documents(id),
 version integer NOT NULL CHECK(version BETWEEN 1 AND 10000),
 title text NOT NULL CHECK(octet_length(title) BETWEEN 1 AND 200),
 locale text NOT NULL CHECK(locale IN ('en-US','pt-BR','es-US')),
 expires_at timestamptz NOT NULL,author_id bigint NOT NULL CHECK(author_id BETWEEN 1 AND 9007199254740991),
 content_sha256 text NOT NULL CHECK(content_sha256 ~ '^[a-f0-9]{64}$'),
 chunk_count integer NOT NULL CHECK(chunk_count BETWEEN 1 AND 8),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(document_id,version),UNIQUE(document_id,version,locale)
);
CREATE TABLE knowledge.knowledge_chunks(
 document_id uuid NOT NULL,version integer NOT NULL,locale text NOT NULL,
 ordinal integer NOT NULL CHECK(ordinal BETWEEN 1 AND 8),body text NOT NULL CHECK(octet_length(body) BETWEEN 1 AND 1600),
 search_vector tsvector GENERATED ALWAYS AS (to_tsvector(CASE locale WHEN 'en-US' THEN 'pg_catalog.english'::regconfig WHEN 'pt-BR' THEN 'pg_catalog.portuguese'::regconfig WHEN 'es-US' THEN 'pg_catalog.spanish'::regconfig ELSE 'pg_catalog.simple'::regconfig END,body)) STORED,
 PRIMARY KEY(document_id,version,ordinal),FOREIGN KEY(document_id,version,locale) REFERENCES knowledge.knowledge_versions(document_id,version,locale)
);
CREATE INDEX knowledge_chunks_search_gin ON knowledge.knowledge_chunks USING GIN(search_vector);
CREATE TABLE knowledge.knowledge_reviews(
 document_id uuid NOT NULL,version integer NOT NULL,seq integer NOT NULL CHECK(seq IN (1,2)),
 reviewer_id bigint NOT NULL CHECK(reviewer_id BETWEEN 1 AND 9007199254740991),
 decision text NOT NULL,CHECK((seq=1 AND decision IN ('approve','reject')) OR (seq=2 AND decision='revoke')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 PRIMARY KEY(document_id,version,seq),FOREIGN KEY(document_id,version) REFERENCES knowledge.knowledge_versions(document_id,version)
);
CREATE TABLE knowledge.knowledge_audit(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),document_id uuid NOT NULL,version integer NOT NULL,
 actor_id bigint NOT NULL CHECK(actor_id BETWEEN 1 AND 9007199254740991),
 event text NOT NULL CHECK(event IN ('candidate','approve','reject','revoke')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 FOREIGN KEY(document_id,version) REFERENCES knowledge.knowledge_versions(document_id,version),UNIQUE(document_id,version,event)
);
INSERT INTO knowledge.knowledge_sources(id,canonical_url) VALUES ('fixture-manual','https://manual.example.invalid/cleaning'),('fixture-safety','https://safety.example.invalid/cleaning');
-- Only the current version; pending, rejected, revoked or expired versions never fall back.
CREATE VIEW knowledge.approved_chunks WITH (security_barrier=true) AS
 SELECT c.document_id,c.version,c.ordinal,c.locale,c.body,c.search_vector,v.title,d.category,s.id AS source_id,s.canonical_url,v.content_sha256
 FROM knowledge.knowledge_chunks c
 JOIN knowledge.knowledge_versions v USING(document_id,version,locale)
 JOIN knowledge.knowledge_documents d ON d.id=v.document_id
 JOIN knowledge.knowledge_sources s ON s.id=d.source_id
 JOIN helena.helena_settings h ON h.singleton AND h.enabled AND NOT h.kill_switch
 WHERE s.enabled AND v.expires_at>statement_timestamp()
 AND NOT EXISTS(SELECT 1 FROM knowledge.knowledge_versions newer WHERE newer.document_id=v.document_id AND newer.version>v.version)
 AND (SELECT r.decision FROM knowledge.knowledge_reviews r WHERE r.document_id=v.document_id AND r.version=v.version ORDER BY seq DESC LIMIT 1)='approve'
 AND (SELECT count(*) FROM knowledge.knowledge_chunks cc WHERE cc.document_id=v.document_id AND cc.version=v.version)=v.chunk_count;
REVOKE ALL ON ALL TABLES IN SCHEMA knowledge FROM PUBLIC;
GRANT SELECT ON knowledge.approved_chunks TO knowledge_reader;
GRANT SELECT ON ALL TABLES IN SCHEMA knowledge TO knowledge_curator;
GRANT INSERT(id,source_id,category) ON knowledge.knowledge_documents TO knowledge_curator;
GRANT INSERT(document_id,version,title,locale,expires_at,author_id,content_sha256,chunk_count) ON knowledge.knowledge_versions TO knowledge_curator;
GRANT INSERT(document_id,version,locale,ordinal,body) ON knowledge.knowledge_chunks TO knowledge_curator;
GRANT INSERT(document_id,version,seq,reviewer_id,decision) ON knowledge.knowledge_reviews TO knowledge_curator;
GRANT INSERT(document_id,version,actor_id,event) ON knowledge.knowledge_audit TO knowledge_curator;
COMMIT;
