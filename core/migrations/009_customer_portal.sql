CREATE TABLE core.portal_accounts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 client_id bigint NOT NULL REFERENCES core.clients(id),
 credential_hash char(64) UNIQUE NOT NULL CHECK(credential_hash ~ '^[a-f0-9]{64}$'),
 expires_at timestamptz NOT NULL,
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,client_id,owner_id)
);
CREATE INDEX portal_accounts_client ON core.portal_accounts(client_id,owner_id,id);
CREATE TABLE core.portal_revocations (
 account_id bigint PRIMARY KEY REFERENCES core.portal_accounts(id),
 author_id bigint NOT NULL REFERENCES core.users(id),
 created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.portal_sessions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 account_id bigint NOT NULL REFERENCES core.portal_accounts(id),
 token_hash char(64) UNIQUE NOT NULL CHECK(token_hash ~ '^[a-f0-9]{64}$'),
 expires_at timestamptz NOT NULL,
 revoked_at timestamptz
);
CREATE INDEX portal_sessions_account ON core.portal_sessions(account_id);
CREATE TABLE core.portal_publications (
 quote_id bigint PRIMARY KEY REFERENCES core.smart_quotes(id),
 client_id bigint NOT NULL REFERENCES core.clients(id),
 owner_id bigint NOT NULL REFERENCES core.users(id),
 created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.portal_requests (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 account_id bigint NOT NULL, client_id bigint NOT NULL, owner_id bigint NOT NULL,
 request_key uuid NOT NULL,
 kind text NOT NULL CHECK(kind IN ('property','quote_approval','booking','cancellation')),
 target_id bigint, label varchar(60), desired_date date,
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(account_id,client_id,owner_id) REFERENCES core.portal_accounts(id,client_id,owner_id),
 UNIQUE(client_id,owner_id,request_key),
 CHECK((kind='property' AND target_id IS NULL AND label IS NOT NULL AND desired_date IS NULL) OR
       (kind IN ('quote_approval','cancellation') AND target_id IS NOT NULL AND label IS NULL AND desired_date IS NULL) OR
       (kind='booking' AND target_id IS NOT NULL AND label IS NULL AND desired_date IS NOT NULL))
);
CREATE UNIQUE INDEX portal_once_target ON core.portal_requests(owner_id,client_id,kind,target_id) WHERE target_id IS NOT NULL;
CREATE INDEX portal_requests_client ON core.portal_requests(owner_id,client_id,id);
CREATE TRIGGER portal_accounts_immutable BEFORE UPDATE OR DELETE ON core.portal_accounts FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER portal_revocations_immutable BEFORE UPDATE OR DELETE ON core.portal_revocations FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER portal_publications_immutable BEFORE UPDATE OR DELETE ON core.portal_publications FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER portal_requests_immutable BEFORE UPDATE OR DELETE ON core.portal_requests FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.portal_accounts,core.portal_revocations,core.portal_sessions,core.portal_publications,core.portal_requests TO core_runtime,core_backup;
GRANT INSERT(owner_id,client_id,credential_hash,expires_at) ON core.portal_accounts TO core_runtime;
GRANT INSERT(account_id,author_id) ON core.portal_revocations TO core_runtime;
GRANT INSERT(account_id,token_hash,expires_at) ON core.portal_sessions TO core_runtime;
GRANT UPDATE(revoked_at) ON core.portal_sessions TO core_runtime;
GRANT INSERT(quote_id,client_id,owner_id) ON core.portal_publications TO core_runtime;
GRANT INSERT(account_id,client_id,owner_id,request_key,kind,target_id,label,desired_date) ON core.portal_requests TO core_runtime;
GRANT USAGE ON SEQUENCE core.portal_accounts_id_seq,core.portal_sessions_id_seq,core.portal_requests_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.portal_accounts_id_seq,core.portal_sessions_id_seq,core.portal_requests_id_seq TO core_backup;
