-- Stage 10L: private synthetic rental planning, not a channel manager.
CREATE TABLE core.rental_properties (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id),
 property_id bigint NOT NULL REFERENCES core.home_properties(id),
 request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(id,owner_id), UNIQUE(owner_id,property_id), UNIQUE(owner_id,request_key)
);
CREATE TABLE core.rental_property_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rental_id bigint NOT NULL,
 version integer NOT NULL CHECK(version BETWEEN 1 AND 1000), home_revision integer NOT NULL CHECK(home_revision>0),
 checkin_minute integer NOT NULL CHECK(checkin_minute BETWEEN 0 AND 1439),
 checkout_minute integer NOT NULL CHECK(checkout_minute BETWEEN 0 AND 1439),
 cleaning_minutes integer NOT NULL CHECK(cleaning_minutes BETWEEN 15 AND 720),
 buffer_minutes integer NOT NULL CHECK(buffer_minutes BETWEEN 0 AND 240),
 linen_required jsonb NOT NULL CHECK(jsonb_typeof(linen_required)='object' AND linen_required ?& ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats'] AND linen_required-ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats']='{}'::jsonb),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rental_id),UNIQUE(rental_id,version),UNIQUE(owner_id,request_key),
 FOREIGN KEY(rental_id,owner_id) REFERENCES core.rental_properties(id,owner_id)
);
CREATE TABLE core.rental_stays (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rental_id bigint NOT NULL,
 channel text NOT NULL CHECK(channel IN ('airbnb','vrbo','booking','direct','other')),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rental_id),UNIQUE(owner_id,request_key),
 FOREIGN KEY(rental_id,owner_id) REFERENCES core.rental_properties(id,owner_id)
);
CREATE TABLE core.rental_stay_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rental_id bigint NOT NULL,stay_id bigint NOT NULL,
 version integer NOT NULL CHECK(version BETWEEN 1 AND 1000),status text NOT NULL CHECK(status IN ('confirmed','cancelled')),
 arrival_at timestamptz NOT NULL,departure_at timestamptz NOT NULL CHECK(departure_at>arrival_at AND departure_at-arrival_at<=interval '366 days'),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rental_id,stay_id),UNIQUE(stay_id,version),UNIQUE(owner_id,request_key),
 FOREIGN KEY(stay_id,owner_id,rental_id) REFERENCES core.rental_stays(id,owner_id,rental_id)
);
CREATE TABLE core.rental_turnovers (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,rental_id bigint NOT NULL,stay_id bigint NOT NULL,
 property_version_id bigint NOT NULL,stay_version_id bigint NOT NULL,next_stay_id bigint,next_version_id bigint,
 manual_deadline timestamptz,checkout_at timestamptz NOT NULL,deadline_at timestamptz NOT NULL CHECK(deadline_at>checkout_at),
 cleaning_minutes integer NOT NULL CHECK(cleaning_minutes BETWEEN 15 AND 720),quote_id bigint REFERENCES core.smart_quotes(id),
 planning jsonb NOT NULL CHECK(jsonb_typeof(planning)='object' AND octet_length(planning::text)<=8192),
 planning_hash char(64) NOT NULL CHECK(planning_hash ~ '^[a-f0-9]{64}$'),
 supersedes bigint,request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,rental_id),UNIQUE(id,owner_id),UNIQUE(supersedes),UNIQUE(owner_id,request_key),
 FOREIGN KEY(property_version_id,owner_id,rental_id) REFERENCES core.rental_property_versions(id,owner_id,rental_id),
 FOREIGN KEY(stay_version_id,owner_id,rental_id,stay_id) REFERENCES core.rental_stay_versions(id,owner_id,rental_id,stay_id),
 FOREIGN KEY(next_version_id,owner_id,rental_id,next_stay_id) REFERENCES core.rental_stay_versions(id,owner_id,rental_id,stay_id),
 FOREIGN KEY(supersedes,owner_id,rental_id) REFERENCES core.rental_turnovers(id,owner_id,rental_id),
 CHECK((next_stay_id IS NULL AND next_version_id IS NULL AND manual_deadline IS NOT NULL) OR (next_stay_id IS NOT NULL AND next_version_id IS NOT NULL AND manual_deadline IS NULL)),
 CHECK(deadline_at-checkout_at>=make_interval(mins=>cleaning_minutes))
);
CREATE TABLE core.rental_turnover_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,turnover_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('attach-job','mark-ready','revoke-ready','cancel')),
 job_id bigint REFERENCES core.jobs(id),inspection_id bigint REFERENCES core.quality_inspections(id),
 evidence_hash char(64) CHECK(evidence_hash ~ '^[a-f0-9]{64}$'),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(owner_id,request_key),FOREIGN KEY(turnover_id,owner_id) REFERENCES core.rental_turnovers(id,owner_id),
 CHECK((kind IN ('attach-job','mark-ready') AND job_id IS NOT NULL AND inspection_id IS NOT NULL AND evidence_hash IS NOT NULL)
 OR (kind IN ('revoke-ready','cancel') AND job_id IS NULL AND inspection_id IS NULL AND evidence_hash IS NULL))
);
CREATE TABLE core.rental_linen_checks (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,turnover_id bigint NOT NULL,
 counts jsonb NOT NULL CHECK(jsonb_typeof(counts)='object' AND octet_length(counts::text)<=4096),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(owner_id,request_key),FOREIGN KEY(turnover_id,owner_id) REFERENCES core.rental_turnovers(id,owner_id)
);
CREATE INDEX rental_stay_scope ON core.rental_stays(rental_id,id);
CREATE INDEX rental_stay_latest ON core.rental_stay_versions(stay_id,version DESC);
CREATE INDEX rental_turnover_scope ON core.rental_turnovers(owner_id,stay_id,id DESC);
CREATE INDEX rental_turnover_event_latest ON core.rental_turnover_events(turnover_id,id DESC);
CREATE INDEX rental_linen_latest ON core.rental_linen_checks(turnover_id,id DESC);

