-- Stage 10J: isolated internal training, immutable published versions and evidence.
CREATE TABLE core.academy_courses (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, owner_id bigint NOT NULL REFERENCES core.users(id),
 code varchar(40) NOT NULL CHECK(code ~ '^[A-Z][A-Z0-9-]{1,39}$'),
 title varchar(100) NOT NULL CHECK(length(trim(title))>0),
 skill varchar(40) NOT NULL CHECK(skill ~ '^[a-z][a-z0-9_-]{1,39}$'),
 request_key uuid NOT NULL, payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),
 created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(id,owner_id), UNIQUE(owner_id,code), UNIQUE(owner_id,request_key)
);
CREATE TABLE core.academy_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,course_id bigint NOT NULL,
 version integer NOT NULL CHECK(version BETWEEN 1 AND 10000),
 lessons jsonb NOT NULL CHECK(jsonb_typeof(lessons)='array' AND jsonb_array_length(lessons) BETWEEN 1 AND 20 AND octet_length(lessons::text)<=32768),
 questions jsonb NOT NULL CHECK(jsonb_typeof(questions)='array' AND jsonb_array_length(questions) BETWEEN 1 AND 20 AND octet_length(questions::text)<=32768),
 passing_score integer NOT NULL CHECK(passing_score BETWEEN 80 AND 100), validity_days integer NOT NULL CHECK(validity_days BETWEEN 30 AND 730),
 practical_required boolean NOT NULL,
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id),UNIQUE(id,owner_id,course_id),UNIQUE(course_id,version),UNIQUE(owner_id,request_key),
 FOREIGN KEY(course_id,owner_id) REFERENCES core.academy_courses(id,owner_id)
);
CREATE TABLE core.academy_paths (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL REFERENCES core.users(id),
 code varchar(40) NOT NULL CHECK(code ~ '^[A-Z][A-Z0-9-]{1,39}$'),title varchar(100) NOT NULL CHECK(length(trim(title))>0),
 version_ids jsonb NOT NULL CHECK(jsonb_typeof(version_ids)='array' AND jsonb_array_length(version_ids) BETWEEN 1 AND 10 AND octet_length(version_ids::text)<=2048),
 ordered boolean NOT NULL,
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id),UNIQUE(owner_id,code),UNIQUE(owner_id,request_key)
);
CREATE TABLE core.academy_enrollments (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,team_id bigint NOT NULL REFERENCES core.team_members(id),
 course_id bigint NOT NULL,version_id bigint NOT NULL,path_id bigint,prior_id bigint,
 due_on date NOT NULL,cycle integer NOT NULL CHECK(cycle BETWEEN 1 AND 10000),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id,team_id),UNIQUE(id,owner_id,team_id,version_id),UNIQUE(owner_id,team_id,course_id,cycle),UNIQUE(prior_id),UNIQUE(owner_id,team_id,request_key),
 FOREIGN KEY(version_id,owner_id,course_id) REFERENCES core.academy_versions(id,owner_id,course_id),
 FOREIGN KEY(path_id,owner_id) REFERENCES core.academy_paths(id,owner_id),
 FOREIGN KEY(prior_id,owner_id,team_id) REFERENCES core.academy_enrollments(id,owner_id,team_id),
 CHECK((cycle=1)=(prior_id IS NULL))
);
CREATE TABLE core.academy_progress_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,team_id bigint NOT NULL,
 enrollment_id bigint NOT NULL,account_id bigint NOT NULL,
 kind text NOT NULL CHECK(kind IN ('lesson','review')),lesson_key varchar(32),attempt_number integer NOT NULL CHECK(attempt_number BETWEEN 0 AND 3),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(enrollment_id,owner_id,team_id) REFERENCES core.academy_enrollments(id,owner_id,team_id),
 FOREIGN KEY(account_id,owner_id,team_id) REFERENCES core.professional_accounts(id,owner_id,team_id),
 UNIQUE(owner_id,team_id,request_key),
 CHECK((kind='lesson' AND lesson_key IS NOT NULL AND attempt_number=0) OR (kind='review' AND lesson_key IS NULL AND attempt_number BETWEEN 1 AND 2))
);
CREATE UNIQUE INDEX academy_lesson_once ON core.academy_progress_events(enrollment_id,lesson_key) WHERE kind='lesson';
CREATE UNIQUE INDEX academy_review_once ON core.academy_progress_events(enrollment_id,attempt_number) WHERE kind='review';
CREATE TABLE core.academy_attempts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,team_id bigint NOT NULL,enrollment_id bigint NOT NULL,account_id bigint NOT NULL,
 number integer NOT NULL CHECK(number BETWEEN 1 AND 3),
 answers jsonb NOT NULL CHECK(jsonb_typeof(answers)='object' AND octet_length(answers::text)<=4096),
 score integer NOT NULL CHECK(score BETWEEN 0 AND 100),safety_passed boolean NOT NULL,passed boolean NOT NULL,
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,enrollment_id,owner_id,team_id),UNIQUE(enrollment_id,number),UNIQUE(owner_id,team_id,request_key),
 FOREIGN KEY(enrollment_id,owner_id,team_id) REFERENCES core.academy_enrollments(id,owner_id,team_id),
 FOREIGN KEY(account_id,owner_id,team_id) REFERENCES core.professional_accounts(id,owner_id,team_id)
);
CREATE TABLE core.academy_practical_reviews (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,team_id bigint NOT NULL,enrollment_id bigint NOT NULL,
 attempt_id bigint NOT NULL,passed boolean NOT NULL,
 evidence_code varchar(48) NOT NULL CHECK(evidence_code ~ '^SYN-[A-Z0-9][A-Z0-9-]{0,43}$'),
 rubric jsonb NOT NULL CHECK(jsonb_typeof(rubric)='object' AND octet_length(rubric::text)<=1024),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(owner_id,request_key),
 FOREIGN KEY(attempt_id,enrollment_id,owner_id,team_id) REFERENCES core.academy_attempts(id,enrollment_id,owner_id,team_id),
 FOREIGN KEY(enrollment_id,owner_id,team_id) REFERENCES core.academy_enrollments(id,owner_id,team_id)
);
CREATE TABLE core.academy_certificates (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,team_id bigint NOT NULL,enrollment_id bigint NOT NULL,version_id bigint NOT NULL,
 attempt_id bigint NOT NULL,code varchar(40) NOT NULL CHECK(code ~ '^SYN-LRA-[A-F0-9]{24}$'),
 issued_on date NOT NULL,expires_on date NOT NULL CHECK(expires_on>issued_on),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(id,owner_id),UNIQUE(enrollment_id),UNIQUE(code),UNIQUE(owner_id,request_key),
 FOREIGN KEY(enrollment_id,owner_id,team_id,version_id) REFERENCES core.academy_enrollments(id,owner_id,team_id,version_id),
 FOREIGN KEY(attempt_id,enrollment_id,owner_id,team_id) REFERENCES core.academy_attempts(id,enrollment_id,owner_id,team_id)
);
CREATE TABLE core.academy_certificate_events (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,owner_id bigint NOT NULL,certificate_id bigint NOT NULL,
 reason text NOT NULL CHECK(reason IN ('issued_in_error','procedure_changed','assessment_invalid','other')),
 request_key uuid NOT NULL,payload_hash char(64) NOT NULL CHECK(payload_hash ~ '^[a-f0-9]{64}$'),created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(certificate_id),UNIQUE(owner_id,request_key),
 FOREIGN KEY(certificate_id,owner_id) REFERENCES core.academy_certificates(id,owner_id)
);
CREATE INDEX academy_enrollments_team ON core.academy_enrollments(owner_id,team_id,id);
CREATE INDEX academy_progress_enrollment ON core.academy_progress_events(enrollment_id,id);
CREATE INDEX academy_practical_enrollment ON core.academy_practical_reviews(enrollment_id,id);
CREATE INDEX academy_cert_team ON core.academy_certificates(owner_id,team_id,expires_on);
CREATE FUNCTION core.academy_validate() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v core.academy_versions%ROWTYPE; e core.academy_enrollments%ROWTYPE; prior core.academy_enrollments%ROWTYPE;
 a core.academy_attempts%ROWTYPE; p core.academy_paths%ROWTYPE; c core.academy_certificates%ROWTYPE;
 item jsonb; k text; correct integer:=0; n integer:=0; safe boolean:=true; scored integer; passed_theory boolean;
 today date:=(now() AT TIME ZONE 'America/New_York')::date; count_attempt integer; pv bigint; before_v bigint;
