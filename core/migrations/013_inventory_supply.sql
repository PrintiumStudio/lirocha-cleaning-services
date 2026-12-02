-- Stage 10I: owner-scoped synthetic inventory, append-only quantities and cents.
CREATE TABLE core.inventory_products (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id),
 sku varchar(32) NOT NULL CHECK(sku ~ '^[A-Z0-9][A-Z0-9-]{0,31}$'),
 label varchar(80) NOT NULL CHECK(length(trim(label))>0),
 kind text NOT NULL CHECK(kind IN ('consumable','equipment')),
 category text NOT NULL CHECK(category IN ('chemical','ppe','cloth','paper','equipment','other')),
 unit text NOT NULL CHECK(unit IN ('ml','g','each')),
 hazard text NOT NULL CHECK(hazard IN ('none','irritant','corrosive','flammable','other')),
 contains_bleach boolean NOT NULL DEFAULT false,
 sds_ref varchar(80), min_qty bigint NOT NULL CHECK(min_qty BETWEEN 0 AND 100000000),
 max_qty bigint NOT NULL CHECK(max_qty BETWEEN 1 AND 100000000 AND max_qty>=min_qty),
 lead_days integer NOT NULL CHECK(lead_days BETWEEN 1 AND 90), safety_days integer NOT NULL CHECK(safety_days BETWEEN 0 AND 30),
 request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id), UNIQUE(owner_id,sku), UNIQUE(owner_id,request_key),
 CHECK((kind='equipment')=(category='equipment')), CHECK(kind<>'equipment' OR unit='each'),
 CHECK(category='chemical' OR (hazard='none' AND NOT contains_bleach AND sds_ref IS NULL)),
 CHECK(category<>'chemical' OR sds_ref ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,63}$'), CHECK(category<>'chemical' OR sds_ref IS NOT NULL)
);
CREATE TABLE core.inventory_locations (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id),
 label varchar(80) NOT NULL CHECK(length(trim(label))>0), kind text NOT NULL CHECK(kind IN ('central','vehicle','team','property')),
 team_id bigint REFERENCES core.team_members(id), property_id bigint REFERENCES core.home_properties(id),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(id,owner_id),UNIQUE(owner_id,request_key),UNIQUE(owner_id,label),
 CHECK((kind IN ('vehicle','team'))=(team_id IS NOT NULL)), CHECK((kind='property')=(property_id IS NOT NULL))
);
CREATE UNIQUE INDEX inventory_one_central ON core.inventory_locations(owner_id) WHERE kind='central';
CREATE TABLE core.inventory_suppliers (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),
 code varchar(32) NOT NULL CHECK(code ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,27}$'),label varchar(80) NOT NULL CHECK(length(trim(label))>0),
 lead_days integer NOT NULL CHECK(lead_days BETWEEN 1 AND 90),request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,code),UNIQUE(owner_id,request_key)
);
CREATE TABLE core.inventory_orders (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),
 supplier_id bigint NOT NULL,product_id bigint NOT NULL,location_id bigint NOT NULL,
 quantity bigint NOT NULL CHECK(quantity BETWEEN 1 AND 100000000),total_cents bigint NOT NULL CHECK(total_cents BETWEEN 1 AND 1000000000),
 expected_on date NOT NULL,finance_document_id bigint,
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,request_key),UNIQUE(finance_document_id),
 FOREIGN KEY(supplier_id,owner_id) REFERENCES core.inventory_suppliers(id,owner_id),
 FOREIGN KEY(product_id,owner_id) REFERENCES core.inventory_products(id,owner_id),
 FOREIGN KEY(location_id,owner_id) REFERENCES core.inventory_locations(id,owner_id),
 FOREIGN KEY(finance_document_id,owner_id) REFERENCES core.finance_documents(id,owner_id)
);
CREATE TABLE core.inventory_order_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,order_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('approve','cancel')),request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(order_id,kind),UNIQUE(owner_id,request_key),
 FOREIGN KEY(order_id,owner_id) REFERENCES core.inventory_orders(id,owner_id)
);
CREATE TABLE core.inventory_lots (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),product_id bigint NOT NULL,
 code varchar(48) NOT NULL CHECK(code ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,43}$'),expires_on date,
 initial_qty bigint NOT NULL CHECK(initial_qty BETWEEN 1 AND 100000000),initial_cents bigint NOT NULL CHECK(initial_cents BETWEEN 0 AND 1000000000),
 received_on date NOT NULL,order_id bigint,
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,product_id,code),
 FOREIGN KEY(product_id,owner_id) REFERENCES core.inventory_products(id,owner_id),
 FOREIGN KEY(order_id,owner_id) REFERENCES core.inventory_orders(id,owner_id),
 CHECK(expires_on IS NULL OR expires_on>=received_on)
);
CREATE TABLE core.inventory_requests (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),account_id bigint NOT NULL,
 team_id bigint NOT NULL,job_id bigint NOT NULL REFERENCES core.jobs(id),assignment_id bigint NOT NULL REFERENCES core.job_assignments(id),
 assignment_updated_at timestamptz NOT NULL,schedule_id bigint NOT NULL REFERENCES core.schedules(id),starts_at timestamptz NOT NULL,ends_at timestamptz NOT NULL,
 kind text NOT NULL CHECK(kind IN ('supply','consume')),product_id bigint NOT NULL,location_id bigint NOT NULL,
 lot_id bigint,quantity bigint NOT NULL CHECK(quantity BETWEEN 1 AND 100000000),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,account_id,request_key),
 FOREIGN KEY(account_id,owner_id,team_id) REFERENCES core.professional_accounts(id,owner_id,team_id),
 FOREIGN KEY(product_id,owner_id) REFERENCES core.inventory_products(id,owner_id),
 FOREIGN KEY(location_id,owner_id) REFERENCES core.inventory_locations(id,owner_id),
 FOREIGN KEY(lot_id,owner_id) REFERENCES core.inventory_lots(id,owner_id),
 CHECK((kind='consume')=(lot_id IS NOT NULL)),CHECK(ends_at>starts_at)
);
CREATE TABLE core.inventory_request_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,request_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('approve','reject')),request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(request_id),UNIQUE(owner_id,request_key),
 FOREIGN KEY(request_id,owner_id) REFERENCES core.inventory_requests(id,owner_id)
);
CREATE TABLE core.inventory_moves (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,lot_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('opening','receive','transfer','consume','waste','reverse','condition')),
 from_id bigint,to_id bigint,quantity bigint NOT NULL CHECK(quantity BETWEEN 0 AND 100000000),
 cost_cents bigint NOT NULL CHECK(cost_cents BETWEEN 0 AND 1000000000),effective_on date NOT NULL,
 job_id bigint REFERENCES core.jobs(id),team_id bigint REFERENCES core.team_members(id),property_id bigint REFERENCES core.home_properties(id),
 property_revision integer,quote_id bigint REFERENCES core.smart_quotes(id),
 quality_id bigint REFERENCES core.quality_inspections(id),request_id bigint,reversal_of bigint,
 reason text CHECK(reason IN ('count_adjustment','damaged','expired','lost','rework','incorrect','duplicate','other')),
 condition text CHECK(condition IN ('ready','maintenance','damaged')),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(),UNIQUE(id,owner_id),UNIQUE(owner_id,request_key),UNIQUE(reversal_of),UNIQUE(request_id),
 FOREIGN KEY(lot_id,owner_id) REFERENCES core.inventory_lots(id,owner_id),
 FOREIGN KEY(from_id,owner_id) REFERENCES core.inventory_locations(id,owner_id),
 FOREIGN KEY(to_id,owner_id) REFERENCES core.inventory_locations(id,owner_id),
 FOREIGN KEY(property_id,property_revision) REFERENCES core.home_revisions(property_id,revision),
 FOREIGN KEY(request_id,owner_id) REFERENCES core.inventory_requests(id,owner_id),
 FOREIGN KEY(reversal_of,owner_id) REFERENCES core.inventory_moves(id,owner_id),
 CHECK(from_id IS NULL OR to_id IS NULL OR from_id<>to_id),
 CHECK((kind='condition')=(condition IS NOT NULL)),
 CHECK((kind='reverse')=(reversal_of IS NOT NULL)),
 CHECK((property_id IS NULL)=(property_revision IS NULL)),
 CHECK(job_id IS NOT NULL OR (team_id IS NULL AND property_id IS NULL AND quote_id IS NULL AND quality_id IS NULL AND request_id IS NULL)),
 CHECK((kind IN ('opening','receive') AND from_id IS NULL AND to_id IS NOT NULL AND quantity>0 AND job_id IS NULL AND reason IS NULL)
 OR (kind='transfer' AND from_id IS NOT NULL AND to_id IS NOT NULL AND quantity>0 AND job_id IS NULL AND reason IS NULL)
 OR (kind='consume' AND from_id IS NOT NULL AND to_id IS NULL AND quantity>0 AND job_id IS NOT NULL AND team_id IS NOT NULL AND (reason IS NULL OR reason='rework'))
 OR (kind='waste' AND from_id IS NOT NULL AND to_id IS NULL AND quantity>0 AND job_id IS NULL AND reason IS NOT NULL AND reason IN ('count_adjustment','damaged','expired','lost','other'))
 OR (kind='reverse' AND quantity>0 AND (from_id IS NOT NULL OR to_id IS NOT NULL) AND reason IS NOT NULL AND reason IN ('incorrect','duplicate','other') AND request_id IS NULL)
 OR (kind='condition' AND from_id IS NOT NULL AND to_id IS NULL AND quantity=0 AND cost_cents=0 AND job_id IS NULL AND reason IS NULL))
);
CREATE UNIQUE INDEX inventory_lot_origin ON core.inventory_moves(lot_id) WHERE kind IN ('opening','receive');
CREATE INDEX inventory_moves_lot ON core.inventory_moves(owner_id,lot_id,id);
CREATE INDEX inventory_moves_period ON core.inventory_moves(owner_id,effective_on,id);
CREATE INDEX inventory_lots_product ON core.inventory_lots(owner_id,product_id,id);
CREATE INDEX inventory_requests_team ON core.inventory_requests(owner_id,team_id,id);

