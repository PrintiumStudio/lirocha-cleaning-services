-- 10M disposable lab, additive enterprise records. No production migration.
CREATE TABLE core.enterprise_accounts (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), client_id bigint NOT NULL REFERENCES core.clients(id), UNIQUE(owner_id,client_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_sites (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), account_id bigint NOT NULL, property_id bigint NOT NULL REFERENCES core.home_properties(id), FOREIGN KEY(account_id,owner_id) REFERENCES core.enterprise_accounts(id,owner_id), UNIQUE(owner_id,property_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_site_versions (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), site_id bigint NOT NULL, version integer NOT NULL CHECK(version BETWEEN 1 AND 1000), home_revision integer NOT NULL CHECK(home_revision>0), label varchar(80) NOT NULL CHECK(length(trim(label))>0), site_type text NOT NULL CHECK(site_type IN ('office','clinic','restaurant','residential','warehouse','other')), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), UNIQUE(site_id,version), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_contracts (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), account_id bigint NOT NULL, FOREIGN KEY(account_id,owner_id) REFERENCES core.enterprise_accounts(id,owner_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_contract_versions (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), contract_id bigint NOT NULL, version integer NOT NULL CHECK(version BETWEEN 1 AND 1000), status text NOT NULL CHECK(status IN ('draft','active','closed')), starts_on date NOT NULL, ends_on date NOT NULL CHECK(ends_on>=starts_on AND ends_on-starts_on<=3650), frequency text NOT NULL CHECK(frequency IN ('daily','weekly','biweekly','monthly','custom')), service text NOT NULL CHECK(service IN ('commercial','residential','deep','post_construction','other')), billing_basis text NOT NULL CHECK(billing_basis IN ('visit','monthly')), reference_cents bigint NOT NULL CHECK(reference_cents BETWEEN 0 AND 1000000000), renewal_days integer NOT NULL CHECK(renewal_days BETWEEN 0 AND 365), sla jsonb NOT NULL CHECK(jsonb_typeof(sla)='object' AND octet_length(sla::text)<2048), site_count integer NOT NULL CHECK(site_count BETWEEN 1 AND 50), FOREIGN KEY(contract_id,owner_id) REFERENCES core.enterprise_contracts(id,owner_id), UNIQUE(contract_id,version), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_contract_sites (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), contract_version_id bigint NOT NULL, site_id bigint NOT NULL, FOREIGN KEY(contract_version_id,owner_id) REFERENCES core.enterprise_contract_versions(id,owner_id), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), UNIQUE(contract_version_id,site_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_access_events (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), site_id bigint NOT NULL, professional_account_id bigint NOT NULL REFERENCES core.professional_accounts(id), kind text NOT NULL CHECK(kind IN ('grant','revoke')), expires_at timestamptz, CHECK((kind='grant')=(expires_at IS NOT NULL)), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_service_links (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), site_id bigint NOT NULL, contract_version_id bigint NOT NULL, job_id bigint NOT NULL REFERENCES core.jobs(id), assignment_id bigint NOT NULL REFERENCES core.job_assignments(id), assignment_updated_at timestamptz NOT NULL, schedule_id bigint NOT NULL REFERENCES core.schedules(id), starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL CHECK(ends_at>starts_at), home_revision integer NOT NULL CHECK(home_revision>0), kind text NOT NULL CHECK(kind IN ('link','unlink')), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), FOREIGN KEY(contract_version_id,owner_id) REFERENCES core.enterprise_contract_versions(id,owner_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_tickets (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), site_id bigint NOT NULL, contract_version_id bigint, priority text NOT NULL CHECK(priority IN ('low','normal','high','urgent')), category text NOT NULL CHECK(category IN ('quality','safety','supplies','access','schedule','other')), note varchar(240) NOT NULL, professional_account_id bigint REFERENCES core.professional_accounts(id), response_due_at timestamptz, resolution_due_at timestamptz, CHECK((contract_version_id IS NULL)=(response_due_at IS NULL) AND (response_due_at IS NULL)=(resolution_due_at IS NULL) AND (response_due_at IS NULL OR resolution_due_at>=response_due_at)), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), FOREIGN KEY(contract_version_id,owner_id) REFERENCES core.enterprise_contract_versions(id,owner_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_ticket_events (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), ticket_id bigint NOT NULL, kind text NOT NULL CHECK(kind IN ('acknowledge','propose-resolution','resolve','reopen','cancel')), professional_account_id bigint REFERENCES core.professional_accounts(id), note varchar(240) NOT NULL, FOREIGN KEY(ticket_id,owner_id) REFERENCES core.enterprise_tickets(id,owner_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_statements (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), account_id bigint NOT NULL, from_on date NOT NULL, through_on date NOT NULL CHECK(through_on>=from_on AND through_on-from_on<=365), source_hash char(64) NOT NULL CHECK(source_hash ~ '^[a-f0-9]{64}$'), supersedes bigint, excluded_count integer NOT NULL CHECK(excluded_count>=0), line_count integer NOT NULL CHECK(line_count BETWEEN 0 AND 200), FOREIGN KEY(account_id,owner_id) REFERENCES core.enterprise_accounts(id,owner_id), FOREIGN KEY(supersedes,owner_id) REFERENCES core.enterprise_statements(id,owner_id), UNIQUE(supersedes), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));
CREATE TABLE core.enterprise_statement_lines (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id), request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'), created_at timestamptz NOT NULL DEFAULT clock_timestamp(), statement_id bigint NOT NULL, document_id bigint NOT NULL REFERENCES core.finance_documents(id), site_id bigint NOT NULL, job_id bigint NOT NULL REFERENCES core.jobs(id), kind text NOT NULL CHECK(kind IN ('invoice','bill')), opening_cents bigint NOT NULL CHECK(opening_cents>=0), movement_cents bigint NOT NULL, closing_cents bigint NOT NULL CHECK(closing_cents>=0 AND closing_cents=opening_cents+movement_cents), FOREIGN KEY(statement_id,owner_id) REFERENCES core.enterprise_statements(id,owner_id), FOREIGN KEY(site_id,owner_id) REFERENCES core.enterprise_sites(id,owner_id), UNIQUE(statement_id,document_id), UNIQUE(id,owner_id), UNIQUE(owner_id,request_key));

CREATE FUNCTION core.enterprise_validate() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE site_rec record; ver_rec record; contract_rec record; prev record; priority_key text; rt integer; resolution_target integer; open_balance bigint; net_movement bigint;
BEGIN
 PERFORM pg_advisory_xact_lock(781217);
 IF NOT EXISTS(SELECT 1 FROM core.service_area x JOIN core.users u ON u.id=x.owner_id JOIN core.roles r ON r.id=u.role_id WHERE x.singleton AND x.owner_id=NEW.owner_id AND u.active AND r.name='owner') THEN RAISE EXCEPTION 'Enterprise owner scope' USING ERRCODE='23514'; END IF;
 CASE TG_TABLE_NAME
 WHEN 'enterprise_accounts' THEN
  IF (SELECT count(*) FROM core.enterprise_accounts WHERE owner_id=NEW.owner_id)>=100 THEN RAISE EXCEPTION 'Account cap' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_sites' THEN
  IF NOT EXISTS(SELECT 1 FROM core.enterprise_accounts a JOIN core.home_properties h ON h.client_id=a.client_id AND h.owner_id=a.owner_id WHERE a.id=NEW.account_id AND a.owner_id=NEW.owner_id AND h.id=NEW.property_id) OR (SELECT count(*) FROM core.enterprise_sites WHERE account_id=NEW.account_id)>=100 THEN RAISE EXCEPTION 'Site scope or cap' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_site_versions' THEN
  SELECT * INTO site_rec FROM core.enterprise_sites WHERE id=NEW.site_id;
  IF NEW.version<>coalesce((SELECT max(version) FROM core.enterprise_site_versions WHERE site_id=site_rec.id),0)+1 OR NEW.home_revision IS DISTINCT FROM (SELECT max(revision) FROM core.home_revisions WHERE property_id=site_rec.property_id) THEN RAISE EXCEPTION 'Stale site' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_contract_versions' THEN
  IF NEW.version<>coalesce((SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=NEW.contract_id),0)+1 OR (SELECT count(*) FROM jsonb_object_keys(NEW.sla))<>4 THEN RAISE EXCEPTION 'Invalid contract version' USING ERRCODE='23514'; END IF;
  FOREACH priority_key IN ARRAY ARRAY['low','normal','high','urgent'] LOOP
   IF jsonb_typeof(NEW.sla->priority_key) IS DISTINCT FROM 'object' OR jsonb_typeof(NEW.sla->priority_key->'response_minutes') IS DISTINCT FROM 'number' OR jsonb_typeof(NEW.sla->priority_key->'resolution_minutes') IS DISTINCT FROM 'number' THEN RAISE EXCEPTION 'Invalid SLA' USING ERRCODE='23514'; END IF;
   rt:=(NEW.sla->priority_key->>'response_minutes')::integer; resolution_target:=(NEW.sla->priority_key->>'resolution_minutes')::integer;
   IF rt<1 OR resolution_target<rt OR resolution_target>43200 THEN RAISE EXCEPTION 'Invalid SLA' USING ERRCODE='23514'; END IF;
  END LOOP;
 WHEN 'enterprise_contract_sites' THEN
  SELECT * INTO ver_rec FROM core.enterprise_contract_versions WHERE id=NEW.contract_version_id;
  SELECT * INTO contract_rec FROM core.enterprise_contracts WHERE id=ver_rec.contract_id;
  SELECT * INTO site_rec FROM core.enterprise_sites WHERE id=NEW.site_id;
  IF site_rec.account_id<>contract_rec.account_id OR ver_rec.version<>(SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=contract_rec.id) OR (SELECT count(*) FROM core.enterprise_contract_sites WHERE contract_version_id=ver_rec.id)>=ver_rec.site_count THEN RAISE EXCEPTION 'Invalid site membership' USING ERRCODE='23514'; END IF;
  IF ver_rec.status='active' AND EXISTS(SELECT 1 FROM core.enterprise_contract_sites cs JOIN core.enterprise_contract_versions x ON x.id=cs.contract_version_id WHERE cs.site_id=site_rec.id AND x.contract_id<>contract_rec.id AND x.status='active' AND x.version=(SELECT max(y.version) FROM core.enterprise_contract_versions y WHERE y.contract_id=x.contract_id) AND x.starts_on<=ver_rec.ends_on AND x.ends_on>=ver_rec.starts_on) THEN RAISE EXCEPTION 'Overlapping active contracts' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_access_events' THEN
  IF NOT EXISTS(SELECT 1 FROM core.professional_accounts a JOIN core.team_members t ON t.id=a.team_id WHERE a.id=NEW.professional_account_id AND a.owner_id=NEW.owner_id AND (NEW.kind='revoke' OR (t.active AND a.expires_at>clock_timestamp() AND NEW.expires_at>clock_timestamp() AND NEW.expires_at<=a.expires_at AND NOT EXISTS(SELECT 1 FROM core.professional_revocations WHERE account_id=a.id)))) THEN RAISE EXCEPTION 'Invalid supervisor' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_service_links' THEN
  SELECT * INTO prev FROM core.enterprise_service_links WHERE job_id=NEW.job_id AND owner_id=NEW.owner_id ORDER BY id DESC LIMIT 1;
  IF EXISTS(SELECT 1 FROM core.finance_documents WHERE job_id=NEW.job_id AND owner_id=NEW.owner_id) THEN RAISE EXCEPTION 'Posted service attribution frozen' USING ERRCODE='23514'; END IF;
  IF NEW.kind='unlink' THEN
   IF prev.id IS NULL OR prev.kind<>'link' OR prev.site_id<>NEW.site_id OR prev.contract_version_id<>NEW.contract_version_id OR prev.assignment_id<>NEW.assignment_id OR prev.schedule_id<>NEW.schedule_id THEN RAISE EXCEPTION 'Invalid unlink' USING ERRCODE='23514'; END IF;
  ELSE
   IF prev.kind='link' OR NOT EXISTS(SELECT 1 FROM core.enterprise_sites s JOIN core.enterprise_accounts a ON a.id=s.account_id JOIN core.enterprise_contract_sites cs ON cs.site_id=s.id JOIN core.enterprise_contract_versions v ON v.id=cs.contract_version_id JOIN core.jobs j ON j.client_id=a.client_id JOIN core.job_assignments ja ON ja.job_id=j.id JOIN core.schedules sc ON sc.job_id=j.id JOIN core.team_members tm ON tm.id=ja.team_id AND tm.active WHERE s.id=NEW.site_id AND s.owner_id=NEW.owner_id AND v.id=NEW.contract_version_id AND v.status='active' AND v.version=(SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=v.contract_id) AND (sc.starts_at AT TIME ZONE 'America/New_York')::date BETWEEN v.starts_on AND v.ends_on AND j.id=NEW.job_id AND j.status IN ('scheduled','active','completed') AND ja.id=NEW.assignment_id AND ja.updated_at=NEW.assignment_updated_at AND sc.id=NEW.schedule_id AND sc.starts_at=NEW.starts_at AND sc.ends_at=NEW.ends_at AND NEW.home_revision=(SELECT max(revision) FROM core.home_revisions WHERE property_id=s.property_id) AND (EXISTS(SELECT 1 FROM core.quality_inspections qi WHERE qi.owner_id=NEW.owner_id AND qi.job_id=j.id AND qi.property_id=s.property_id AND qi.property_revision=NEW.home_revision AND qi.assignment_id=ja.id AND qi.assignment_updated_at=ja.updated_at AND qi.schedule_id=sc.id AND qi.starts_at=sc.starts_at AND qi.ends_at=sc.ends_at AND qi.team_id=ja.team_id) OR EXISTS(SELECT 1 FROM core.professional_instructions pi WHERE pi.owner_id=NEW.owner_id AND pi.job_id=j.id AND pi.property_id=s.property_id AND pi.property_revision=NEW.home_revision AND pi.assignment_id=ja.id AND pi.assignment_updated_at=ja.updated_at AND pi.schedule_id=sc.id AND pi.starts_at=sc.starts_at AND pi.ends_at=sc.ends_at AND pi.team_id=ja.team_id))) THEN RAISE EXCEPTION 'Invalid service evidence' USING ERRCODE='23514'; END IF;
  END IF;
 WHEN 'enterprise_tickets' THEN
  SELECT v.* INTO ver_rec FROM core.enterprise_contract_versions v JOIN core.enterprise_contract_sites cs ON cs.contract_version_id=v.id WHERE cs.site_id=NEW.site_id AND v.owner_id=NEW.owner_id AND v.status='active' AND v.version=(SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=v.contract_id) AND (NEW.created_at AT TIME ZONE 'America/New_York')::date BETWEEN v.starts_on AND v.ends_on;
  IF NEW.contract_version_id IS DISTINCT FROM ver_rec.id THEN RAISE EXCEPTION 'SLA version required' USING ERRCODE='23514'; END IF;
  IF ver_rec.id IS NOT NULL THEN
   NEW.response_due_at:=date_trunc('second',NEW.created_at)+make_interval(mins=>(ver_rec.sla->NEW.priority->>'response_minutes')::integer);
   NEW.resolution_due_at:=date_trunc('second',NEW.created_at)+make_interval(mins=>(ver_rec.sla->NEW.priority->>'resolution_minutes')::integer);
  END IF;
  IF NEW.contract_version_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.enterprise_contract_sites cs JOIN core.enterprise_contract_versions v ON v.id=cs.contract_version_id WHERE cs.site_id=NEW.site_id AND v.id=NEW.contract_version_id AND v.status='active' AND v.version=(SELECT max(version) FROM core.enterprise_contract_versions WHERE contract_id=v.contract_id) AND (clock_timestamp() AT TIME ZONE 'America/New_York')::date BETWEEN v.starts_on AND v.ends_on) THEN RAISE EXCEPTION 'Invalid SLA contract' USING ERRCODE='23514'; END IF;
  IF NEW.professional_account_id IS NOT NULL AND NOT core.enterprise_allowed(NEW.owner_id,NEW.site_id,NEW.professional_account_id) THEN RAISE EXCEPTION 'Site access denied' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_ticket_events' THEN
  SELECT * INTO site_rec FROM core.enterprise_tickets WHERE id=NEW.ticket_id;
  SELECT * INTO prev FROM core.enterprise_ticket_events WHERE ticket_id=NEW.ticket_id ORDER BY id DESC LIMIT 1;
  IF NEW.professional_account_id IS NOT NULL AND (NEW.kind NOT IN ('acknowledge','propose-resolution') OR NOT core.enterprise_allowed(NEW.owner_id,site_rec.site_id,NEW.professional_account_id)) THEN RAISE EXCEPTION 'Site access denied' USING ERRCODE='23514'; END IF;
  IF NOT (CASE NEW.kind WHEN 'acknowledge' THEN coalesce(prev.kind,'open') IN ('open','reopen') WHEN 'propose-resolution' THEN prev.kind='acknowledge' WHEN 'resolve' THEN prev.kind IN ('acknowledge','propose-resolution') WHEN 'reopen' THEN prev.kind='resolve' WHEN 'cancel' THEN coalesce(prev.kind,'open') IN ('open','acknowledge','propose-resolution','reopen') ELSE false END) IS TRUE THEN RAISE EXCEPTION 'Invalid ticket transition' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_statements' THEN
  IF NEW.supersedes IS DISTINCT FROM (SELECT id FROM core.enterprise_statements WHERE owner_id=NEW.owner_id AND account_id=NEW.account_id AND from_on=NEW.from_on AND through_on=NEW.through_on ORDER BY id DESC LIMIT 1) THEN RAISE EXCEPTION 'Stale statement' USING ERRCODE='23514'; END IF;
 WHEN 'enterprise_statement_lines' THEN
  SELECT * INTO ver_rec FROM core.enterprise_statements WHERE id=NEW.statement_id;
  SELECT coalesce(sum(CASE WHEN e.effective_on<ver_rec.from_on THEN (CASE WHEN NEW.kind='invoice' THEN (CASE WHEN e.debit='receivable' THEN e.amount_cents WHEN e.credit='receivable' THEN -e.amount_cents ELSE 0 END) ELSE (CASE WHEN e.credit='payable' THEN e.amount_cents WHEN e.debit='payable' THEN -e.amount_cents ELSE 0 END) END) ELSE 0 END),0),
         coalesce(sum(CASE WHEN e.effective_on>=ver_rec.from_on THEN (CASE WHEN NEW.kind='invoice' THEN (CASE WHEN e.debit='receivable' THEN e.amount_cents WHEN e.credit='receivable' THEN -e.amount_cents ELSE 0 END) ELSE (CASE WHEN e.credit='payable' THEN e.amount_cents WHEN e.debit='payable' THEN -e.amount_cents ELSE 0 END) END) ELSE 0 END),0)
    INTO open_balance,net_movement FROM core.finance_entries e WHERE e.owner_id=NEW.owner_id AND e.document_id=NEW.document_id AND e.effective_on<=ver_rec.through_on;
  IF (SELECT count(*) FROM core.enterprise_statement_lines WHERE statement_id=NEW.statement_id)>=ver_rec.line_count OR NEW.opening_cents<>open_balance OR NEW.movement_cents<>net_movement THEN RAISE EXCEPTION 'Statement amounts do not match ledger' USING ERRCODE='23514'; END IF;
  IF NOT EXISTS(SELECT 1 FROM core.enterprise_statements st JOIN core.enterprise_sites s ON s.account_id=st.account_id JOIN core.finance_documents d ON d.id=NEW.document_id AND d.owner_id=st.owner_id JOIN core.enterprise_service_links l ON l.job_id=d.job_id AND l.site_id=s.id WHERE st.id=NEW.statement_id AND s.id=NEW.site_id AND d.job_id=NEW.job_id AND d.kind=NEW.kind AND l.kind='link' AND l.id=(SELECT max(id) FROM core.enterprise_service_links WHERE job_id=l.job_id AND owner_id=l.owner_id) AND (d.property_id IS NULL OR d.property_id=s.property_id) AND (d.client_id IS NULL OR d.client_id=(SELECT client_id FROM core.enterprise_accounts WHERE id=s.account_id))) THEN RAISE EXCEPTION 'Statement scope' USING ERRCODE='23514'; END IF;
 ELSE NULL;
 END CASE;
 RETURN NEW;
