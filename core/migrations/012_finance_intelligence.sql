-- Stage 10H: disposable synthetic USD ledger; never migrate production.
CREATE TABLE core.finance_documents (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 kind text NOT NULL CHECK(kind IN ('invoice','bill')),
 job_id bigint REFERENCES core.jobs(id),
 client_id bigint REFERENCES core.clients(id),
 property_id bigint REFERENCES core.home_properties(id),
 team_id bigint REFERENCES core.team_members(id),
 quote_id bigint REFERENCES core.smart_quotes(id),
 category text NOT NULL CHECK(category IN ('service','labor','materials','travel','overhead','rework','fees','other')),
 currency char(3) NOT NULL DEFAULT 'USD' CHECK(currency='USD'),
 amount_cents bigint NOT NULL CHECK(amount_cents BETWEEN 1 AND 1000000000),
 issued_on date NOT NULL, due_on date NOT NULL CHECK(due_on>=issued_on),
 source_snapshot jsonb NOT NULL CHECK(jsonb_typeof(source_snapshot)='object' AND octet_length(source_snapshot::text)<=8192),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id),
 CHECK((kind='invoice' AND category='service' AND job_id IS NOT NULL AND client_id IS NOT NULL) OR (kind='bill' AND category<>'service' AND quote_id IS NULL)),
 CHECK(job_id IS NOT NULL OR (client_id IS NULL AND property_id IS NULL AND team_id IS NULL))
);
CREATE INDEX finance_documents_owner_due ON core.finance_documents(owner_id,due_on,id);
CREATE UNIQUE INDEX finance_one_invoice_per_job ON core.finance_documents(owner_id,job_id) WHERE kind='invoice';
CREATE TABLE core.finance_entries (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 document_id bigint,
 request_key uuid NOT NULL,
 payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 kind text NOT NULL CHECK(kind IN ('invoice','bill','receipt','payment','capital','reversal')),
 debit text NOT NULL CHECK(debit IN ('cash','receivable','payable','equity','revenue','labor','materials','travel','overhead','rework','fees','other')),
 credit text NOT NULL CHECK(credit IN ('cash','receivable','payable','equity','revenue','labor','materials','travel','overhead','rework','fees','other')),
 amount_cents bigint NOT NULL CHECK(amount_cents BETWEEN 1 AND 1000000000),
 effective_on date NOT NULL,
 cash_reference varchar(48),
 reversal_of bigint,
 reason text CHECK(reason IN ('duplicate','incorrect_amount','cancelled','refund','other')),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id), UNIQUE(owner_id,request_key), UNIQUE(owner_id,cash_reference), UNIQUE(reversal_of),
 FOREIGN KEY(document_id,owner_id) REFERENCES core.finance_documents(id,owner_id),
 FOREIGN KEY(reversal_of,owner_id) REFERENCES core.finance_entries(id,owner_id),
 CHECK(debit<>credit),
 CHECK((debit='cash' OR credit='cash')=(cash_reference IS NOT NULL)),
 CHECK(cash_reference IS NULL OR cash_reference ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,43}$'),
 CHECK((kind='reversal')=(reversal_of IS NOT NULL)),
 CHECK((kind='reversal')=(reason IS NOT NULL)),
 CHECK((kind='invoice' AND debit='receivable' AND credit='revenue' AND document_id IS NOT NULL) OR
 (kind='bill' AND debit IN ('labor','materials','travel','overhead','rework','fees','other') AND credit='payable' AND document_id IS NOT NULL) OR
 (kind='receipt' AND debit='cash' AND credit='receivable' AND document_id IS NOT NULL) OR
 (kind='payment' AND debit='payable' AND credit='cash' AND document_id IS NOT NULL) OR
 (kind='capital' AND debit='cash' AND credit='equity' AND document_id IS NULL) OR kind='reversal')
);
CREATE UNIQUE INDEX finance_one_document_issue ON core.finance_entries(document_id) WHERE kind IN ('invoice','bill');
CREATE INDEX finance_entries_owner_date ON core.finance_entries(owner_id,effective_on,id);
CREATE INDEX finance_entries_document ON core.finance_entries(document_id,id);
CREATE TABLE core.finance_reconciliations (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 owner_id bigint NOT NULL REFERENCES core.users(id),
 entry_id bigint NOT NULL,
 request_key uuid NOT NULL,
 payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 statement_reference varchar(48) NOT NULL CHECK(statement_reference ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,43}$'),
 statement_on date NOT NULL,
 signed_cents bigint NOT NULL CHECK(signed_cents BETWEEN -1000000000 AND 1000000000 AND signed_cents<>0),
 created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(entry_id,owner_id) REFERENCES core.finance_entries(id,owner_id),
 UNIQUE(owner_id,request_key), UNIQUE(owner_id,statement_reference), UNIQUE(entry_id)
);
-- A journal row is a single balanced posting: equal debit and credit by construction.
-- Independent DB checks enforce reverse equality, date, document and exact reconciliation.
CREATE FUNCTION core.finance_validate_entry() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE original core.finance_entries%ROWTYPE; doc core.finance_documents%ROWTYPE; balance bigint; delta bigint; acct text; last_day date;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('finance-intelligence:v1',0));
 IF NEW.document_id IS NOT NULL THEN
  SELECT * INTO STRICT doc FROM core.finance_documents WHERE id=NEW.document_id AND owner_id=NEW.owner_id;
  IF NEW.effective_on<doc.issued_on OR (NEW.kind='invoice' AND doc.kind<>'invoice') OR (NEW.kind='bill' AND (doc.kind<>'bill' OR doc.category<>NEW.debit)) OR (NEW.kind='receipt' AND doc.kind<>'invoice') OR (NEW.kind='payment' AND doc.kind<>'bill') OR (NEW.kind IN ('invoice','bill') AND NEW.amount_cents<>doc.amount_cents) THEN RAISE EXCEPTION 'Invalid document posting' USING ERRCODE='23514'; END IF;
  IF NEW.kind NOT IN ('invoice','bill') THEN
   acct:=CASE WHEN doc.kind='invoice' THEN 'receivable' ELSE 'payable' END;
   SELECT COALESCE(SUM(CASE WHEN debit=acct THEN amount_cents WHEN credit=acct THEN -amount_cents ELSE 0 END),0),max(effective_on) INTO balance,last_day FROM core.finance_entries WHERE document_id=doc.id AND owner_id=doc.owner_id;
   IF last_day IS NULL OR NEW.effective_on<last_day OR EXISTS(SELECT 1 FROM core.finance_entries r JOIN core.finance_entries i ON i.id=r.reversal_of WHERE i.document_id=doc.id AND i.kind IN ('invoice','bill')) THEN RAISE EXCEPTION 'Invalid document chronology' USING ERRCODE='23514'; END IF;
   delta:=CASE WHEN NEW.debit=acct THEN NEW.amount_cents WHEN NEW.credit=acct THEN -NEW.amount_cents ELSE 0 END;
   IF doc.kind='bill' THEN balance:=-balance;delta:=-delta; END IF;
   IF balance+delta<0 OR balance+delta>doc.amount_cents THEN RAISE EXCEPTION 'Invalid outstanding balance' USING ERRCODE='23514'; END IF;
  END IF;
 END IF;
 IF NEW.kind='reversal' THEN
  SELECT * INTO STRICT original FROM core.finance_entries WHERE id=NEW.reversal_of AND owner_id=NEW.owner_id;
  IF original.kind='reversal' OR original.debit<>NEW.credit OR original.credit<>NEW.debit OR original.amount_cents<>NEW.amount_cents OR original.document_id IS DISTINCT FROM NEW.document_id OR original.effective_on>NEW.effective_on THEN RAISE EXCEPTION 'Invalid reversal' USING ERRCODE='23514'; END IF;
 END IF;
 RETURN NEW;