CREATE FUNCTION core.inventory_scope() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NOT EXISTS(SELECT 1 FROM core.service_area WHERE singleton AND owner_id=NEW.owner_id) THEN
  RAISE EXCEPTION 'Inventory owner scope' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END $$;
CREATE FUNCTION core.inventory_validate_catalog() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE p core.inventory_products%ROWTYPE; o core.inventory_orders%ROWTYPE;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('inventory-supply:v1',0));
 IF TG_TABLE_NAME='inventory_locations' THEN
  IF NEW.team_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.team_members WHERE id=NEW.team_id AND active) OR
     NEW.property_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.home_properties WHERE id=NEW.property_id AND owner_id=NEW.owner_id)
  THEN RAISE EXCEPTION 'Invalid inventory location scope' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='inventory_orders' THEN
  IF NEW.finance_document_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.finance_documents d WHERE d.id=NEW.finance_document_id AND d.owner_id=NEW.owner_id AND d.kind='bill' AND d.category='materials' AND d.job_id IS NULL AND NOT EXISTS(SELECT 1 FROM core.finance_entries r JOIN core.finance_entries e ON r.reversal_of=e.id WHERE e.document_id=d.id AND e.kind='bill'))
  THEN RAISE EXCEPTION 'Invalid materials bill link' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='inventory_order_events' THEN
  SELECT * INTO o FROM core.inventory_orders WHERE id=NEW.order_id AND owner_id=NEW.owner_id;
  IF NOT FOUND OR EXISTS(SELECT 1 FROM core.inventory_order_events WHERE order_id=o.id AND kind='cancel') OR
     (NEW.kind='cancel' AND COALESCE((SELECT SUM(quantity) FROM core.inventory_lots l JOIN core.inventory_moves m ON m.lot_id=l.id WHERE l.order_id=o.id AND m.kind='receive'),0)>=o.quantity)
  THEN RAISE EXCEPTION 'Invalid purchase transition' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='inventory_lots' THEN
  SELECT * INTO p FROM core.inventory_products WHERE id=NEW.product_id AND owner_id=NEW.owner_id;
  IF NOT FOUND OR (p.kind='equipment' AND (NEW.initial_qty<>1 OR NEW.expires_on IS NOT NULL)) OR (p.category='chemical' AND NEW.expires_on IS NULL) THEN
   RAISE EXCEPTION 'Invalid lot unit or validity' USING ERRCODE='23514';
  END IF;
 END IF;
 RETURN NEW;