BEGIN
 PERFORM pg_advisory_xact_lock(hashtextextended('academy-intelligence:v1',0));
 IF NOT EXISTS(SELECT 1 FROM core.service_area WHERE singleton AND owner_id=NEW.owner_id) THEN RAISE EXCEPTION 'Academy owner scope' USING ERRCODE='23514'; END IF;
 IF TG_TABLE_NAME='academy_versions' THEN
  IF NEW.version<>COALESCE((SELECT max(version)+1 FROM core.academy_versions WHERE course_id=NEW.course_id),1) THEN RAISE EXCEPTION 'Version sequence' USING ERRCODE='23514'; END IF;
  IF EXISTS(SELECT 1 FROM jsonb_array_elements(NEW.lessons) l WHERE jsonb_typeof(l)<>'object' OR NOT (l ?& ARRAY['key','title','body']) OR jsonb_typeof(l->'key')<>'string' OR jsonb_typeof(l->'title')<>'string' OR jsonb_typeof(l->'body')<>'string' OR l->>'key' !~ '^[a-z][a-z0-9_-]{0,31}$') OR
     (SELECT count(DISTINCT l->>'key') FROM jsonb_array_elements(NEW.lessons) l)<>jsonb_array_length(NEW.lessons) OR
     EXISTS(SELECT 1 FROM jsonb_array_elements(NEW.questions) q WHERE jsonb_typeof(q)<>'object' OR NOT (q ?& ARRAY['key','prompt','options','correct','safety']) OR jsonb_typeof(q->'key')<>'string' OR q->>'key' !~ '^[a-z][a-z0-9_-]{0,31}$' OR jsonb_typeof(q->'prompt')<>'string' OR jsonb_typeof(q->'options')<>'array' OR jsonb_typeof(q->'correct')<>'number' OR jsonb_typeof(q->'safety')<>'boolean' OR q->>'correct' !~ '^[0-3]$') OR
     (SELECT count(DISTINCT q->>'key') FROM jsonb_array_elements(NEW.questions) q)<>jsonb_array_length(NEW.questions)
  THEN RAISE EXCEPTION 'Invalid curriculum' USING ERRCODE='23514'; END IF;
  IF EXISTS(SELECT 1 FROM core.academy_courses WHERE id=NEW.course_id AND skill='chemical_safety') AND NOT EXISTS(SELECT 1 FROM jsonb_array_elements(NEW.questions) q WHERE q->'safety'='true'::jsonb) THEN RAISE EXCEPTION 'Safety question required' USING ERRCODE='23514'; END IF;
  FOR item IN SELECT * FROM jsonb_array_elements(NEW.questions) LOOP
   IF jsonb_array_length(item->'options') NOT BETWEEN 2 AND 4 OR (item->>'correct')::integer>=jsonb_array_length(item->'options') OR EXISTS(SELECT 1 FROM jsonb_array_elements(item->'options') x WHERE jsonb_typeof(x)<>'string') THEN RAISE EXCEPTION 'Invalid choices' USING ERRCODE='23514'; END IF;
  END LOOP;
 ELSIF TG_TABLE_NAME='academy_paths' THEN
  FOR item IN SELECT * FROM jsonb_array_elements(NEW.version_ids) LOOP
   IF jsonb_typeof(item)<>'number' OR item::text !~ '^[1-9][0-9]{0,15}$' OR NOT EXISTS(SELECT 1 FROM core.academy_versions WHERE id=(item::text)::bigint AND owner_id=NEW.owner_id) THEN RAISE EXCEPTION 'Unknown path version' USING ERRCODE='23514'; END IF;
  END LOOP;
  IF (SELECT count(DISTINCT vv.course_id) FROM jsonb_array_elements_text(NEW.version_ids) x JOIN core.academy_versions vv ON vv.id=x::bigint)<>jsonb_array_length(NEW.version_ids) THEN RAISE EXCEPTION 'Duplicate path course' USING ERRCODE='23514'; END IF;
 ELSIF TG_TABLE_NAME='academy_enrollments' THEN
  IF NOT EXISTS(SELECT 1 FROM core.team_members WHERE id=NEW.team_id AND active) OR NEW.due_on<today OR NEW.due_on>today+366 THEN RAISE EXCEPTION 'Invalid learner or due date' USING ERRCODE='23514'; END IF;
  IF NEW.path_id IS NOT NULL THEN
   SELECT * INTO p FROM core.academy_paths WHERE id=NEW.path_id AND owner_id=NEW.owner_id;
   IF NOT FOUND OR NOT p.version_ids @> jsonb_build_array(NEW.version_id) THEN RAISE EXCEPTION 'Enrollment outside path' USING ERRCODE='23514'; END IF;
  END IF;
  IF NEW.prior_id IS NOT NULL THEN
   SELECT * INTO prior FROM core.academy_enrollments WHERE id=NEW.prior_id AND owner_id=NEW.owner_id AND team_id=NEW.team_id;
   IF NOT FOUND OR prior.course_id<>NEW.course_id OR NEW.cycle<>prior.cycle+1 OR NOT (
     EXISTS(SELECT 1 FROM core.academy_certificates x WHERE x.enrollment_id=prior.id AND (x.expires_on<=today+30 OR EXISTS(SELECT 1 FROM core.academy_certificate_events z WHERE z.certificate_id=x.id))) OR
     EXISTS(SELECT 1 FROM core.academy_attempts WHERE enrollment_id=prior.id AND number=3 AND NOT passed) OR
     ((SELECT version FROM core.academy_versions WHERE id=NEW.version_id)>(SELECT version FROM core.academy_versions WHERE id=prior.version_id))
   ) THEN RAISE EXCEPTION 'Invalid renewal cycle' USING ERRCODE='23514'; END IF;
  END IF;
 ELSIF TG_TABLE_NAME IN ('academy_progress_events','academy_attempts','academy_practical_reviews','academy_certificates') THEN
  SELECT * INTO e FROM core.academy_enrollments WHERE id=NEW.enrollment_id AND owner_id=NEW.owner_id AND team_id=NEW.team_id;
  IF NOT FOUND OR NOT EXISTS(SELECT 1 FROM core.team_members WHERE id=e.team_id AND active) OR EXISTS(SELECT 1 FROM core.academy_enrollments WHERE prior_id=e.id) OR EXISTS(SELECT 1 FROM core.academy_certificates WHERE enrollment_id=e.id) THEN RAISE EXCEPTION 'Closed or unknown enrollment' USING ERRCODE='23514'; END IF;
  SELECT * INTO v FROM core.academy_versions WHERE id=e.version_id;
  IF e.path_id IS NOT NULL THEN
   SELECT * INTO p FROM core.academy_paths WHERE id=e.path_id;
   IF p.ordered THEN
    FOR before_v IN SELECT value::bigint FROM jsonb_array_elements_text(p.version_ids) LOOP
     EXIT WHEN before_v=e.version_id;
     IF NOT EXISTS(SELECT 1 FROM core.academy_certificates x WHERE x.owner_id=e.owner_id AND x.team_id=e.team_id AND x.version_id=before_v AND x.expires_on>=today AND NOT EXISTS(SELECT 1 FROM core.academy_certificate_events z WHERE z.certificate_id=x.id)) THEN RAISE EXCEPTION 'Prerequisite certificate required' USING ERRCODE='23514'; END IF;
    END LOOP;
   END IF;
  END IF;
  SELECT count(*) INTO count_attempt FROM core.academy_attempts WHERE enrollment_id=e.id;
  IF TG_TABLE_NAME IN ('academy_progress_events','academy_attempts') THEN
   IF NOT EXISTS(SELECT 1 FROM core.professional_accounts pa WHERE pa.id=NEW.account_id AND pa.owner_id=e.owner_id AND pa.team_id=e.team_id AND pa.expires_at>now() AND NOT EXISTS(SELECT 1 FROM core.professional_revocations pr WHERE pr.account_id=pa.id)) THEN RAISE EXCEPTION 'Invalid learner credential' USING ERRCODE='23514'; END IF;
  END IF;
  IF TG_TABLE_NAME='academy_progress_events' THEN
   IF NEW.kind='lesson' THEN
    IF count_attempt<>0 OR NOT EXISTS(SELECT 1 FROM jsonb_array_elements(v.lessons) l WHERE l->>'key'=NEW.lesson_key) THEN RAISE EXCEPTION 'Invalid lesson completion' USING ERRCODE='23514'; END IF;
   ELSE
    IF NEW.attempt_number<>count_attempt OR NOT EXISTS(SELECT 1 FROM core.academy_attempts WHERE enrollment_id=e.id AND number=count_attempt AND NOT passed) THEN RAISE EXCEPTION 'Review only after failed attempt' USING ERRCODE='23514'; END IF;
   END IF;
  ELSIF TG_TABLE_NAME='academy_attempts' THEN
   IF NEW.number<>count_attempt+1 OR EXISTS(SELECT 1 FROM core.academy_attempts WHERE enrollment_id=e.id AND passed) OR
      (SELECT count(*) FROM core.academy_progress_events WHERE enrollment_id=e.id AND kind='lesson')<>jsonb_array_length(v.lessons) OR
      (count_attempt>0 AND NOT EXISTS(SELECT 1 FROM core.academy_progress_events WHERE enrollment_id=e.id AND kind='review' AND attempt_number=count_attempt))
   THEN RAISE EXCEPTION 'Assessment prerequisites' USING ERRCODE='23514'; END IF;
   IF (SELECT count(*) FROM jsonb_object_keys(NEW.answers))<>jsonb_array_length(v.questions) THEN RAISE EXCEPTION 'Incomplete answers' USING ERRCODE='23514'; END IF;
   FOR item IN SELECT * FROM jsonb_array_elements(v.questions) LOOP
    k:=item->>'key';n:=n+1;
    IF NOT NEW.answers ? k OR jsonb_typeof(NEW.answers->k)<>'number' OR NEW.answers->>k !~ '^[0-3]$' OR (NEW.answers->>k)::integer>=jsonb_array_length(item->'options') THEN RAISE EXCEPTION 'Invalid answer' USING ERRCODE='23514'; END IF;
    IF (NEW.answers->>k)::integer=(item->>'correct')::integer THEN correct:=correct+1;
    ELSIF (item->>'safety')::boolean THEN safe:=false; END IF;
   END LOOP;
   scored:=(100*correct)/n;passed_theory:=scored>=v.passing_score AND safe;
   IF NEW.score<>scored OR NEW.safety_passed<>safe OR NEW.passed<>passed_theory THEN RAISE EXCEPTION 'Forged assessment score' USING ERRCODE='23514'; END IF;
  ELSIF TG_TABLE_NAME='academy_practical_reviews' THEN
   IF NOT v.practical_required OR NOT EXISTS(SELECT 1 FROM core.academy_attempts WHERE id=NEW.attempt_id AND enrollment_id=e.id AND passed) OR
      (SELECT count(*) FROM jsonb_object_keys(NEW.rubric))<>3 OR NOT NEW.rubric ?& ARRAY['procedure','safety','quality'] OR
      EXISTS(SELECT 1 FROM jsonb_each(NEW.rubric) r WHERE jsonb_typeof(r.value)<>'boolean') OR
      NEW.passed<>(NEW.rubric @> '{"procedure":true,"safety":true,"quality":true}'::jsonb) OR
      EXISTS(SELECT 1 FROM core.academy_practical_reviews WHERE enrollment_id=e.id AND passed)
   THEN RAISE EXCEPTION 'Invalid practical assessment' USING ERRCODE='23514'; END IF;
  ELSE
   SELECT * INTO a FROM core.academy_attempts WHERE id=NEW.attempt_id AND enrollment_id=e.id AND passed;
   IF NOT FOUND OR NEW.version_id<>e.version_id OR NEW.issued_on<>today OR NEW.expires_on<>today+v.validity_days OR
      (v.practical_required AND NOT EXISTS(SELECT 1 FROM core.academy_practical_reviews WHERE enrollment_id=e.id AND attempt_id=a.id AND passed))
   THEN RAISE EXCEPTION 'Certificate eligibility' USING ERRCODE='23514'; END IF;
  END IF;
 END IF;
 RETURN NEW;
