CREATE TABLE core.tenant_binding(singleton boolean PRIMARY KEY DEFAULT true CHECK(singleton),organization_id uuid UNIQUE NOT NULL,manifest_hash char(64) NOT NULL CHECK(manifest_hash~'^[a-f0-9]{64}$'),owner_id bigint NOT NULL REFERENCES core.users(id),bound_at timestamptz NOT NULL DEFAULT now());
CREATE TABLE core.tenant_member_invites(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,email text NOT NULL CHECK(email=lower(email)),role text NOT NULL CHECK(role IN ('staff','viewer')),token_hash char(64) UNIQUE NOT NULL,owner_id bigint NOT NULL REFERENCES core.users(id),expires_at timestamptz NOT NULL,request_key uuid UNIQUE NOT NULL,created_at timestamptz NOT NULL DEFAULT now());
CREATE TABLE core.tenant_member_events(id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,invite_id bigint REFERENCES core.tenant_member_invites(id),user_id bigint REFERENCES core.users(id),kind text NOT NULL CHECK(kind IN ('redeemed','revoked','deactivated')),request_key uuid UNIQUE NOT NULL,created_at timestamptz NOT NULL DEFAULT now(),CHECK((kind='redeemed' AND invite_id IS NOT NULL AND user_id IS NOT NULL) OR (kind='revoked' AND invite_id IS NOT NULL AND user_id IS NULL) OR (kind='deactivated' AND invite_id IS NULL AND user_id IS NOT NULL)),UNIQUE(invite_id));
CREATE TRIGGER immutable_binding BEFORE UPDATE OR DELETE ON core.tenant_binding FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER immutable_invites BEFORE UPDATE OR DELETE ON core.tenant_member_invites FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
CREATE TRIGGER immutable_member_events BEFORE UPDATE OR DELETE ON core.tenant_member_events FOR EACH ROW EXECUTE FUNCTION core.home_immutable();
GRANT SELECT ON core.tenant_binding,core.tenant_member_invites,core.tenant_member_events TO core_backup;
GRANT SELECT ON core.tenant_binding TO core_runtime;
CREATE FUNCTION core.tenant_owner_session(p_token char(64)) RETURNS bigint LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,core AS $$
 SELECT u.id FROM core.tenant_binding b JOIN core.users u ON u.id=b.owner_id JOIN core.roles r ON r.id=u.role_id AND r.name='owner' JOIN core.auth_sessions s ON s.user_id=u.id WHERE u.active AND s.token_hash=p_token AND s.revoked_at IS NULL AND s.expires_at>now()
$$;
CREATE FUNCTION core.tenant_members(p_token char(64)) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,core AS $$
DECLARE o bigint; BEGIN o:=core.tenant_owner_session(p_token);IF o IS NULL THEN RAISE EXCEPTION 'Forbidden' USING ERRCODE='42501'; END IF;
 RETURN jsonb_build_object('users',(SELECT coalesce(jsonb_agg(to_jsonb(x)),'[]') FROM (SELECT u.id,u.email,r.name role,u.active FROM core.users u JOIN core.roles r ON r.id=u.role_id ORDER BY u.id LIMIT 500)x),'invites',(SELECT coalesce(jsonb_agg(to_jsonb(x)),'[]') FROM (SELECT i.id,i.email,i.role,i.expires_at,e.kind FROM core.tenant_member_invites i LEFT JOIN core.tenant_member_events e ON e.invite_id=i.id ORDER BY i.id DESC LIMIT 250)x),'active_seats',(SELECT count(*) FROM core.users WHERE active)); END $$;
CREATE FUNCTION core.tenant_invite(p_token char(64),p_email text,p_role text,p_hash char(64),p_key uuid,p_seats integer) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,core AS $$
DECLARE o bigint; v bigint; BEGIN PERFORM pg_advisory_xact_lock(781218);o:=core.tenant_owner_session(p_token);
 IF o IS NULL THEN RAISE EXCEPTION 'Forbidden' USING ERRCODE='42501'; END IF;
 IF p_seats NOT BETWEEN 1 AND 250 OR (SELECT count(*) FROM core.users WHERE active)>=p_seats OR (SELECT count(*) FROM core.tenant_member_invites WHERE expires_at>now())>=250 OR EXISTS(SELECT 1 FROM core.users WHERE email=p_email) OR EXISTS(SELECT 1 FROM core.tenant_member_invites i WHERE email=p_email AND expires_at>now() AND NOT EXISTS(SELECT 1 FROM core.tenant_member_events e WHERE e.invite_id=i.id)) THEN RAISE EXCEPTION 'Invitation conflict' USING ERRCODE='23514'; END IF;
 INSERT INTO core.tenant_member_invites(email,role,token_hash,owner_id,expires_at,request_key) VALUES(p_email,p_role,p_hash,o,now()+interval '24 hours',p_key) RETURNING id INTO v; RETURN v; END $$;