END $$;
CREATE FUNCTION core.finance_validate_reconciliation() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE entry core.finance_entries%ROWTYPE;
BEGIN
 SELECT * INTO STRICT entry FROM core.finance_entries WHERE id=NEW.entry_id AND owner_id=NEW.owner_id;
 IF entry.cash_reference IS NULL OR NEW.statement_on<entry.effective_on OR NEW.signed_cents<>(CASE WHEN entry.debit='cash' THEN entry.amount_cents ELSE -entry.amount_cents END) THEN RAISE EXCEPTION 'Invalid cash match' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END $$;
CREATE TRIGGER finance_validate_posting BEFORE INSERT ON core.finance_entries FOR EACH ROW EXECUTE FUNCTION core.finance_validate_entry();
CREATE TRIGGER finance_validate_match BEFORE INSERT ON core.finance_reconciliations FOR EACH ROW EXECUTE FUNCTION core.finance_validate_reconciliation();
CREATE TRIGGER finance_documents_immutable BEFORE UPDATE OR DELETE ON core.finance_documents FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER finance_entries_immutable BEFORE UPDATE OR DELETE ON core.finance_entries FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER finance_reconciliations_immutable BEFORE UPDATE OR DELETE ON core.finance_reconciliations FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.finance_documents,core.finance_entries,core.finance_reconciliations TO core_runtime,core_backup;
GRANT INSERT(owner_id,kind,job_id,client_id,property_id,team_id,quote_id,category,amount_cents,issued_on,due_on,source_snapshot) ON core.finance_documents TO core_runtime;
GRANT INSERT(owner_id,document_id,request_key,payload_hash,kind,debit,credit,amount_cents,effective_on,cash_reference,reversal_of,reason) ON core.finance_entries TO core_runtime;
GRANT INSERT(owner_id,entry_id,request_key,payload_hash,statement_reference,statement_on,signed_cents) ON core.finance_reconciliations TO core_runtime;
GRANT USAGE ON SEQUENCE core.finance_documents_id_seq,core.finance_entries_id_seq,core.finance_reconciliations_id_seq TO core_runtime;
GRANT SELECT ON SEQUENCE core.finance_documents_id_seq,core.finance_entries_id_seq,core.finance_reconciliations_id_seq TO core_backup;