END $$;
CREATE FUNCTION core.enterprise_allowed(o bigint,s bigint,a bigint) RETURNS boolean LANGUAGE sql STABLE AS $$
 SELECT EXISTS(SELECT 1 FROM core.professional_accounts pa JOIN core.team_members t ON t.id=pa.team_id JOIN LATERAL (SELECT kind,expires_at FROM core.enterprise_access_events e WHERE e.owner_id=o AND e.site_id=s AND e.professional_account_id=a ORDER BY id DESC LIMIT 1) e ON true WHERE pa.id=a AND pa.owner_id=o AND pa.expires_at>statement_timestamp() AND t.active AND e.kind='grant' AND e.expires_at>statement_timestamp() AND NOT EXISTS(SELECT 1 FROM core.professional_revocations WHERE account_id=a))
$$;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_accounts FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_accounts FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_accounts TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,client_id) ON core.enterprise_accounts TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_accounts_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_accounts_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_sites FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_sites FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_sites TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,account_id,property_id) ON core.enterprise_sites TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_sites_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_sites_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_site_versions FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_site_versions FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_site_versions TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,site_id,version,home_revision,label,site_type) ON core.enterprise_site_versions TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_site_versions_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_site_versions_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_contracts FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_contracts FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_contracts TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,account_id) ON core.enterprise_contracts TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_contracts_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_contracts_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_contract_versions FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_contract_versions FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_contract_versions TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,contract_id,version,status,starts_on,ends_on,frequency,service,billing_basis,reference_cents,renewal_days,sla,site_count) ON core.enterprise_contract_versions TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_contract_versions_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_contract_versions_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_contract_sites FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_contract_sites FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_contract_sites TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,contract_version_id,site_id) ON core.enterprise_contract_sites TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_contract_sites_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_contract_sites_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_access_events FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_access_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_access_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,site_id,professional_account_id,kind,expires_at) ON core.enterprise_access_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_access_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_access_events_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_service_links FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_service_links FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_service_links TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,site_id,contract_version_id,job_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,home_revision,kind) ON core.enterprise_service_links TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_service_links_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_service_links_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_tickets FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_tickets FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_tickets TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,site_id,contract_version_id,priority,category,note,professional_account_id,response_due_at,resolution_due_at) ON core.enterprise_tickets TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_tickets_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_tickets_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_ticket_events FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_ticket_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_ticket_events TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,ticket_id,kind,professional_account_id,note) ON core.enterprise_ticket_events TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_ticket_events_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_ticket_events_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_statements FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_statements FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_statements TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,account_id,from_on,through_on,source_hash,supersedes,excluded_count,line_count) ON core.enterprise_statements TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_statements_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_statements_id_seq TO core_backup;
CREATE TRIGGER enterprise_validate BEFORE INSERT ON core.enterprise_statement_lines FOR EACH ROW EXECUTE FUNCTION core.enterprise_validate();
CREATE TRIGGER enterprise_immutable BEFORE UPDATE OR DELETE ON core.enterprise_statement_lines FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.enterprise_statement_lines TO core_runtime,core_backup;
GRANT INSERT(owner_id,request_key,payload_hash,statement_id,document_id,site_id,job_id,kind,opening_cents,movement_cents,closing_cents) ON core.enterprise_statement_lines TO core_runtime;
GRANT USAGE ON SEQUENCE core.enterprise_statement_lines_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.enterprise_statement_lines_id_seq TO core_backup;

