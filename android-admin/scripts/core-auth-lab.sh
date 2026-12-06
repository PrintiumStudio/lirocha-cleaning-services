#!/usr/bin/env bash
set -euo pipefail
umask 077
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root/core"
work="$(mktemp -d)"
export CONTROL_PROJECT="synmeron-13b-$(openssl rand -hex 6)"
export PLATFORM_SECRET_DIR="$work/platform" LAB_SECRET_DIR="$work/build"
export CORE_IMAGE="lirocha-core-lab:$(openssl rand -hex 6)"
a_project="$CONTROL_PROJECT-a"; b_project="$CONTROL_PROJECT-b"
a_id=""; b_id=""; a_role=""; b_role=""; proxy_pid=""
export LR_MAP_DIR="$work/maps" LR_ROUTING_DIR="$work/routing" LR_OSRM_IMAGE="unused:13b"
mkdir -p "$PLATFORM_SECRET_DIR" "$LAB_SECRET_DIR" "$work/a" "$work/b" "$LR_MAP_DIR" "$LR_ROUTING_DIR"
pc(){ docker compose -p "$CONTROL_PROJECT" -f platform-lab/compose.control.yaml "$@"; }
ta(){ TENANT_ID="$a_id" TENANT_GUARD_ROLE="$a_role" TENANT_SECRET_DIR="$work/a" TENANT_GUARD_NETWORK="${CONTROL_PROJECT}_guard_a" docker compose -p "$a_project" -f platform-lab/compose.tenant.yaml "$@"; }
tb(){ TENANT_ID="$b_id" TENANT_GUARD_ROLE="$b_role" TENANT_SECRET_DIR="$work/b" TENANT_GUARD_NETWORK="${CONTROL_PROJECT}_guard_b" docker compose -p "$b_project" -f platform-lab/compose.tenant.yaml "$@"; }
cleanup(){ set +e; if [[ -n "$proxy_pid" ]]; then kill "$proxy_pid"; wait "$proxy_pid"; fi; if [[ -n "$a_role" ]]; then ta down -v --remove-orphans >/dev/null 2>&1; fi; if [[ -n "$b_role" ]]; then tb down -v --remove-orphans >/dev/null 2>&1; fi; pc down -v --remove-orphans >/dev/null 2>&1; docker image rm "$CORE_IMAGE" >/dev/null 2>&1; rm -rf "$work"; }
trap cleanup EXIT
for role in platform_admin platform_runtime platform_backup; do openssl rand -hex 32 > "$PLATFORM_SECRET_DIR/$role"; chmod 0444 "$PLATFORM_SECRET_DIR/$role"; done
for d in a b build; do for role in admin migrator runtime backup tenant_guard; do openssl rand -hex 32 > "$work/$d/$role"; chmod 0444 "$work/$d/$role"; done; done
export LR_PLATFORM_PW="$(openssl rand -hex 24)"
pw="$(openssl rand -hex 24)"
printf "%s" "$pw" > "$work/synthetic-password"
echo "::add-mask::$LR_PLATFORM_PW"; echo "::add-mask::$pw"
docker pull postgres:18
docker pull php:8.5-cli-trixie
export PG_IMAGE="$(docker image inspect postgres:18 --format '{{index .RepoDigests 0}}')"
export PHP_IMAGE="$(docker image inspect php:8.5-cli-trixie --format '{{index .RepoDigests 0}}')"
[[ "$PG_IMAGE" =~ ^(postgres|docker.io/library/postgres)@sha256:[a-f0-9]{64}$ ]]
[[ "$PHP_IMAGE" =~ ^(php|docker.io/library/php)@sha256:[a-f0-9]{64}$ ]]
printf '13B resolved lab images %s %s\n' "$PG_IMAGE" "$PHP_IMAGE"
docker compose -p "$CONTROL_PROJECT-build" -f compose.yaml build migrate
pc up -d --wait control-db
pc up -d platform-cli
pc exec -T platform-cli php bin/platform-bootstrap.php initialize
printf '%s\n' "$LR_PLATFORM_PW" | pc exec -T platform-cli php bin/platform-bootstrap.php user platform@example.invalid admin
pc up -d platform-api platform-gateway
port_url(){ local v; v="$("$1" port "$2" 8080)"; [[ "$v" =~ ^127\.0\.0\.1:[0-9]+$ ]]; printf 'http://%s' "$v"; }
wait_url(){ for i in {1..40}; do if curl -fsS --max-time 2 "$1/" >/dev/null; then return; fi; sleep 1; done; return 1; }
export LR_PLATFORM_URL="$(port_url pc platform-gateway)"
wait_url "$LR_PLATFORM_URL"
node tests/tenant-isolation.mjs setup > "$work/org.json"
a_id="$(node -e 'console.log(require(process.argv[1]).A.organization_id)' "$work/org.json")"
b_id="$(node -e 'console.log(require(process.argv[1]).B.organization_id)' "$work/org.json")"
export LR_TENANT_A_ID="$a_id" LR_TENANT_B_ID="$b_id"
license_b="$(node -e 'console.log(require(process.argv[1]).B.license_id)' "$work/org.json")"
[[ "$license_b" =~ ^[a-f0-9-]{36}$ ]]
a_role="$(pc exec -T platform-cli php bin/platform-bootstrap.php register "$a_id" < "$work/a/tenant_guard")"
b_role="$(pc exec -T platform-cli php bin/platform-bootstrap.php register "$b_id" < "$work/b/tenant_guard")"
for t in ta tb; do
 "$t" up -d --wait db
 "$t" up -d tenant-cli
 "$t" exec -T tenant-cli php bin/migrate.php --initialize-lab
 for role in owner staff viewer; do printf '%s\n' "$pw" | "$t" exec -T tenant-cli php bin/bootstrap-user.php "$role@example.invalid" "$role" >/dev/null; done
 id="$a_id"; if [[ "$t" == tb ]]; then id="$b_id"; fi
 "$t" exec -T tenant-cli php bin/tenant-provision.php "$id" 1 fresh > "$work/$t-ready.json"
 pc exec -T platform-cli php bin/platform-bootstrap.php ready "$id" < "$work/$t-ready.json"
 "$t" up -d api admin
 for svc in db api; do test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$("$t" ps -q "$svc")")" = 0; done