CREATE FUNCTION core.rental_validate() RETURNS trigger LANGUAGE plpgsql SET search_path=pg_catalog,core AS $$
DECLARE
 p core.rental_properties%ROWTYPE; v core.rental_property_versions%ROWTYPE;
 s core.rental_stay_versions%ROWTYPE; n core.rental_stay_versions%ROWTYPE;
 t core.rental_turnovers%ROWTYPE; prior core.rental_turnovers%ROWTYPE;
 prev text; attach core.rental_turnover_events%ROWTYPE; linen core.rental_linen_checks%ROWTYPE;
 cat text; k text; cnt jsonb; qty integer; current_id bigint; expected_deadline timestamptz;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('rental-intelligence:v1',0));
 IF NOT EXISTS(SELECT 1 FROM core.service_area a JOIN core.users u ON u.id=a.owner_id JOIN core.roles rr ON rr.id=u.role_id WHERE a.singleton AND a.owner_id=NEW.owner_id AND u.active AND rr.name='owner') THEN
  RAISE EXCEPTION 'Rental owner scope' USING ERRCODE='23514';
 END IF;
 IF TG_TABLE_NAME='rental_properties' THEN
  IF NOT EXISTS(SELECT 1 FROM core.home_properties h WHERE h.id=NEW.property_id AND h.owner_id=NEW.owner_id)
  OR (SELECT count(*) FROM core.rental_properties WHERE owner_id=NEW.owner_id)>=100 THEN RAISE EXCEPTION 'Property scope or limit' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='rental_property_versions' THEN
  SELECT * INTO p FROM core.rental_properties WHERE id=NEW.rental_id AND owner_id=NEW.owner_id;
  IF NOT FOUND OR NEW.home_revision IS DISTINCT FROM (SELECT max(revision) FROM core.home_revisions WHERE property_id=p.property_id)
  OR NEW.version<>coalesce((SELECT max(version) FROM core.rental_property_versions WHERE rental_id=NEW.rental_id),0)+1 THEN RAISE EXCEPTION 'Property version conflict' USING ERRCODE='23514'; END IF;
  FOREACH cat IN ARRAY ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats'] LOOP
   IF jsonb_typeof(NEW.linen_required->cat) IS DISTINCT FROM 'number' OR NEW.linen_required->>cat !~ '^[0-9]{1,3}$' THEN RAISE EXCEPTION 'Invalid linen quantity' USING ERRCODE='23514'; END IF;
  END LOOP;
 ELSIF TG_TABLE_NAME='rental_stays' THEN
  IF NOT EXISTS(SELECT 1 FROM core.rental_property_versions WHERE rental_id=NEW.rental_id AND owner_id=NEW.owner_id)
   OR (SELECT count(*) FROM core.rental_stays WHERE rental_id=NEW.rental_id)>=2000 THEN RAISE EXCEPTION 'Stay scope or limit' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='rental_stay_versions' THEN
  SELECT * INTO s FROM core.rental_stay_versions WHERE stay_id=NEW.stay_id ORDER BY version DESC LIMIT 1;
  IF NEW.version<>coalesce(s.version,0)+1 OR s.status='cancelled' OR (NEW.status='cancelled' AND (s.id IS NULL OR NEW.arrival_at<>s.arrival_at OR NEW.departure_at<>s.departure_at)) THEN RAISE EXCEPTION 'Stay revision conflict' USING ERRCODE='23514'; END IF;
  IF NEW.status='confirmed' AND EXISTS(SELECT 1 FROM core.rental_stays rs CROSS JOIN LATERAL (SELECT * FROM core.rental_stay_versions sv WHERE sv.stay_id=rs.id ORDER BY version DESC LIMIT 1) latest WHERE rs.rental_id=NEW.rental_id AND rs.id<>NEW.stay_id AND latest.status='confirmed' AND latest.arrival_at<NEW.departure_at AND latest.departure_at>NEW.arrival_at) THEN RAISE EXCEPTION 'Overlapping stay' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='rental_turnovers' THEN
  SELECT * INTO p FROM core.rental_properties WHERE id=NEW.rental_id AND owner_id=NEW.owner_id;
  SELECT * INTO v FROM core.rental_property_versions WHERE rental_id=NEW.rental_id ORDER BY version DESC LIMIT 1;
  SELECT * INTO s FROM core.rental_stay_versions WHERE stay_id=NEW.stay_id ORDER BY version DESC LIMIT 1;
  IF p.id IS NULL OR v.id IS DISTINCT FROM NEW.property_version_id OR v.home_revision IS DISTINCT FROM (SELECT max(revision) FROM core.home_revisions WHERE property_id=p.property_id)
   OR s.id IS DISTINCT FROM NEW.stay_version_id OR s.status<>'confirmed' OR s.rental_id<>NEW.rental_id OR NEW.checkout_at<>s.departure_at THEN RAISE EXCEPTION 'Stale turnover sources' USING ERRCODE='23514'; END IF;
  SELECT latest.* INTO n FROM core.rental_stays rs CROSS JOIN LATERAL (SELECT * FROM core.rental_stay_versions sv WHERE sv.stay_id=rs.id ORDER BY version DESC LIMIT 1) latest WHERE rs.rental_id=NEW.rental_id AND rs.id<>NEW.stay_id AND latest.status='confirmed' AND latest.arrival_at>=s.departure_at ORDER BY latest.arrival_at,latest.id LIMIT 1;
  IF NEW.next_version_id IS DISTINCT FROM n.id THEN RAISE EXCEPTION 'Neighbor changed' USING ERRCODE='23514'; END IF;
  expected_deadline=coalesce(n.arrival_at,NEW.manual_deadline)-make_interval(mins=>v.buffer_minutes);
  IF NEW.deadline_at IS DISTINCT FROM expected_deadline THEN RAISE EXCEPTION 'Invalid deadline' USING ERRCODE='23514'; END IF;
  IF NEW.quote_id IS NULL THEN
   IF NEW.cleaning_minutes<>v.cleaning_minutes THEN RAISE EXCEPTION 'Invalid duration' USING ERRCODE='23514'; END IF;
  ELSIF NOT EXISTS(SELECT 1 FROM core.smart_quotes q WHERE q.id=NEW.quote_id AND q.owner_id=NEW.owner_id AND q.property_id=p.property_id AND q.property_revision=v.home_revision AND q.decision='eligible_for_review' AND q.policy_version=(SELECT max(version) FROM core.profit_policies WHERE owner_id=NEW.owner_id) AND q.inputs->>'frequency'='onetime' AND (q.result->>'onsite_minutes')::integer=NEW.cleaning_minutes) THEN
   RAISE EXCEPTION 'Invalid quote' USING ERRCODE='23514';
  END IF;
  SELECT * INTO prior FROM core.rental_turnovers WHERE stay_id=NEW.stay_id ORDER BY id DESC LIMIT 1;
  IF NEW.supersedes IS DISTINCT FROM prior.id THEN RAISE EXCEPTION 'Turnover replacement conflict' USING ERRCODE='23514'; END IF;
 ELSE
  SELECT * INTO t FROM core.rental_turnovers WHERE id=NEW.turnover_id AND owner_id=NEW.owner_id;
  IF NOT FOUND OR EXISTS(SELECT 1 FROM core.rental_turnovers WHERE supersedes=t.id) THEN RAISE EXCEPTION 'Inactive turnover' USING ERRCODE='23514'; END IF;
  SELECT kind INTO prev FROM core.rental_turnover_events WHERE turnover_id=t.id ORDER BY id DESC LIMIT 1;
  IF prev='cancel' THEN RAISE EXCEPTION 'Cancelled turnover' USING ERRCODE='23514'; END IF;
  SELECT * INTO v FROM core.rental_property_versions WHERE id=t.property_version_id;
  SELECT * INTO p FROM core.rental_properties WHERE id=t.rental_id;
  IF TG_TABLE_NAME='rental_linen_checks' OR (TG_TABLE_NAME='rental_turnover_events' AND to_jsonb(NEW)->>'kind' IN ('attach-job','mark-ready')) THEN
   SELECT * INTO s FROM core.rental_stay_versions WHERE stay_id=t.stay_id ORDER BY version DESC LIMIT 1;
   SELECT latest.* INTO n FROM core.rental_stays rs CROSS JOIN LATERAL (SELECT * FROM core.rental_stay_versions sv WHERE sv.stay_id=rs.id ORDER BY version DESC LIMIT 1) latest WHERE rs.rental_id=t.rental_id AND rs.id<>t.stay_id AND latest.status='confirmed' AND latest.arrival_at>=s.departure_at ORDER BY latest.arrival_at,latest.id LIMIT 1;
   IF s.status<>'confirmed' OR s.id IS DISTINCT FROM t.stay_version_id OR n.id IS DISTINCT FROM t.next_version_id OR v.id IS DISTINCT FROM (SELECT id FROM core.rental_property_versions WHERE rental_id=t.rental_id ORDER BY version DESC LIMIT 1) OR v.home_revision IS DISTINCT FROM (SELECT max(revision) FROM core.home_revisions WHERE property_id=p.property_id) THEN RAISE EXCEPTION 'Stale turnover evidence' USING ERRCODE='23514'; END IF;
  END IF;
  IF TG_TABLE_NAME='rental_linen_checks' THEN
   IF NOT (NEW.counts ?& ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats']) OR NEW.counts-ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats']<>'{}'::jsonb THEN RAISE EXCEPTION 'Invalid linen categories' USING ERRCODE='23514'; END IF;
   FOREACH cat IN ARRAY ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats'] LOOP
    cnt=NEW.counts->cat;
    IF jsonb_typeof(cnt) IS DISTINCT FROM 'object' OR NOT (cnt ?& ARRAY['clean','dirty','damaged','missing']) OR cnt-ARRAY['clean','dirty','damaged','missing']<>'{}'::jsonb THEN RAISE EXCEPTION 'Invalid linen fields' USING ERRCODE='23514'; END IF;
    FOREACH k IN ARRAY ARRAY['clean','dirty','damaged','missing'] LOOP
     IF jsonb_typeof(cnt->k) IS DISTINCT FROM 'number' OR cnt->>k !~ '^[0-9]{1,3}$' THEN RAISE EXCEPTION 'Invalid linen count' USING ERRCODE='23514'; END IF;
    END LOOP;
   END LOOP;
  ELSE
   SELECT * INTO attach FROM core.rental_turnover_events WHERE turnover_id=t.id AND kind='attach-job' ORDER BY id DESC LIMIT 1;
   IF NEW.kind IN ('attach-job','mark-ready') THEN
    IF NOT EXISTS(SELECT 1 FROM core.quality_inspections i JOIN core.jobs j ON j.id=i.job_id JOIN core.schedules sc ON sc.id=i.schedule_id AND sc.job_id=j.id JOIN core.job_assignments a ON a.id=i.assignment_id AND a.job_id=j.id JOIN core.team_members tm ON tm.id=a.team_id AND tm.active WHERE i.id=NEW.inspection_id AND i.owner_id=NEW.owner_id AND i.job_id=NEW.job_id AND i.property_id=p.property_id AND i.property_revision=v.home_revision AND i.client_id=j.client_id AND j.status IN ('scheduled','active','completed') AND i.team_id=a.team_id AND i.assignment_updated_at=a.updated_at AND i.starts_at=sc.starts_at AND i.ends_at=sc.ends_at AND sc.starts_at>=t.checkout_at AND sc.ends_at<=t.deadline_at AND sc.ends_at-sc.starts_at>=make_interval(mins=>t.cleaning_minutes)) THEN RAISE EXCEPTION 'Invalid linked service' USING ERRCODE='23514'; END IF;
   END IF;
   IF NEW.kind='attach-job' THEN
    IF prev='mark-ready' OR EXISTS(SELECT 1 FROM core.rental_turnovers other JOIN LATERAL (SELECT job_id FROM core.rental_turnover_events WHERE turnover_id=other.id AND kind='attach-job' ORDER BY id DESC LIMIT 1) a ON true WHERE other.id<>t.id AND a.job_id=NEW.job_id AND NOT EXISTS(SELECT 1 FROM core.rental_turnovers WHERE supersedes=other.id) AND NOT EXISTS(SELECT 1 FROM core.rental_turnover_events WHERE turnover_id=other.id AND kind='cancel')) THEN RAISE EXCEPTION 'Job already linked' USING ERRCODE='23514'; END IF;
   ELSIF NEW.kind='mark-ready' THEN
    IF prev='mark-ready' OR attach.id IS NULL OR attach.job_id<>NEW.job_id OR attach.inspection_id<>NEW.inspection_id OR NOT EXISTS(SELECT 1 FROM core.jobs WHERE id=NEW.job_id AND status='completed') OR NOT EXISTS(SELECT 1 FROM core.quality_events WHERE inspection_id=NEW.inspection_id AND kind='finalize') OR (SELECT kind FROM core.quality_events WHERE inspection_id=NEW.inspection_id AND kind IN ('finalize','reopen') ORDER BY id DESC LIMIT 1) IS DISTINCT FROM 'finalize' OR coalesce((SELECT (data->>'score')::integer FROM core.quality_events WHERE inspection_id=NEW.inspection_id AND kind='finalize' ORDER BY id DESC LIMIT 1),0)<95 OR EXISTS(SELECT 1 FROM core.quality_inspections WHERE id=NEW.inspection_id AND ends_at>statement_timestamp()) THEN RAISE EXCEPTION 'Readiness requires completed service and inspection' USING ERRCODE='23514'; END IF;
    SELECT * INTO linen FROM core.rental_linen_checks WHERE turnover_id=t.id ORDER BY id DESC LIMIT 1;
    IF linen.id IS NULL THEN RAISE EXCEPTION 'Linen evidence required' USING ERRCODE='23514'; END IF;
    FOREACH cat IN ARRAY ARRAY['sheets','pillowcases','bath_towels','hand_towels','bath_mats'] LOOP
     IF (linen.counts->cat->>'clean')::integer < (v.linen_required->>cat)::integer OR (linen.counts->cat->>'missing')::integer<>0 OR (linen.counts->cat->>'damaged')::integer<>0 THEN RAISE EXCEPTION 'Linen shortage' USING ERRCODE='23514'; END IF;
    END LOOP;
   ELSIF NEW.kind='revoke-ready' AND prev IS DISTINCT FROM 'mark-ready' THEN RAISE EXCEPTION 'No readiness to revoke' USING ERRCODE='23514';
   END IF;
  END IF;
 END IF;
 RETURN NEW;