CREATE FUNCTION core.enterprise_membership_required() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF (SELECT count(*) FROM core.enterprise_contract_sites WHERE contract_version_id=NEW.id)<>NEW.site_count THEN RAISE EXCEPTION 'Contract version needs sites' USING ERRCODE='23514'; END IF;
 RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER enterprise_membership_required AFTER INSERT ON core.enterprise_contract_versions DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION core.enterprise_membership_required();

CREATE FUNCTION core.enterprise_parent_complete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_TABLE_NAME='enterprise_sites' THEN
  IF NOT EXISTS(SELECT 1 FROM core.enterprise_site_versions WHERE site_id=NEW.id AND version=1) THEN RAISE EXCEPTION 'Site initial version required' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='enterprise_contracts' THEN
  IF NOT EXISTS(SELECT 1 FROM core.enterprise_contract_versions WHERE contract_id=NEW.id AND version=1) THEN RAISE EXCEPTION 'Contract initial version required' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='enterprise_statements' THEN
  IF (SELECT count(*) FROM core.enterprise_statement_lines WHERE statement_id=NEW.id)<>NEW.line_count THEN RAISE EXCEPTION 'Statement incomplete' USING ERRCODE='23514'; END IF;
 END IF;
 RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER enterprise_parent_complete AFTER INSERT ON core.enterprise_sites DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION core.enterprise_parent_complete();
CREATE CONSTRAINT TRIGGER enterprise_parent_complete AFTER INSERT ON core.enterprise_contracts DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION core.enterprise_parent_complete();
CREATE CONSTRAINT TRIGGER enterprise_parent_complete AFTER INSERT ON core.enterprise_statements DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION core.enterprise_parent_complete();