done
export LR_TENANT_A_URL="$(port_url ta admin)" LR_TENANT_B_URL="$(port_url tb admin)"
wait_url "$LR_TENANT_A_URL"; wait_url "$LR_TENANT_B_URL"
node tests/tenant-isolation.mjs activate
ta exec -T db psql -v ON_ERROR_STOP=1 -U core_admin -d core_lab -c "INSERT INTO core.clients(name) VALUES ('Synthetic A')" >/dev/null
# TLS certificates are only generated in this disposable runner.
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=Synmeron13BLabCA -keyout "$work/ca.key" -out "$work/ca.pem" >/dev/null 2>&1
for kind in good wrong; do
 openssl req -newkey rsa:2048 -nodes -subj /CN=Synmeron13BLab -keyout "$work/$kind.key" -out "$work/$kind.csr" >/dev/null 2>&1
 san="IP:10.0.2.2"; if [[ "$kind" == wrong ]]; then san="IP:127.0.0.1"; fi
 printf 'subjectAltName=%s\nextendedKeyUsage=serverAuth\n' "$san" > "$work/$kind.ext"
 openssl x509 -req -in "$work/$kind.csr" -CA "$work/ca.pem" -CAkey "$work/ca.key" -CAcreateserial -days 1 -extfile "$work/$kind.ext" -out "$work/$kind.pem" >/dev/null 2>&1
