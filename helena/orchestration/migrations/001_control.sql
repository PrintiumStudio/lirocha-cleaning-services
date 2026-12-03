BEGIN;
CREATE ROLE api_tenant_a LOGIN PASSWORD :'a_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
CREATE ROLE api_tenant_b LOGIN PASSWORD :'b_password' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
REVOKE ALL ON DATABASE helena_control FROM PUBLIC;
GRANT CONNECT ON DATABASE helena_control TO api_tenant_a,api_tenant_b;
CREATE SCHEMA orchestration;
REVOKE ALL ON SCHEMA orchestration FROM PUBLIC;
GRANT USAGE ON SCHEMA orchestration TO api_tenant_a,api_tenant_b;
SET LOCAL search_path=orchestration,pg_catalog;
CREATE TABLE api_providers(
 id text PRIMARY KEY CHECK(id IN ('fixture-a','fixture-b','fixture-local')), account_key text NOT NULL,project_key text NOT NULL,model_key text NOT NULL,
 price_micro integer NOT NULL CHECK(price_micro BETWEEN 0 AND 100),price_version integer NOT NULL CHECK(price_version>0),enabled boolean NOT NULL DEFAULT true,
 failure_count integer NOT NULL DEFAULT 0 CHECK(failure_count>=0),blocked_until timestamptz NOT NULL DEFAULT '-infinity',slot_limit integer NOT NULL CHECK(slot_limit BETWEEN 1 AND 10)
);
CREATE TABLE api_quota_policies(
 scope_key text NOT NULL,seconds integer NOT NULL CHECK(seconds IN (60,3600,86400)),request_limit integer NOT NULL CHECK(request_limit BETWEEN 1 AND 100000),
 token_limit bigint NOT NULL CHECK(token_limit BETWEEN 1 AND 1000000000),micro_limit bigint NOT NULL CHECK(micro_limit BETWEEN 0 AND 1000000000),
 PRIMARY KEY(scope_key,seconds)
);
CREATE TABLE api_quota_windows(
 scope_key text NOT NULL,seconds integer NOT NULL,window_start bigint NOT NULL,requests bigint NOT NULL DEFAULT 0 CHECK(requests>=0),
 tokens bigint NOT NULL DEFAULT 0 CHECK(tokens>=0),micro bigint NOT NULL DEFAULT 0 CHECK(micro>=0),
 PRIMARY KEY(scope_key,seconds,window_start),FOREIGN KEY(scope_key,seconds) REFERENCES api_quota_policies(scope_key,seconds)
);
CREATE TABLE api_jobs(
 tenant_id uuid NOT NULL,id uuid NOT NULL,purpose text NOT NULL CHECK(purpose IN ('cleaning.help','cleaning.safety','skill.preview')),
 locale text NOT NULL CHECK(locale IN ('en-US','pt-BR','es-US')),input_tokens integer NOT NULL CHECK(input_tokens BETWEEN 1 AND 100),
 max_output_tokens integer NOT NULL CHECK(max_output_tokens BETWEEN 1 AND 100),priority integer NOT NULL CHECK(priority IN (1,2)),
 state text NOT NULL CHECK(state IN ('queued','reserved','unknown','complete','failed','expired')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),expires_at timestamptz NOT NULL,
 PRIMARY KEY(tenant_id,id)
);
CREATE INDEX api_job_queue ON api_jobs(state,priority,created_at,id);
CREATE TABLE api_attempts(
 tenant_id uuid NOT NULL,job_id uuid NOT NULL,id uuid NOT NULL DEFAULT gen_random_uuid(),ordinal integer NOT NULL CHECK(ordinal BETWEEN 1 AND 3),
 provider_id text NOT NULL REFERENCES api_providers(id),state text NOT NULL CHECK(state IN ('reserved','unknown','success','safe_failure','rate_limited','reconciled')),
 reserved_tokens integer NOT NULL CHECK(reserved_tokens BETWEEN 2 AND 200),reserved_micro integer NOT NULL CHECK(reserved_micro>=0),
 price_micro integer NOT NULL CHECK(price_micro>=0),price_version integer NOT NULL CHECK(price_version>0),
 windows jsonb NOT NULL CHECK(jsonb_typeof(windows)='array'),actual_tokens integer CHECK(actual_tokens BETWEEN 0 AND reserved_tokens),actual_micro integer CHECK(actual_micro BETWEEN 0 AND reserved_micro),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),PRIMARY KEY(tenant_id,id),UNIQUE(tenant_id,job_id,ordinal),UNIQUE(tenant_id,job_id,provider_id),
 FOREIGN KEY(tenant_id,job_id) REFERENCES api_jobs(tenant_id,id)
);
CREATE INDEX api_attempt_provider_state ON api_attempts(provider_id,state);
CREATE TABLE api_events(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),tenant_id uuid NOT NULL,job_id uuid NOT NULL,
 event text NOT NULL CHECK(event IN ('queued','reserved','success','safe_failure','rate_limited','unknown','reconciled','expired','failed')),
 created_at timestamptz NOT NULL DEFAULT clock_timestamp(),FOREIGN KEY(tenant_id,job_id) REFERENCES api_jobs(tenant_id,id)
);
INSERT INTO api_providers(id,account_key,project_key,model_key,price_micro,price_version,slot_limit) VALUES
 ('fixture-a','shared-account','shared-project','fixture-v1',2,1,3),('fixture-b','shared-account','shared-project','fixture-v2',3,1,3),('fixture-local','local-account','local-project','local-fixture-v1',0,1,3);