END $$;
DO $$
DECLARE t text;
BEGIN
 FOREACH t IN ARRAY ARRAY['courses','versions','paths','enrollments','progress_events','attempts','practical_reviews','certificates','certificate_events'] LOOP
  EXECUTE format('CREATE TRIGGER academy_validate BEFORE INSERT ON core.%I FOR EACH ROW EXECUTE FUNCTION core.academy_validate()','academy_'||t);
  EXECUTE format('CREATE TRIGGER academy_immutable BEFORE UPDATE OR DELETE ON core.%I FOR EACH ROW EXECUTE FUNCTION core.home_immutable()','academy_'||t);
  EXECUTE format('GRANT SELECT ON core.%I TO core_runtime,core_backup','academy_'||t);
  EXECUTE format('GRANT USAGE ON SEQUENCE core.%I TO core_runtime','academy_'||t||'_id_seq');
  EXECUTE format('GRANT SELECT ON SEQUENCE core.%I TO core_backup','academy_'||t||'_id_seq');
 END LOOP;
END $$;
GRANT INSERT(owner_id,code,title,skill,request_key,payload_hash) ON core.academy_courses TO core_runtime;
GRANT INSERT(owner_id,course_id,version,lessons,questions,passing_score,validity_days,practical_required,request_key,payload_hash) ON core.academy_versions TO core_runtime;
GRANT INSERT(owner_id,code,title,version_ids,ordered,request_key,payload_hash) ON core.academy_paths TO core_runtime;
GRANT INSERT(owner_id,team_id,course_id,version_id,path_id,prior_id,due_on,cycle,request_key,payload_hash) ON core.academy_enrollments TO core_runtime;
GRANT INSERT(owner_id,team_id,enrollment_id,account_id,kind,lesson_key,attempt_number,request_key,payload_hash) ON core.academy_progress_events TO core_runtime;
GRANT INSERT(owner_id,team_id,enrollment_id,account_id,number,answers,score,safety_passed,passed,request_key,payload_hash) ON core.academy_attempts TO core_runtime;
GRANT INSERT(owner_id,team_id,enrollment_id,attempt_id,passed,evidence_code,rubric,request_key,payload_hash) ON core.academy_practical_reviews TO core_runtime;
GRANT INSERT(owner_id,team_id,enrollment_id,version_id,attempt_id,code,issued_on,expires_on,request_key,payload_hash) ON core.academy_certificates TO core_runtime;
GRANT INSERT(owner_id,certificate_id,reason,request_key,payload_hash) ON core.academy_certificate_events TO core_runtime;