END $$;
CREATE FUNCTION core.inventory_validate_move() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE l core.inventory_lots%ROWTYPE; p core.inventory_products%ROWTYPE; original core.inventory_moves%ROWTYPE;
 o core.inventory_orders%ROWTYPE; req core.inventory_requests%ROWTYPE; loc core.inventory_locations%ROWTYPE;
 stock bigint; val bigint; received bigint; paid bigint; last_day date; today date:=(now() AT TIME ZONE 'America/New_York')::date;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('inventory-supply:v1',0));
 SELECT * INTO l FROM core.inventory_lots WHERE id=NEW.lot_id AND owner_id=NEW.owner_id;
 IF NOT FOUND THEN RAISE EXCEPTION 'Unknown lot' USING ERRCODE='23514'; END IF;
 SELECT * INTO p FROM core.inventory_products WHERE id=l.product_id;
 SELECT max(effective_on) INTO last_day FROM core.inventory_moves WHERE lot_id=l.id;
 IF NEW.effective_on<l.received_on OR NEW.effective_on>today OR NEW.effective_on<last_day THEN
  RAISE EXCEPTION 'Inventory movement chronology' USING ERRCODE='23514'; END IF;
 IF NEW.kind IN ('opening','receive') THEN
  IF NEW.quantity<>l.initial_qty OR NEW.cost_cents<>l.initial_cents OR NEW.effective_on<>l.received_on OR (NEW.kind='receive')<>(l.order_id IS NOT NULL) THEN
   RAISE EXCEPTION 'Invalid lot origin' USING ERRCODE='23514'; END IF;
  IF l.order_id IS NOT NULL THEN
   SELECT * INTO o FROM core.inventory_orders WHERE id=l.order_id AND owner_id=NEW.owner_id;
   SELECT COALESCE(SUM(m.quantity),0),COALESCE(SUM(m.cost_cents),0) INTO received,paid FROM core.inventory_lots x JOIN core.inventory_moves m ON m.lot_id=x.id AND m.kind='receive' WHERE x.order_id=o.id;
   IF NOT FOUND OR o.product_id<>l.product_id OR o.location_id<>NEW.to_id OR
      NOT EXISTS(SELECT 1 FROM core.inventory_order_events WHERE order_id=o.id AND kind='approve') OR
      EXISTS(SELECT 1 FROM core.inventory_order_events WHERE order_id=o.id AND kind='cancel') OR
      received+NEW.quantity>o.quantity OR NEW.cost_cents<>((o.total_cents*(received+NEW.quantity))/o.quantity)-paid THEN
    RAISE EXCEPTION 'Invalid purchase receipt' USING ERRCODE='23514'; END IF;
  END IF;
 ELSE
  IF NOT EXISTS(SELECT 1 FROM core.inventory_moves WHERE lot_id=l.id AND kind IN ('opening','receive')) THEN
   RAISE EXCEPTION 'Lot has no origin' USING ERRCODE='23514'; END IF;
  IF NEW.from_id IS NOT NULL THEN
   SELECT COALESCE(SUM(CASE WHEN to_id=NEW.from_id THEN quantity ELSE -quantity END),0),
          COALESCE(SUM(CASE WHEN to_id=NEW.from_id THEN cost_cents ELSE -cost_cents END),0)
    INTO stock,val FROM core.inventory_moves WHERE lot_id=l.id AND (from_id=NEW.from_id OR to_id=NEW.from_id);
   IF stock<NEW.quantity OR val<NEW.cost_cents OR (NEW.kind='condition' AND stock<>1) THEN
    RAISE EXCEPTION 'Insufficient stock' USING ERRCODE='23514'; END IF;
   IF NEW.kind NOT IN ('reverse','condition') AND NEW.cost_cents<>(CASE WHEN stock=0 THEN -1 ELSE (val*NEW.quantity)/stock END) THEN
    RAISE EXCEPTION 'Inventory cost allocation mismatch' USING ERRCODE='23514'; END IF;
  END IF;
  IF NEW.kind='consume' AND (p.kind='equipment' OR l.expires_on<today) OR NEW.kind='condition' AND p.kind<>'equipment' THEN
   RAISE EXCEPTION 'Invalid equipment or expired consumption' USING ERRCODE='23514'; END IF;
  IF NEW.kind='consume' THEN
   SELECT * INTO loc FROM core.inventory_locations WHERE id=NEW.from_id;
   IF NOT EXISTS(SELECT 1 FROM core.jobs j JOIN core.job_assignments a ON a.job_id=j.id JOIN core.team_members t ON t.id=a.team_id WHERE j.id=NEW.job_id AND a.team_id=NEW.team_id AND t.active AND j.status IN ('active','completed','scheduled')) OR
      (loc.team_id IS NOT NULL AND loc.team_id<>NEW.team_id) OR (loc.property_id IS NOT NULL AND loc.property_id IS DISTINCT FROM NEW.property_id) OR
      (NEW.property_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.home_properties h JOIN core.jobs j ON j.client_id=h.client_id WHERE h.id=NEW.property_id AND h.owner_id=NEW.owner_id AND j.id=NEW.job_id)) OR
      (NEW.property_id IS NOT NULL AND NEW.property_revision IS DISTINCT FROM (SELECT max(revision) FROM core.home_revisions WHERE property_id=NEW.property_id)) OR
      (p.category='chemical' AND NEW.property_id IS NULL) OR
      (p.contains_bleach AND EXISTS(SELECT 1 FROM core.home_revisions WHERE property_id=NEW.property_id AND revision=NEW.property_revision AND profile->'restrictions' ? 'no_bleach')) OR
      (NEW.quote_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.smart_quotes WHERE id=NEW.quote_id AND owner_id=NEW.owner_id AND property_id=NEW.property_id AND property_revision=NEW.property_revision)) OR
      (NEW.quality_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core.quality_inspections WHERE id=NEW.quality_id AND owner_id=NEW.owner_id AND job_id=NEW.job_id AND property_id=NEW.property_id AND team_id=NEW.team_id)) OR
      (NEW.reason='rework' AND NEW.quality_id IS NULL) THEN
    RAISE EXCEPTION 'Invalid service stock attribution or chemical restriction' USING ERRCODE='23514'; END IF;
   IF EXISTS(SELECT 1 FROM core.inventory_lots older JOIN core.inventory_moves om ON om.lot_id=older.id
      WHERE older.owner_id=NEW.owner_id AND older.product_id=l.product_id AND older.id<>l.id AND older.expires_on>=today
       AND (l.expires_on IS NULL OR older.expires_on<l.expires_on) AND (om.from_id=NEW.from_id OR om.to_id=NEW.from_id)
      GROUP BY older.id HAVING SUM(CASE WHEN om.to_id=NEW.from_id THEN om.quantity ELSE -om.quantity END)>0) THEN
    RAISE EXCEPTION 'Earlier expiry lot available' USING ERRCODE='23514'; END IF;
   IF NEW.request_id IS NOT NULL THEN
    SELECT * INTO req FROM core.inventory_requests WHERE id=NEW.request_id AND owner_id=NEW.owner_id;
    IF NOT FOUND OR req.kind<>'consume' OR req.job_id<>NEW.job_id OR req.team_id<>NEW.team_id OR req.location_id<>NEW.from_id OR req.lot_id<>l.id OR req.quantity<>NEW.quantity OR
      NOT EXISTS(SELECT 1 FROM core.job_assignments a JOIN core.schedules s ON s.job_id=a.job_id WHERE a.id=req.assignment_id AND a.updated_at=req.assignment_updated_at AND a.team_id=req.team_id AND s.id=req.schedule_id AND s.starts_at=req.starts_at AND s.ends_at=req.ends_at)
    THEN RAISE EXCEPTION 'Stale consumption request' USING ERRCODE='23514'; END IF;
   END IF;
  END IF;
  IF NEW.kind='reverse' THEN
   SELECT * INTO original FROM core.inventory_moves WHERE id=NEW.reversal_of AND owner_id=NEW.owner_id;
   IF NOT FOUND OR original.kind NOT IN ('transfer','consume','waste') OR original.lot_id<>l.id OR
      NEW.from_id IS DISTINCT FROM original.to_id OR NEW.to_id IS DISTINCT FROM original.from_id OR
      NEW.quantity<>original.quantity OR NEW.cost_cents<>original.cost_cents OR
      NEW.job_id IS DISTINCT FROM original.job_id OR NEW.team_id IS DISTINCT FROM original.team_id OR NEW.property_id IS DISTINCT FROM original.property_id OR
      NEW.property_revision IS DISTINCT FROM original.property_revision OR NEW.quote_id IS DISTINCT FROM original.quote_id OR NEW.quality_id IS DISTINCT FROM original.quality_id
   THEN RAISE EXCEPTION 'Invalid inventory reversal' USING ERRCODE='23514'; END IF;
   IF NEW.from_id IS NOT NULL AND stock=NEW.quantity AND val<>NEW.cost_cents THEN RAISE EXCEPTION 'Reversal would leave residual value' USING ERRCODE='23514'; END IF;
  END IF;
 END IF;
 RETURN NEW;