INSERT INTO api_quota_policies VALUES
 ('global',60,100,10000,10000),('global',3600,1000,100000,10000),('global',86400,10000,1000000,10000),
 ('tenant:11111111-1111-4111-a111-111111111111',86400,1000,100000,4000),('tenant:22222222-2222-4222-a222-222222222222',86400,1000,100000,4000),
 ('account:shared-account',60,12,2400,10000),('project:shared-project',60,12,2400,10000),
 ('account:local-account',60,12,2400,10000),('project:local-project',60,12,2400,10000),
 ('model:fixture-v1',60,12,2400,10000),('model:fixture-v2',60,12,2400,10000),('model:local-fixture-v1',60,12,2400,10000),
 ('provider:fixture-a',60,12,2400,10000),('provider:fixture-b',60,12,2400,10000),('provider:fixture-local',60,12,2400,10000);
-- Only fixed login binding, no supplied tenant. SECURITY DEFINER API has no dynamic SQL.
CREATE FUNCTION dispatch(op text,arg jsonb) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,orchestration AS $$
DECLARE t uuid;j api_jobs%ROWTYPE; a api_attempts%ROWTYPE;p api_providers%ROWTYPE;q api_quota_policies%ROWTYPE;
 k uuid; n integer; r integer; amount integer; ws bigint; now_s bigint; w jsonb; windows jsonb; ok boolean; outcome text; actual integer; attempt_count integer; head_t uuid; head_id uuid; key_count integer;