CREATE FUNCTION core.tenant_redeem(p_hash char(64),p_password text,p_key uuid,p_seats integer) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,core AS $$
DECLARE i record; v bigint; BEGIN PERFORM pg_advisory_xact_lock(781218);
 SELECT * INTO i FROM core.tenant_member_invites WHERE token_hash=p_hash AND expires_at>now();
 IF i.id IS NULL OR EXISTS(SELECT 1 FROM core.tenant_member_events WHERE invite_id=i.id) OR NOT EXISTS(SELECT 1 FROM core.tenant_binding b JOIN core.users u ON u.id=b.owner_id AND u.active WHERE b.owner_id=i.owner_id) THEN RAISE EXCEPTION 'Invalid invite' USING ERRCODE='42501'; END IF;
 IF p_seats NOT BETWEEN 1 AND 250 OR (SELECT count(*) FROM core.users WHERE active)>=p_seats OR p_password !~ '^\$2[aby]\$[0-9]{2}\$[./A-Za-z0-9]{53}$' THEN RAISE EXCEPTION 'Seat or password conflict' USING ERRCODE='23514'; END IF;
 INSERT INTO core.users(email,role_id,password_hash) SELECT i.email,id,p_password FROM core.roles WHERE name=i.role RETURNING id INTO v;
 INSERT INTO core.tenant_member_events(invite_id,user_id,kind,request_key) VALUES(i.id,v,'redeemed',p_key); RETURN v; END $$;
CREATE FUNCTION core.tenant_member_event(p_token char(64),p_id bigint,p_kind text,p_key uuid) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,core AS $$
DECLARE o bigint; v bigint; BEGIN PERFORM pg_advisory_xact_lock(781218);o:=core.tenant_owner_session(p_token);IF o IS NULL THEN RAISE EXCEPTION 'Forbidden' USING ERRCODE='42501'; END IF;
 IF p_kind='revoked' THEN
  IF NOT EXISTS(SELECT 1 FROM core.tenant_member_invites WHERE id=p_id AND owner_id=o) THEN RAISE EXCEPTION 'Unknown invite' USING ERRCODE='23514'; END IF;
  INSERT INTO core.tenant_member_events(invite_id,kind,request_key) VALUES(p_id,p_kind,p_key) RETURNING id INTO v;
 ELSIF p_kind='deactivated' THEN
  UPDATE core.users SET active=false,updated_at=now() WHERE id=p_id AND active AND role_id IN(SELECT id FROM core.roles WHERE name IN('staff','viewer'));
  IF NOT FOUND THEN RAISE EXCEPTION 'Invalid member' USING ERRCODE='23514'; END IF;
  UPDATE core.auth_sessions SET revoked_at=now() WHERE user_id=p_id AND revoked_at IS NULL;
  INSERT INTO core.tenant_member_events(user_id,kind,request_key) VALUES(p_id,p_kind,p_key) RETURNING id INTO v;
 ELSE RAISE EXCEPTION 'Invalid event' USING ERRCODE='23514'; END IF; RETURN v; END $$;
REVOKE ALL ON FUNCTION core.tenant_owner_session(char),core.tenant_members(char),core.tenant_invite(char,text,text,char,uuid,integer),core.tenant_redeem(char,text,uuid,integer),core.tenant_member_event(char,bigint,text,uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION core.tenant_members(char),core.tenant_invite(char,text,text,char,uuid,integer),core.tenant_redeem(char,text,uuid,integer),core.tenant_member_event(char,bigint,text,uuid) TO core_runtime;

GRANT SELECT ON SEQUENCE core.tenant_member_invites_id_seq,core.tenant_member_events_id_seq TO core_backup;