END $$;
DO $$
DECLARE t text;
BEGIN
 FOREACH t IN ARRAY ARRAY['properties','property_versions','stays','stay_versions','turnovers','turnover_events','linen_checks'] LOOP
  EXECUTE format('CREATE TRIGGER rental_validate BEFORE INSERT ON core.%I FOR EACH ROW EXECUTE FUNCTION core.rental_validate()','rental_'||t);
  EXECUTE format('CREATE TRIGGER rental_immutable BEFORE UPDATE OR DELETE ON core.%I FOR EACH ROW EXECUTE FUNCTION core.home_immutable()','rental_'||t);
  EXECUTE format('GRANT SELECT ON core.%I TO core_runtime,core_backup','rental_'||t);
  EXECUTE format('GRANT USAGE ON SEQUENCE core.%I TO core_runtime','rental_'||t||'_id_seq');
  EXECUTE format('GRANT SELECT ON SEQUENCE core.%I TO core_backup','rental_'||t||'_id_seq');
 END LOOP;
END $$;
GRANT INSERT(owner_id,property_id,request_key,payload_hash) ON core.rental_properties TO core_runtime;
GRANT INSERT(owner_id,rental_id,version,home_revision,checkin_minute,checkout_minute,cleaning_minutes,buffer_minutes,linen_required,request_key,payload_hash) ON core.rental_property_versions TO core_runtime;
GRANT INSERT(owner_id,rental_id,channel,request_key,payload_hash) ON core.rental_stays TO core_runtime;
GRANT INSERT(owner_id,rental_id,stay_id,version,status,arrival_at,departure_at,request_key,payload_hash) ON core.rental_stay_versions TO core_runtime;
GRANT INSERT(owner_id,rental_id,stay_id,property_version_id,stay_version_id,next_stay_id,next_version_id,manual_deadline,checkout_at,deadline_at,cleaning_minutes,quote_id,planning,planning_hash,supersedes,request_key,payload_hash) ON core.rental_turnovers TO core_runtime;
GRANT INSERT(owner_id,turnover_id,kind,job_id,inspection_id,evidence_hash,request_key,payload_hash) ON core.rental_turnover_events TO core_runtime;
GRANT INSERT(owner_id,turnover_id,counts,request_key,payload_hash) ON core.rental_linen_checks TO core_runtime;