done
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=UntrustedLab -addext subjectAltName=IP:10.0.2.2 -keyout "$work/untrusted.key" -out "$work/untrusted.pem" >/dev/null 2>&1
export LAB_WORK="$work"
python3 - <<'PY' &
import os,ssl,http.server,urllib.request,urllib.error,threading,json,pathlib,time,re
work=pathlib.Path(os.environ["LAB_WORK"])
allowed={("GET","/api/v1/tenant/context"),("POST","/api/v1/auth/login"),("GET","/api/v1/me"),("GET","/api/v1/admin/overview"),("POST","/api/v1/auth/logout")}
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
record_lock=threading.Lock()
def serve(target, cert, redirect=None, sink=False, slow=False):
    class Handler(http.server.BaseHTTPRequestHandler):
        def log_message(self,*args): pass
        def do_GET(self): self.handle_api()
        def do_POST(self): self.handle_api()
        def handle_api(self):
            if sink:
                with record_lock:
                    with (work/"sink-events").open("a") as f: f.write(("AUTH" if self.headers.get("Authorization") else "NOAUTH")+"\n")
            if (self.command,self.path) not in allowed: self.send_error(404); return
            expected="https://10.0.2.2:"+str(self.server.server_port)
            if self.headers.get("Host")!="10.0.2.2:"+str(self.server.server_port) or self.headers.get("Origin")!=expected: self.send_error(403); return
            if redirect:
                self.send_response(302); self.send_header("Location",redirect+self.path); self.end_headers(); return
            if slow:
                self.send_response(200);self.send_header("Content-Type","application/json");self.send_header("Cache-Control","no-store");self.send_header("Content-Length","64");self.end_headers()
                try:
                    for _ in range(64):
                        self.wfile.write(b" ");self.wfile.flush();time.sleep(1)
                except (OSError,ssl.SSLError):
                    (work/"slow-disconnected").write_text("YES")
                return
            length=int(self.headers.get("Content-Length","0"))
            if not 0<=length<=16384: self.send_error(413); return
            data=self.rfile.read(length) if self.command=="POST" else None
            headers={"Origin":target,"Accept":"application/json"}
            if data is not None: headers["Content-Type"]="application/json"
            if self.headers.get("Authorization"): headers["Authorization"]=self.headers["Authorization"]
            try:
                res=opener.open(urllib.request.Request(target+self.path,data=data,headers=headers,method=self.command),timeout=12)
            except urllib.error.HTTPError as e: res=e
            with res:
                body=res.read(1048577)
                if len(body)>1048576: self.send_error(502);return
                if self.path=="/api/v1/auth/login" and res.status==200:
                    token=json.loads(body).get("token")
                    if not isinstance(token,str) or not re.fullmatch("[a-f0-9]{64}",token): self.send_error(502);return
                    with record_lock:
                        with (work/"issued-tokens").open("a") as f: f.write(token+"\n")
                self.send_response(res.status);self.send_header("Content-Type","application/json");self.send_header("Cache-Control","no-store");self.send_header("Content-Length",str(len(body)));self.end_headers();self.wfile.write(body)
    srv=http.server.ThreadingHTTPServer(("127.0.0.1",0),Handler)
    ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.minimum_version=ssl.TLSVersion.TLSv1_2;ctx.load_cert_chain(work/(cert+".pem"),work/(cert+".key"))
    srv.socket=ctx.wrap_socket(srv.socket,server_side=True)
    threading.Thread(target=srv.serve_forever,daemon=True).start()
    return "https://10.0.2.2:"+str(srv.server_port)
