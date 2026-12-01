-- Stage09E disposable lab; single-company instance, no legacy grants changed.
CREATE TABLE core.us_states(code char(2) PRIMARY KEY,name text NOT NULL UNIQUE);
INSERT INTO core.us_states VALUES ('AL','Alabama'),('AK','Alaska'),('AZ','Arizona'),('AR','Arkansas'),('CA','California'),('CO','Colorado'),('CT','Connecticut'),('DE','Delaware'),('DC','District of Columbia'),('FL','Florida'),('GA','Georgia'),('HI','Hawaii'),('ID','Idaho'),('IL','Illinois'),('IN','Indiana'),('IA','Iowa'),('KS','Kansas'),('KY','Kentucky'),('LA','Louisiana'),('ME','Maine'),('MD','Maryland'),('MA','Massachusetts'),('MI','Michigan'),('MN','Minnesota'),('MS','Mississippi'),('MO','Missouri'),('MT','Montana'),('NE','Nebraska'),('NV','Nevada'),('NH','New Hampshire'),('NJ','New Jersey'),('NM','New Mexico'),('NY','New York'),('NC','North Carolina'),('ND','North Dakota'),('OH','Ohio'),('OK','Oklahoma'),('OR','Oregon'),('PA','Pennsylvania'),('RI','Rhode Island'),('SC','South Carolina'),('SD','South Dakota'),('TN','Tennessee'),('TX','Texas'),('UT','Utah'),('VT','Vermont'),('VA','Virginia'),('WA','Washington'),('WV','West Virginia'),('WI','Wisconsin'),('WY','Wyoming');
CREATE TABLE core.us_localities(
 key text PRIMARY KEY, state char(2) NOT NULL REFERENCES core.us_states(code), name text NOT NULL,
 kind text NOT NULL CHECK(kind IN ('place','cousub','manual')), geoid text, lat double precision, lon double precision,
 vintage text NOT NULL, CHECK((lat IS NULL)=(lon IS NULL)), CHECK(lat BETWEEN -90 AND 90), CHECK(lon BETWEEN -180 AND 180),
 CHECK((kind='manual' AND geoid IS NULL) OR (kind<>'manual' AND geoid IS NOT NULL))
);
CREATE INDEX us_localities_state_name ON core.us_localities(state,lower(name));
CREATE TABLE core.us_catalog_imports(vintage text PRIMARY KEY,place_sha char(64) NOT NULL,cousub_sha char(64) NOT NULL,row_count integer NOT NULL, imported_at timestamptz NOT NULL DEFAULT now());
CREATE TABLE core.service_area(
 singleton boolean PRIMARY KEY DEFAULT true CHECK(singleton), owner_id bigint NOT NULL REFERENCES core.users(id),
 base_state char(2) NOT NULL REFERENCES core.us_states(code), base_key text NOT NULL REFERENCES core.us_localities(key),
 base_lat double precision NOT NULL CHECK(base_lat BETWEEN -90 AND 90), base_lon double precision NOT NULL CHECK(base_lon BETWEEN -180 AND 180),
 states jsonb NOT NULL, included jsonb NOT NULL, excluded jsonb NOT NULL,
 mode text NOT NULL CHECK(mode IN ('air','road')), max_miles integer NOT NULL CHECK(max_miles BETWEEN 1 AND 500),
 max_minutes integer NOT NULL CHECK(max_minutes BETWEEN 1 AND 240),
 revision integer NOT NULL DEFAULT 1 CHECK(revision>0),updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE core.service_area_team(
 team_id bigint PRIMARY KEY REFERENCES core.team_members(id), owner_id bigint NOT NULL REFERENCES core.users(id),
 states jsonb NOT NULL,max_miles integer NOT NULL CHECK(max_miles BETWEEN 1 AND 500), max_minutes integer NOT NULL CHECK(max_minutes BETWEEN 1 AND 240),
 updated_at timestamptz NOT NULL DEFAULT now()
);
GRANT SELECT ON core.us_states,core.us_localities,core.us_catalog_imports,core.service_area,core.service_area_team TO core_runtime,core_backup;
GRANT INSERT(key,state,name,kind,vintage) ON core.us_localities TO core_runtime;
GRANT INSERT ON core.service_area,core.service_area_team TO core_runtime;
GRANT UPDATE(base_state,base_key,base_lat,base_lon,states,included,excluded,mode,max_miles,max_minutes,revision,updated_at) ON core.service_area TO core_runtime;
GRANT UPDATE(states,max_miles,max_minutes,updated_at) ON core.service_area_team TO core_runtime;