BEGIN
 t:=CASE session_user WHEN 'api_tenant_a' THEN '11111111-1111-4111-a111-111111111111'::uuid WHEN 'api_tenant_b' THEN '22222222-2222-4222-a222-222222222222'::uuid ELSE NULL END;
 IF t IS NULL OR jsonb_typeof(arg)<>'object' OR octet_length(arg::text)>2048 THEN RAISE EXCEPTION 'invalid scope'; END IF;
 k:=(arg->>'id')::uuid;
 PERFORM pg_advisory_xact_lock(771204);
 SELECT * INTO j FROM api_jobs WHERE tenant_id=t AND id=k;
 IF op='enqueue' THEN
  IF (SELECT count(*) FROM jsonb_object_keys(arg))<>5 OR NOT(arg ?& ARRAY['id','purpose','locale','input_tokens','max_output_tokens']) THEN RAISE EXCEPTION 'invalid request'; END IF;
  IF j.id IS NOT NULL THEN
   IF j.purpose<>arg->>'purpose' OR j.locale<>arg->>'locale' OR j.input_tokens<>(arg->>'input_tokens')::int OR j.max_output_tokens<>(arg->>'max_output_tokens')::int THEN RAISE EXCEPTION 'id conflict';END IF;
   RETURN jsonb_build_object('id',k,'state',j.state,'purpose',j.purpose);
  END IF;
  IF (SELECT count(*) FROM api_jobs WHERE tenant_id=t AND state IN ('queued','reserved','unknown'))>=100 THEN RETURN jsonb_build_object('id',k,'state','queue_full'); END IF;
  INSERT INTO api_jobs(tenant_id,id,purpose,locale,input_tokens,max_output_tokens,priority,state,expires_at)
  VALUES(t,k,arg->>'purpose',arg->>'locale',(arg->>'input_tokens')::int,(arg->>'max_output_tokens')::int,CASE WHEN arg->>'purpose'='cleaning.safety' THEN 1 ELSE 2 END,'queued',clock_timestamp()+interval '120 seconds');
  INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'queued');
  RETURN jsonb_build_object('id',k,'state','queued','purpose',arg->>'purpose');
 END IF;
 IF j.id IS NULL THEN RETURN jsonb_build_object('id',k,'state','not_found');END IF;
 IF op='status' THEN RETURN jsonb_build_object('id',k,'state',j.state,'purpose',j.purpose); END IF;
 IF op='reserve' THEN
  IF j.state<>'queued' THEN RETURN jsonb_build_object('id',k,'state',j.state);END IF;
  IF j.expires_at<=clock_timestamp() THEN UPDATE api_jobs SET state='expired' WHERE tenant_id=t AND id=k;INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'expired');RETURN jsonb_build_object('id',k,'state','expired');END IF;
  SELECT tenant_id,id INTO head_t,head_id FROM api_jobs WHERE state='queued' AND expires_at>clock_timestamp()
   ORDER BY CASE WHEN created_at<clock_timestamp()-interval '30 seconds' THEN 0 ELSE priority END,created_at,tenant_id,id LIMIT 1;
  IF head_t<>t OR head_id<>k THEN RETURN jsonb_build_object('id',k,'state','deferred');END IF;
  SELECT count(*) INTO attempt_count FROM api_attempts WHERE tenant_id=t AND job_id=k;
  IF attempt_count>=3 THEN UPDATE api_jobs SET state='failed' WHERE tenant_id=t AND id=k;INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'failed');RETURN jsonb_build_object('id',k,'state','failed');END IF;
  IF jsonb_typeof(arg->'providers')<>'array' OR jsonb_array_length(arg->'providers')>3 THEN RAISE EXCEPTION 'invalid providers';END IF;
  r:=j.input_tokens+j.max_output_tokens;now_s:=floor(extract(epoch FROM clock_timestamp()))::bigint;
  FOR p IN SELECT pp.* FROM api_providers pp WHERE pp.enabled AND pp.blocked_until<=clock_timestamp()
   AND pp.id IN (SELECT jsonb_array_elements_text(arg->'providers'))
   AND (pp.id<>'fixture-local' OR j.purpose='cleaning.help')
   AND NOT EXISTS(SELECT 1 FROM api_attempts aa WHERE aa.tenant_id=t AND aa.job_id=k AND aa.provider_id=pp.id)
   ORDER BY pp.price_micro,pp.id
  LOOP
   IF (SELECT count(*) FROM api_attempts WHERE provider_id=p.id AND state IN ('reserved','unknown'))>=p.slot_limit THEN CONTINUE;END IF;
   amount:=r*p.price_micro;ok:=true;windows:='[]'::jsonb;key_count:=0;
   FOR q IN SELECT * FROM api_quota_policies WHERE scope_key IN ('global','tenant:'||t::text,'account:'||p.account_key,'project:'||p.project_key,'model:'||p.model_key,'provider:'||p.id) ORDER BY scope_key,seconds
   LOOP
    key_count:=key_count+1;ws:=now_s-mod(now_s,q.seconds);
    INSERT INTO api_quota_windows(scope_key,seconds,window_start) VALUES(q.scope_key,q.seconds,ws) ON CONFLICT DO NOTHING;
    IF EXISTS(SELECT 1 FROM api_quota_windows z WHERE z.scope_key=q.scope_key AND z.seconds=q.seconds AND z.window_start=ws AND (z.requests+1>q.request_limit OR z.tokens+r>q.token_limit OR z.micro+amount>q.micro_limit)) THEN ok:=false;EXIT;END IF;
    windows:=windows||jsonb_build_array(jsonb_build_object('scope',q.scope_key,'seconds',q.seconds,'start',ws));
   END LOOP;
   IF NOT ok OR key_count<>8 THEN CONTINUE;END IF;
   FOR w IN SELECT value FROM jsonb_array_elements(windows) LOOP
    UPDATE api_quota_windows SET requests=requests+1,tokens=tokens+r,micro=micro+amount WHERE scope_key=w->>'scope' AND seconds=(w->>'seconds')::int AND window_start=(w->>'start')::bigint;
   END LOOP;
   INSERT INTO api_attempts(tenant_id,job_id,ordinal,provider_id,state,reserved_tokens,reserved_micro,price_micro,price_version,windows)
    VALUES(t,k,attempt_count+1,p.id,'reserved',r,amount,p.price_micro,p.price_version,windows) RETURNING * INTO a;
   UPDATE api_jobs SET state='reserved' WHERE tenant_id=t AND id=k;
   INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'reserved');
   RETURN jsonb_build_object('id',k,'state','reserved','attempt',a.id,'provider',p.id,'reserved_tokens',r,'reserved_micro',amount,'price_version',p.price_version);
  END LOOP;
  IF attempt_count>0 AND NOT EXISTS(SELECT 1 FROM api_providers pp WHERE (pp.id<>'fixture-local' OR j.purpose='cleaning.help') AND NOT EXISTS(SELECT 1 FROM api_attempts aa WHERE aa.tenant_id=t AND aa.job_id=k AND aa.provider_id=pp.id)) THEN
   UPDATE api_jobs SET state='failed' WHERE tenant_id=t AND id=k;INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'failed');RETURN jsonb_build_object('id',k,'state','failed');END IF;
  RETURN jsonb_build_object('id',k,'state','deferred');
 END IF;
 IF op NOT IN ('finish','reconcile') THEN RAISE EXCEPTION 'invalid operation';END IF;
 SELECT * INTO a FROM api_attempts WHERE tenant_id=t AND job_id=k AND id=(arg->>'attempt')::uuid;
 IF a.id IS NULL THEN RETURN jsonb_build_object('id',k,'state','not_found');END IF;
 IF op='finish' AND a.state<>'reserved' OR op='reconcile' AND a.state<>'unknown' THEN RETURN jsonb_build_object('id',k,'state',j.state,'duplicate',true);END IF;
 outcome:=CASE WHEN op='reconcile' THEN 'reconciled' ELSE arg->>'outcome' END;actual:=(arg->>'tokens')::int;
 IF outcome NOT IN ('success','safe_failure','rate_limited','unknown','reconciled') OR actual<0 OR actual>a.reserved_tokens OR (outcome NOT IN ('success','reconciled') AND actual<>0) THEN RAISE EXCEPTION 'invalid usage';END IF;
 IF outcome='unknown' THEN
  UPDATE api_attempts SET state='unknown' WHERE tenant_id=t AND id=a.id;
  UPDATE api_jobs SET state='unknown' WHERE tenant_id=t AND id=k;
  INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,'unknown');
  RETURN jsonb_build_object('id',k,'state','unknown','attempt',a.id,'provider',a.provider_id);
 END IF;
 amount:=actual*a.price_micro;
 FOR w IN SELECT value FROM jsonb_array_elements(a.windows) LOOP
  UPDATE api_quota_windows SET tokens=tokens-a.reserved_tokens+actual,micro=micro-a.reserved_micro+amount WHERE scope_key=w->>'scope' AND seconds=(w->>'seconds')::int AND window_start=(w->>'start')::bigint;
 END LOOP;
 UPDATE api_attempts SET state=outcome,actual_tokens=actual,actual_micro=amount WHERE tenant_id=t AND id=a.id;
 IF outcome='success' THEN
  UPDATE api_providers SET failure_count=0 WHERE id=a.provider_id;
  UPDATE api_jobs SET state='complete' WHERE tenant_id=t AND id=k;
 ELSIF outcome='reconciled' THEN UPDATE api_jobs SET state='failed' WHERE tenant_id=t AND id=k;
 ELSE
  n:=greatest(0,least(60,COALESCE((arg->>'retry_after')::int,0)));
  UPDATE api_providers SET failure_count=failure_count+1,blocked_until=greatest(blocked_until,clock_timestamp()+make_interval(secs=>greatest(n,CASE WHEN failure_count>=1 THEN 30 ELSE 1 END)+floor(random()*2)::int)) WHERE id=a.provider_id;
  UPDATE api_jobs SET state=CASE WHEN a.ordinal>=3 THEN 'failed' ELSE 'queued' END WHERE tenant_id=t AND id=k;
 END IF;
 INSERT INTO api_events(tenant_id,job_id,event) VALUES(t,k,outcome);
 SELECT * INTO j FROM api_jobs WHERE tenant_id=t AND id=k;
 RETURN jsonb_build_object('id',k,'state',j.state,'purpose',j.purpose,'provider',a.provider_id,'attempt',a.id,'actual_tokens',actual,'actual_micro',amount);
END;
$$;
REVOKE ALL ON ALL TABLES IN SCHEMA orchestration FROM PUBLIC;
REVOKE ALL ON FUNCTION dispatch(text,jsonb) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION dispatch(text,jsonb) TO api_tenant_a,api_tenant_b;
COMMIT;