a=os.environ["LR_TENANT_A_URL"];b=os.environ["LR_TENANT_B_URL"]
sink_origin=serve(a,"good",sink=True)
ports={"originA":serve(a,"good"),"originB":serve(b,"good"),"wrongSan":serve(a,"wrong"),"untrusted":serve(a,"untrusted"),"sink":sink_origin,"redirect":serve(a,"good",redirect=sink_origin),"slow":serve(a,"good",slow=True)}
(work/"ports.json").write_text(json.dumps(ports))
while True: time.sleep(1)
PY
proxy_pid=$!
for i in {1..30}; do [[ -s "$work/ports.json" ]] && break; sleep 1; done
test -s "$work/ports.json"
port(){ python3 -c 'import json,sys;print(json.load(open(sys.argv[1]))[sys.argv[2]])' "$work/ports.json" "$1"; }
res="$work/13b-lab-res"; mkdir -p "$res/xml" "$res/raw" "$res/values"
cp "$work/ca.pem" "$res/raw/lab_ca.pem"
cat > "$res/xml/network_security_config.xml" <<'XML'
<network-security-config><base-config cleartextTrafficPermitted="false"><trust-anchors><certificates src="system"/></trust-anchors></base-config><domain-config cleartextTrafficPermitted="false"><domain includeSubdomains="false">10.0.2.2</domain><trust-anchors><certificates src="@raw/lab_ca"/></trust-anchors></domain-config></network-security-config>
XML
printf '<resources><string name="core_origin">%s</string><string name="core_uuid">%s</string></resources>\n' "$(port originA)" "$a_id" > "$res/values/lab.xml"
cd "$root/android-admin"
./gradlew --no-daemon --dependency-verification strict -PsynmeronLabResources="$res" :app:assembleDebug :app:assembleDebugAndroidTest
git diff --exit-code -- app/gradle.lockfile gradle/verification-metadata.xml
adb install --no-streaming -r app/build/outputs/apk/debug/app-debug.apk
adb install --no-streaming -r app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk
run_nonce="$(openssl rand -hex 16)"
[[ "$run_nonce" =~ ^[a-f0-9]{32}$ ]]
run_case(){
 local name="$1"; local out="$work/result"
 adb shell am instrument -w -r -e class "com.synmeron.admin.network.RealCoreTlsTest#$name" -e originA "$(port originA)" -e originB "$(port originB)" -e uuidA "$a_id" -e uuidB "$b_id" -e pw "$pw" -e runNonce "$run_nonce" -e wrongSan "$(port wrongSan)" -e untrusted "$(port untrusted)" -e redirect "$(port redirect)" -e sink "$(port sink)" -e slow "$(port slow)" com.synmeron.admin.test/androidx.test.runner.AndroidJUnitRunner > "$out" || { echo "13B_REAL_CASE $name ADB_FAILED" >&2; return 1; }
 grep -E 'OK \(1 test\)' "$out" || { echo "13B_REAL_CASE $name TEST_FAILED" >&2; return 1; }
 if grep -E 'FAILURES!!!|INSTRUMENTATION_FAILED|INSTRUMENTATION_ABORTED' "$out"; then return 1; fi
 echo "13B_REAL_CASE $name PASS"
}
await_marker(){
 local label="$1" snapshot
 for attempt in $(seq 1 60); do
   if snapshot="$(adb logcat -d -s SYNMERON13B:I 2>/dev/null)"; then
     if grep -E "13B:$run_nonce:$label$" <<< "$snapshot" >/dev/null; then return 0; fi
   fi
   sleep 1
 done
 echo "13B_MARKER_TIMEOUT $label" >&2
 return 1
}
scan_secrets() (
 set -euo pipefail
 # Disposable debug emulator only; no raw dump, credentials or tokens uploaded.
 # API26 can legitimately have no persisted regular app files. Independently
 # prove the archive starts at the target UID's private root using a non-secret
 # nonce canary. Never accept an empty, unreadable, or incorrectly rooted scan.
 local scan_dir="$work/scan" probe="files/scan-probe-$run_nonce" app_root
 mkdir -p "$scan_dir"
 app_root="$(adb shell run-as com.synmeron.admin pwd | tr -d '\r')"
 case "$app_root" in
   /data/user/0/com.synmeron.admin|/data/data/com.synmeron.admin) ;;
   *) echo '13B_SECRET_SCAN invalid private root' >&2; exit 1 ;;
 esac
 cleanup_scan(){
   adb shell run-as com.synmeron.admin rm -f "$probe" >/dev/null 2>&1 || true
   rm -rf "$scan_dir"
 }
 trap cleanup_scan EXIT
 adb shell run-as com.synmeron.admin mkdir -p files
 adb shell "run-as com.synmeron.admin sh -c 'printf %s $run_nonce > $probe'"
 adb exec-out run-as com.synmeron.admin tar -cf - . > "$scan_dir/data.tar"
 adb logcat -d -b main -b system -b crash > "$scan_dir/logcat.txt"
 python3 - "$work" "$scan_dir" "$run_nonce" <<'PY'
import sys,pathlib,tarfile,base64,re
root=pathlib.Path(sys.argv[1]);scan=pathlib.Path(sys.argv[2]);nonce=sys.argv[3]
assert re.fullmatch(r"[a-f0-9]{32}",nonce)
probe="files/scan-probe-"+nonce
pw=(root/"synthetic-password").read_bytes()
tokens=(root/"issued-tokens").read_bytes().splitlines()
assert len(pw)==48 and tokens and all(re.fullmatch(b"[a-f0-9]{64}",t) for t in tokens)
patterns=set()
for v in [pw,*tokens]:
    patterns.update([v,v.decode().encode("utf-16le"),v.decode().encode("utf-16be"),base64.b64encode(v)])
def clean(data): return not any(p in data for p in patterns)
assert all(not clean(b"positive-control:"+p) for p in patterns)
assert clean(nonce.encode()),"Invalid non-secret scan control"
assert clean((scan/"logcat.txt").read_bytes()),"Synthetic credential detected in Android logs"
count=0; found=0
with tarfile.open(scan/"data.tar","r:") as archive:
    for item in archive:
        name=pathlib.PurePosixPath(item.name)
        assert not name.is_absolute() and ".." not in name.parts,"Unexpected archive path"
        if item.isfile():
            assert item.size<=64*1024*1024,"File exceeds scan budget"
            stream=archive.extractfile(item);assert stream is not None
            data=stream.read()
            assert len(data)==item.size,"Incomplete app private file"
            assert clean(data),"Synthetic credential detected in app private file"
            assert clean(str(name).encode()),"Synthetic credential detected in app filename"
            if str(name)==probe:
                assert data==nonce.encode(),"Incorrect archive control"
                found+=1
            else:
                count+=1
        elif item.islnk():
            raise AssertionError("Unscanned hardlink in app archive")