END $$;
-- Scope checks and immutable history for every new table.
DO $$
DECLARE t text;
BEGIN
 FOREACH t IN ARRAY ARRAY['inventory_products','inventory_locations','inventory_suppliers','inventory_orders','inventory_order_events','inventory_lots','inventory_requests','inventory_request_events','inventory_moves'] LOOP
  EXECUTE format('CREATE TRIGGER inventory_scope BEFORE INSERT ON core.%I FOR EACH ROW EXECUTE FUNCTION core.inventory_scope()',t);
  EXECUTE format('CREATE TRIGGER inventory_immutable BEFORE UPDATE OR DELETE ON core.%I FOR EACH ROW EXECUTE FUNCTION core.home_immutable()',t);
  EXECUTE format('GRANT SELECT ON core.%I TO core_runtime,core_backup',t);
  EXECUTE format('GRANT USAGE ON SEQUENCE core.%I TO core_runtime',t||'_id_seq');
  EXECUTE format('GRANT SELECT ON SEQUENCE core.%I TO core_backup',t||'_id_seq');
 END LOOP;
 FOREACH t IN ARRAY ARRAY['inventory_locations','inventory_orders','inventory_order_events','inventory_lots'] LOOP
  EXECUTE format('CREATE TRIGGER inventory_catalog BEFORE INSERT ON core.%I FOR EACH ROW EXECUTE FUNCTION core.inventory_validate_catalog()',t);
 END LOOP;
