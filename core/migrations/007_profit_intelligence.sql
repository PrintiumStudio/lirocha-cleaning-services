-- Stage 10C: independent, owner-scoped, disposable lab estimates; no legacy data changes.
CREATE TABLE core.profit_policies (
 owner_id bigint NOT NULL REFERENCES core.users(id),
 version integer NOT NULL CHECK(version BETWEEN 1 AND 1000000),
 config jsonb NOT NULL CHECK(jsonb_typeof(config)='object' AND octet_length(config::text)<=16384),
 created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(owner_id,version)
);
CREATE TABLE core.smart_quotes (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 property_id bigint NOT NULL,
 property_revision integer NOT NULL,
 policy_version integer NOT NULL,
 base_pricing_id bigint NOT NULL REFERENCES core.pricing_versions(id),
 request_key uuid NOT NULL,
 inputs jsonb NOT NULL CHECK(jsonb_typeof(inputs)='object' AND octet_length(inputs::text)<=16384),
 result jsonb NOT NULL CHECK(jsonb_typeof(result)='object' AND octet_length(result::text)<=16384),
 decision text NOT NULL CHECK(decision IN ('eligible_for_review','requires_revision')),
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(property_id,property_revision) REFERENCES core.home_revisions(property_id,revision),
 FOREIGN KEY(owner_id,policy_version) REFERENCES core.profit_policies(owner_id,version),
 UNIQUE(owner_id,request_key),
 CHECK(result->>'decision' IS NOT NULL AND result->>'decision'=decision)
);
CREATE INDEX smart_quotes_owner_property ON core.smart_quotes(owner_id,property_id,id);
CREATE TRIGGER profit_policies_immutable BEFORE UPDATE OR DELETE ON core.profit_policies FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER smart_quotes_immutable BEFORE UPDATE OR DELETE ON core.smart_quotes FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.profit_policies,core.smart_quotes TO core_runtime,core_backup;
GRANT INSERT(owner_id,version,config) ON core.profit_policies TO core_runtime;
GRANT INSERT(owner_id,property_id,property_revision,policy_version,base_pricing_id,request_key,inputs,result,decision) ON core.smart_quotes TO core_runtime;
GRANT USAGE ON SEQUENCE core.smart_quotes_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.smart_quotes_id_seq TO core_backup;