assert found==1,"Missing or duplicate private-root scan control"
print("13B_SECRET_SCAN PASS issued_tokens="+str(len(tokens))+" app_files="+str(count)+" verified_control=1")
PY
 adb shell run-as com.synmeron.admin rm -f "$probe"
)
(
 set -euo pipefail
 await_marker ACTIVE_SECRET_SCAN
 scan_secrets
 adb shell run-as com.synmeron.admin touch "files/scan-$run_nonce"
 echo '13B_ACTIVE_SECRET_SCAN PASS'
) &
scanner=$!
if ! run_case twoTenantsAndRoles; then
 kill "$scanner" 2>/dev/null || true
 wait "$scanner" 2>/dev/null || true
 exit 1
fi
wait "$scanner"
perf="$(adb logcat -d -s SYNMERON13B:I)"
grep -E "13B:$run_nonce:READ_P95_MS=[0-9]+$" <<< "$perf" | tail -1
run_case logoutAndRateLimit
run_case tlsAndRedirect
run_case authenticatedRedirectCannotReachOtherOrigin
# Positive control reached independent sink once; both redirects must not reach it.
test "$(cat "$work/sink-events")" = NOAUTH
echo '13B_AUTH_REDIRECT_SINK PASS requests=1 authorization=0'
run_case totalDeadlineStopsSlowStreaming
timing="$(adb logcat -d -s SYNMERON13B:I)"
grep -E "13B:$run_nonce:TOTAL_DEADLINE_MS=[0-9]+$" <<< "$timing" | tail -1
for attempt in $(seq 1 20); do [[ -s "$work/slow-disconnected" ]] && break; sleep 1; done
test "$(cat "$work/slow-disconnected")" = YES
echo '13B_SLOW_SOCKET_DISCONNECT PASS'
scan_secrets
cd "$root/core"
# Host-only fixture mutations, never an administrative route exposed to the app.
# Fixed log markers only; no arbitrary SQL, input or credentials from the device.
# API26 can reject clearing the main log buffer. Never clear it.
# Scope exact marker lines to this fresh 128-bit run nonce, not old log entries.

(
 set -euo pipefail
 await_marker MUTATE_ROLE
 ta exec -T db psql -v ON_ERROR_STOP=1 -U core_admin -d core_lab -c "UPDATE core.users SET role_id=(SELECT id FROM core.roles WHERE name='viewer') WHERE email='staff@example.invalid'" >/dev/null
 echo '13B_ROLE_DOWNGRADE executed'
 await_marker DEACTIVATE_USER
 ta exec -T db psql -v ON_ERROR_STOP=1 -U core_admin -d core_lab -c "UPDATE core.users SET active=false WHERE email='staff@example.invalid'" >/dev/null
 echo '13B_USER_DEACTIVATION executed'
 await_marker SUSPEND_LICENSE
 export LAB_LICENSE_B="$license_b"
 python3 - <<'PY'
import os,json,urllib.request,uuid
p=os.environ["LR_PLATFORM_URL"];lid=os.environ["LAB_LICENSE_B"]
def call(path,data,token=None):
 h={"Origin":p,"Content-Type":"application/json"}
 if token:h["Authorization"]="Bearer "+token
 with urllib.request.urlopen(urllib.request.Request(p+"/api/v1/"+path,data=json.dumps(data).encode(),headers=h),timeout=15) as r:return json.load(r)
t=call("platform/auth/login",{"email":"platform@example.invalid","password":os.environ["LR_PLATFORM_PW"]})["token"]
old=call("platform/licenses/get",{"license_id":lid},t)
call("platform/licenses/event",{"license_id":lid,"expected_version":old["version"],"state":"suspended","confirmed":True,"request_key":str(uuid.uuid4())},t)
PY
 echo '13B_LICENSE_SUSPENSION executed'
 await_marker STOP_CONTROL
 pc stop control-db >/dev/null
 echo '13B_CONTROL_OUTAGE executed'
) &
mutator=$!
if ! run_case deniedInactiveTenant; then
  kill "$mutator" 2>/dev/null || true
  wait "$mutator" 2>/dev/null || true
  exit 1
fi
wait "$mutator"
scan_secrets
echo '13B_REAL_TLS 6/6 PASS (original four cases, authenticated redirect and total deadline; active/post-login leak scans)'