END $$;
CREATE TRIGGER inventory_move_validate BEFORE INSERT ON core.inventory_moves FOR EACH ROW EXECUTE FUNCTION core.inventory_validate_move();
GRANT INSERT(owner_id,sku,label,kind,category,unit,hazard,contains_bleach,sds_ref,min_qty,max_qty,lead_days,safety_days,request_key,payload_hash) ON core.inventory_products TO core_runtime;
GRANT INSERT(owner_id,label,kind,team_id,property_id,request_key,payload_hash) ON core.inventory_locations TO core_runtime;
GRANT INSERT(owner_id,code,label,lead_days,request_key,payload_hash) ON core.inventory_suppliers TO core_runtime;
GRANT INSERT(owner_id,supplier_id,product_id,location_id,quantity,total_cents,expected_on,finance_document_id,request_key,payload_hash) ON core.inventory_orders TO core_runtime;
GRANT INSERT(owner_id,order_id,kind,request_key,payload_hash) ON core.inventory_order_events TO core_runtime;
GRANT INSERT(owner_id,product_id,code,expires_on,initial_qty,initial_cents,received_on,order_id) ON core.inventory_lots TO core_runtime;
GRANT INSERT(owner_id,account_id,team_id,job_id,assignment_id,assignment_updated_at,schedule_id,starts_at,ends_at,kind,product_id,location_id,lot_id,quantity,request_key,payload_hash) ON core.inventory_requests TO core_runtime;
GRANT INSERT(owner_id,request_id,kind,request_key,payload_hash) ON core.inventory_request_events TO core_runtime;
GRANT INSERT(owner_id,lot_id,kind,from_id,to_id,quantity,cost_cents,effective_on,job_id,team_id,property_id,property_revision,quote_id,quality_id,request_id,reversal_of,reason,condition,request_key,payload_hash) ON core.inventory_moves TO core_runtime;
