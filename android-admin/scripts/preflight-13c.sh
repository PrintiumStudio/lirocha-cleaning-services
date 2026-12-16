#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ "$GITHUB_REF_NAME" = feature/synmeron-android-admin-13c && "$GITHUB_ACTIONS" = true ]]
root="$(git rev-parse --show-toplevel)"
base=6e8dd367fe6dd1d784b043ac9ebb1e56ecf1e31d
test "$(git rev-parse HEAD)" = "$GITHUB_SHA"
out="$RUNNER_TEMP/13c-preflight"
mkdir -p "$out"
export P0_OUT="$out"
# Rev45: full native build and regression readiness, never promote the lab inputs.
if [[ "${1:-}" = --native-full-build || "${1:-}" = --native-full-tls ]]; then
    mode="$1"
    replay="$2"
    [[ "$replay" = one || "$replay" = two ]]
    prior=a1d3b442033f24c08f05c3bbc649ac132d02c499
    evidence="$out/native-full-$replay"
    mkdir -p "$evidence"
    python3 - "$base" "$prior" <<'PY'
import subprocess,sys
base,prior=sys.argv[1:]
allowed={"android-admin/settings.gradle.kts","android-admin/build.gradle.kts","android-admin/gradle/libs.versions.toml",
"android-admin/gradle/verification-metadata.xml","android-admin/app/build.gradle.kts","android-admin/app/gradle.lockfile",
".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md",
"android-admin/app/src/main/AndroidManifest.xml","android-admin/app/src/main/res/xml/backup_rules.xml","android-admin/app/src/main/res/xml/data_extraction_rules.xml"}
def changed(a,b):return set(subprocess.check_output(["git","diff","--name-only",a,b],text=True).splitlines())
assert changed(base,"HEAD")<=allowed
assert changed(prior,"HEAD")=={".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"}
print("13C_FULL_SCOPE_PASS",len(changed(base,"HEAD")),"/12")
PY
    git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml android-admin/app/src/main/java android-admin/app/src/test android-admin/app/src/androidTest android-admin/scripts/core-auth-lab.sh
    git diff --exit-code "$prior" HEAD -- android-admin/app android-admin/build.gradle.kts android-admin/settings.gradle.kts android-admin/gradle core
    scratch="$(mktemp -d "$RUNNER_TEMP/13c-full.XXXXXX")"
    trap 'rm -rf "$scratch"' EXIT
    python3 - "$RUNNER_TEMP/13c-reconciled.zip" "$scratch" <<'PY'
import pathlib,sys,zipfile,hashlib,json,xml.etree.ElementTree as E
archive,p=map(pathlib.Path,sys.argv[1:])
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(archive.read_bytes())=="5f0aae12ad69168b6d1016f716c6968e0e6987176c6b927b427fbd528f19b383"
prefix="native-release-metadata-reconciliation/"
entries={
"selective-common-pair/proposal.lock":("candidate.lock","9e3d06e2c2598653059f668a13124282d68aa37c448693c8fcf073d74a720242"),
"reviewed-verification.xml":("seed.xml","4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22"),
"reviewed.lock":("baseline.lock","008d3c5dd71084f4cfcb587b37068e76cbbb9abdeb1e04fbf32229b08ac46588"),
"reviewed-ksp.json":("ksp.json","b14ee1dfc44fd02adf2d3beedee3c632c50ba6fdc2341600a372b832be5b40d0"),
"replay-one/union/resolved-external-graph.json":("union.json","b5f8a21701d20b092afdd7c8d851947f16f70ae504d3698eb53e8acb9bbde82b"),
"replay-one/debug-merged.xml":("debug.xml","51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406"),
"replay-one/release-merged.xml":("release.xml","8743f31119ff11db817521af8278dd54c80a5121ca1f2566e01c8055eb36c09a"),
"release-observer.init.gradle.txt":("union.init.gradle","29f93453d3f55e4cb9d7d9f7b7d73a037885ac396e25567883c187e0907981c4"),
"reconciliation-review.json":("review.json","67eccaa82d3700b50e7019081e9af707413716234c26904849cfa2f5bc819bec")}
with zipfile.ZipFile(archive) as z:
    assert len(z.namelist())==len(set(z.namelist()))==83 and z.testzip() is None
    for source,(target,expected) in entries.items():
        b=z.read(prefix+source);assert sha(b)==expected,source
        (p/target).write_bytes(b)
    assert z.read(prefix+"selective-common-release/proposal.lock")== (p/"candidate.lock").read_bytes()
    assert z.read(prefix+"replay-two/union/resolved-external-graph.json")== (p/"union.json").read_bytes()
r=json.loads((p/"review.json").read_text())
assert r["candidate_evidence_pass"] and not r["promotion"] and r["selected_method"]=="selective-common-pair"
lock={}
for line in (p/"candidate.lock").read_text().splitlines():
    if not line or line.startswith("#"):continue
    coord,names=line.split("=",1)
    for name in names.split(","):
        if name:
            s=lock.setdefault(name,set())
            if coord!="empty":s.add(coord)
g=json.loads((p/"union.json").read_text())
assert len(lock)==56 and sum(map(len,lock.values()))==1583 and set(g)==set(lock)
assert all(set(g[n]["components"])==v for n,v in lock.items())
assert "org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21" not in set().union(*lock.values())
ksp=json.loads((p/"ksp.json").read_text())
assert len(ksp)==8 and all(g[n]==v for n,v in ksp.items())
ns={"v":"https://schema.gradle.org/dependency-verification"}
root=E.parse(p/"seed.xml")
coords={":".join(c.get(k) for k in ("group","name","version")) for c in root.findall("v:components/v:component",ns)}
assert len(coords)==501 and set().union(*lock.values())<=coords
(p/"expected.json").write_text(json.dumps({"lock":{n:sorted(v) for n,v in lock.items()},"seed":sorted(coords)},sort_keys=True))
print("13C_FULL_PINNED_INPUT_PASS",len(lock),sum(map(len,lock.values())),len(coords))
PY
    project="$scratch/project"
    mkdir -p "$project"
    if [[ "$mode" = --native-full-tls ]]; then
        git archive "$prior" android-admin core | tar -xf - -C "$project"
    else
        git archive "$prior" android-admin | tar -xf - -C "$project"
    fi
    cp "$scratch/candidate.lock" "$project/android-admin/app/gradle.lockfile"
    cp "$scratch/seed.xml" "$project/android-admin/gradle/verification-metadata.xml"
    export GRADLE_USER_HOME="$scratch/gradle-home"
    test ! -e "$GRADLE_USER_HOME"
    mkdir -p "$GRADLE_USER_HOME/init.d"
    export FULL_EXPECTED="$scratch/expected.json"
    export FULL_TRACE="$evidence/native-resolution.jsonl"
    # Passive resolution listener: graph observations only. Never resolve artifacts
    # here (which could pull extra configurations into the actual native task).
    cat > "$GRADLE_USER_HOME/init.d/13c-native-trace.gradle" <<'GROOVY'
import groovy.json.JsonSlurper
import groovy.json.JsonOutput
import org.gradle.api.artifacts.DependencyResolutionListener
import org.gradle.api.artifacts.ResolvableDependencies
import org.gradle.api.artifacts.component.ModuleComponentIdentifier
import org.gradle.api.artifacts.result.ResolvedDependencyResult
import org.gradle.api.artifacts.result.UnresolvedDependencyResult
def spec = new JsonSlurper().parse(new File(System.getenv('FULL_EXPECTED')))
def trace = new File(System.getenv('FULL_TRACE'))
def emit = { entry -> synchronized(trace) { entry.taskPhase=System.getenv('FULL_PHASE'); trace.append(JsonOutput.toJson(entry)+'\n') } }
gradle.addListener(new DependencyResolutionListener() {
    void beforeResolve(ResolvableDependencies d) {
        emit([phase:'begin',path:d.path,name:d.name])
    }
    void afterResolve(ResolvableDependencies d) {
        def result = d.resolutionResult
        def rootId = result.root.id
        def nodes = result.allComponents.findAll { it.id != rootId && it.id instanceof ModuleComponentIdentifier }.collect { it.id.displayName }.sort()
        def edges = result.allDependencies.findAll { it instanceof ResolvedDependencyResult }.collect { e ->
            [from:e.from.id.displayName,requested:e.requested.displayName,selected:e.selected.id.displayName,constraint:e.isConstraint()]
        }.sort { it.from+'|'+it.requested+'|'+it.selected+'|'+it.constraint }
        def unresolved = result.allDependencies.findAll { it instanceof UnresolvedDependencyResult }.collect { it.requested.displayName }.sort()
        def unknown = nodes.findAll { !spec.seed.contains(it) }
        def named = d.path == ':app:'+d.name && spec.lock.containsKey(d.name)
        def untracked = d.path == ':app:'+d.name && !named && d.name != 'classpath' && !d.name.startsWith('detachedConfiguration')
        def drift = named && nodes != spec.lock[d.name]
        emit([phase:'end',path:d.path,name:d.name,root:rootId.displayName,nodes:nodes,edges:edges,unresolved:unresolved,unknown:unknown,named:named,untracked:untracked,drift:drift])
        if (!unknown.isEmpty() || !unresolved.isEmpty() || untracked || drift) {
            throw new GradleException("13C_FULL_RESOLUTION_BLOCKED "+d.path+" unknown="+unknown+" unresolved="+unresolved+" untracked="+untracked+" drift="+drift)
        }
    }
})
GROOVY
    cp "$GRADLE_USER_HOME/init.d/13c-native-trace.gradle" "$evidence/native-trace.gradle.txt"
    guard_input() {
        cmp "$scratch/candidate.lock" "$project/android-admin/app/gradle.lockfile"
        cmp "$scratch/seed.xml" "$project/android-admin/gradle/verification-metadata.xml"
    }
    cd "$project/android-admin"
    echo '81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f  gradle/wrapper/gradle-wrapper.jar' | sha256sum -c -
    grep -Fx 'distributionSha256Sum=20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78' gradle/wrapper/gradle-wrapper.properties
    java -version 2>&1 | tee "$evidence/java-version.txt"
    test -f "$ANDROID_HOME/platforms/android-36/android.jar"
    (cd "$ANDROID_HOME/platforms/android-36"; sha256sum android.jar source.properties) > "$evidence/sdk-platform-sha256.txt"
    native() {
        local label="$1" code
        shift
        set +e
        FULL_PHASE="$label" ./gradlew --no-daemon --dependency-verification strict --console=plain --stacktrace "$@" > "$evidence/$label.log" 2>&1
        code=$?
        set -e
        echo "$code" > "$evidence/$label.exit"
        guard_input
        echo "13C_FULL_NATIVE $label exit=$code"
        if [[ "$code" != 0 ]]; then tail -n 100 "$evidence/$label.log"; return "$code"; fi
    }
    if [[ "$mode" = --native-full-tls ]]; then
        test "$(adb devices | grep -c '^emulator-')" = 1
        test "$(adb shell getprop ro.kernel.qemu | tr -d '\r')" = 1 || test "$(adb shell getprop ro.boot.qemu | tr -d '\r')" = 1
        # Only a disposable index, to preserve the original TLS lab's git diff
        # invariant. No commit, remote, promotion or source changes.
        git -C "$project" init -q
        git -C "$project" add -f android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml
        set +e
        FULL_PHASE=tls-native-build bash scripts/core-auth-lab.sh 2>&1 | tee "$scratch/tls-private.log"
        code="$?"
        set -e
        printf '%s\n' "$code" > "$evidence/tls.exit"
        # Capture only allowlisted test-success markers, never raw fixture logs,
        # masked values, synthetic credentials or process output.
        grep -E '^13B_REAL_CASE [A-Za-z0-9_]+ PASS$|^13B_REAL_TLS 6/6 PASS|^13B_(ACTIVE_SECRET_SCAN|AUTH_REDIRECT_SINK|SLOW_SOCKET_DISCONNECT) PASS' "$scratch/tls-private.log" > "$evidence/tls.log" || true
        guard_input
        test "$code" = 0
        grep -F '13B_REAL_TLS 6/6 PASS' "$evidence/tls.log"
        test "$(grep -Ec '^13B_REAL_CASE .* PASS$' "$evidence/tls.log")" = 6
    else
        # Native task graph dry run first; no generation or trust changes.
        native task-plan :app:assembleDebug :app:assembleRelease :app:assembleDebugAndroidTest :app:lintDebug :app:testDebugUnitTest --dry-run
        native utp :app:resolveFoundationGraph
        native build-debug :app:assembleDebug :app:assembleDebugAndroidTest :app:lintDebug :app:testDebugUnitTest
        native build-release :app:assembleRelease :app:lintRelease
        python3 - "$evidence" <<'PY'
import pathlib,sys,xml.etree.ElementTree as E,json
p=pathlib.Path(sys.argv[1])
suites=[E.parse(x).getroot() for x in pathlib.Path("app/build/test-results/testDebugUnitTest").glob("TEST-*.xml")]
assert suites and sum(int(s.get("tests",0)) for s in suites)==52
assert all(int(s.get(k,0))==0 for s in suites for k in ("errors","failures","skipped"))
cases=sorted((c.get("classname"),c.get("name")) for s in suites for c in s.findall("testcase"))
assert len(cases)==len(set(cases))==52
(p/"unit-cases.json").write_text(json.dumps(cases,indent=2))
PY
        cp -r app/build/test-results "$evidence/"
        for variant in debug release; do
            python3 - "$scratch" "$evidence" "$variant" <<'PY'
import pathlib,sys
s,p=map(pathlib.Path,sys.argv[1:3]);v=sys.argv[3]
files=list(pathlib.Path("app/build/intermediates/merged_manifest",v).rglob("AndroidManifest.xml"))
assert len(files)==1,files
assert files[0].read_bytes()==(s/(v+".xml")).read_bytes(),v
(p/(v+"-merged.xml")).write_bytes(files[0].read_bytes())
PY
        done
        # Check exact prior graph after the native task sequence, separately from
        # passive observation. This observer was pinned from the successful gate.
        mkdir -p "$evidence/union"
        cp "$scratch/baseline.lock" "$evidence/union/baseline.lock"
        P0_OUT="$evidence/union" P0_SELECTIVE_MODE=1 P0_GRAPH_SCOPE=RELEASE_UNION native graph --init-script "$scratch/union.init.gradle" :app:p0ResolveExternalGraph
        cmp "$scratch/union.json" "$evidence/union/resolved-external-graph.json"
        apks="$RUNNER_TEMP/full-apks"
        mkdir -p "$apks"
        cp app/build/outputs/apk/debug/app-debug.apk "$apks/app.apk"
        cp app/build/outputs/apk/androidTest/debug/app-debug-androidTest.apk "$apks/test.apk"
        test -f app/build/outputs/apk/release/app-release-unsigned.apk
        for apk in "$apks/app.apk" "$apks/test.apk"; do "$ANDROID_HOME/build-tools/36.0.0/apksigner" verify "$apk"; done
        "$ANDROID_HOME/build-tools/36.0.0/aapt" dump badging "$apks/app.apk" | grep -F "package: name='com.synmeron.admin'"
        "$ANDROID_HOME/build-tools/36.0.0/aapt" dump resources "$apks/app.apk" > "$evidence/ordinary-resources.txt"
        if grep -E "lab_ca|10\.0\.2\.2" "$evidence/ordinary-resources.txt"; then exit 1; fi
        (cd "$apks"; printf '%s\n' "$GITHUB_SHA" > commit.txt; sha256sum app.apk test.apk > SHA256SUMS)
        for variant in debug release; do
            apk="$apks/app.apk"
            if [[ "$variant" = release ]]; then apk=app/build/outputs/apk/release/app-release-unsigned.apk; fi
            "$ANDROID_HOME/build-tools/36.0.0/aapt" dump badging "$apk" > "$evidence/$variant-badging.txt"
            "$ANDROID_HOME/build-tools/36.0.0/aapt" dump xmltree "$apk" AndroidManifest.xml > "$evidence/$variant-packaged-manifest.txt"
            if grep -E 'androidx.work.WorkManagerInitializer|androidx.work.impl.diagnostics.DiagnosticsReceiver' "$evidence/$variant-packaged-manifest.txt"; then exit 1; fi
        done
        grep -F 'application-debuggable' "$evidence/debug-badging.txt"
        if grep -F 'application-debuggable' "$evidence/release-badging.txt"; then exit 1; fi
        if grep -F 'androidx.activity.ComponentActivity' "$evidence/release-packaged-manifest.txt"; then exit 1; fi
        sha256sum app/build/outputs/apk/release/app-release-unsigned.apk > "$evidence/release-apk.sha256"
    fi
    # Audit exact downloaded Maven cache bytes (including build-only metadata).
    # Never conflate a cache inventory with a packaged app SBOM.
    python3 - "$scratch" "$evidence" "$mode" <<'PY'
import pathlib,sys,hashlib,xml.etree.ElementTree as E,json,zipfile,re,urllib.request,time
s,p=map(pathlib.Path,sys.argv[1:3]);mode=sys.argv[3]
ns={"v":"https://schema.gradle.org/dependency-verification"}
inventory={}
for c in E.parse(s/"seed.xml").findall("v:components/v:component",ns):
    coord=":".join(c.get(k) for k in ("group","name","version"))
    inventory[coord]={a.get("name"):{h.get("value") for h in a.findall("v:sha256",ns)} for a in c.findall("v:artifact",ns)}
def sha(b):return hashlib.sha256(b).hexdigest()
cache=s/"gradle-home/caches/modules-2/files-2.1"
assert cache.is_dir()
records=[];bad=[];notices=[];licenses={}
for f in sorted(cache.glob("*/*/*/*/*")):
    if not f.is_file():continue
    group,name,version,_,filename=f.relative_to(cache).parts
    coord=":".join((group,name,version));digest=sha(f.read_bytes())
    rec={"component":coord,"file":filename,"sha256":digest}
    records.append(rec)
    if digest not in inventory.get(coord,{}).get(filename,set()):bad.append(rec)
    if filename.endswith(".pom"):
        root=E.parse(f).getroot()
        ls=[e.text for e in root.findall(".//{*}licenses/{*}license/{*}name") if e.text]
        par=root.find("{*}parent")
        parent=":".join(par.findtext("{*}"+k,"") for k in ("groupId","artifactId","version")) if par is not None else None
        licenses[coord]={"declared":ls,"parent":parent}
    if filename.endswith((".jar",".aar")) and zipfile.is_zipfile(f):
        with zipfile.ZipFile(f) as z:
            for entry in z.namelist():
                if not entry.endswith("/") and re.search(r"(^|/)(LICENSE|NOTICE|COPYING)([._-].*)?$",entry,re.I):
                    notices.append({"component":coord,"archive":filename,"entry":entry,"sha256":sha(z.read(entry))})
records.sort(key=lambda r:(r["component"],r["file"],r["sha256"]))
(p/"native-cache.json").write_text(json.dumps(records,sort_keys=True,indent=2))
(p/"unverified-cache.json").write_text(json.dumps(bad,indent=2))
(p/"license-pom-inventory.json").write_text(json.dumps(licenses,sort_keys=True,indent=2))
(p/"dependency-license-notice-inventory.json").write_text(json.dumps(notices,sort_keys=True,indent=2))
assert records and not bad,bad
events=[json.loads(x) for x in (p/"native-resolution.jsonl").read_text().splitlines()]
ends=[x for x in events if x["phase"]=="end"]
assert ends and not any(e["unknown"] or e["unresolved"] or e["untracked"] or e["drift"] for e in ends)
# Normalize ephemeral detached names only; retain original trace separately.
canonical=[]
for e in ends:
    x=dict(e)
    for field in ("path","name"):
        x[field]=re.sub(r"detachedConfiguration\d+","detachedConfiguration#",x[field])
    canonical.append(x)
canon=sorted(set(json.dumps(x,sort_keys=True) for x in canonical))
(p/"native-resolution-normalized.json").write_text(json.dumps([json.loads(x) for x in canon],indent=2,sort_keys=True))
sdk=[x for x in events if x["name"]=="androidApis"]
(p/"androidApis-observation.json").write_text(json.dumps({"events":sdk,"status":"OBSERVED" if sdk else "NOT_MATERIALIZED_BY_NATIVE_TASKS","sdk_hash_inventory":"sdk-platform-sha256.txt"},indent=2))
if mode=="--native-full-build":
    union=json.loads((s/"union.json").read_text())
    consumed=sorted({n for e in ends for n in e["nodes"]})
    scopes={n:sorted({e["path"] for e in ends if n in e["nodes"]}) for n in consumed}
    # CycloneDX for actual observed Maven graph; name-based root/project edges
    # are left in the raw trace, only external-to-external edges in the BOM.
    deps={n:set() for n in consumed}
    for e in ends:
        for edge in e["edges"]:
            if edge["from"] in deps and edge["selected"] in deps:deps[edge["from"]].add(edge["selected"])
    components=[]
    for coord in consumed:
        g,n,v=coord.split(":")
        components.append({"type":"library","bom-ref":coord,"group":g,"name":n,"version":v,"purl":"pkg:maven/"+g+"/"+n+"@"+v})
    bom={"bomFormat":"CycloneDX","specVersion":"1.5","version":1,"components":components,"dependencies":[{"ref":n,"dependsOn":sorted(d)} for n,d in sorted(deps.items())]}
    (p/"native-observed-sbom.cdx.json").write_text(json.dumps(bom,sort_keys=True,indent=2))
    (p/"native-component-scopes.json").write_text(json.dumps(scopes,sort_keys=True,indent=2))
    # Actual package entry inventory; do not assert notice compliance when a
    # dependency notice is absent from the packaged APK or scope is unclear.
    package={}
    for variant,apk in (("debug",pathlib.Path("app/build/outputs/apk/debug/app-debug.apk")),("release",pathlib.Path("app/build/outputs/apk/release/app-release-unsigned.apk"))):
        with zipfile.ZipFile(apk) as z:
            assert z.testzip() is None
            package[variant]=[{"entry":n,"sha256":sha(z.read(n))} for n in sorted(z.namelist()) if not n.endswith("/") and re.search(r"(^|/)(LICENSE|NOTICE|COPYING)([._-].*)?$",n,re.I)]
    runtime={n:union[n]["components"] for n in ("debugRuntimeClasspath","releaseRuntimeClasspath")}
    (p/"package-license-review.json").write_text(json.dumps({"packaged_notices":package,"runtime_coordinates":runtime,"dependency_notice_inventory":"dependency-license-notice-inventory.json","pom_inventory":"license-pom-inventory.json","status":"OWNER_REVIEW_REQUIRED"},indent=2))
    coords=sorted(inventory)
    findings=[]
    for i in range(0,len(coords),50):
        batch=coords[i:i+50]
        queries=[{"package":{"ecosystem":"Maven","name":":".join(c.split(":")[:2])},"version":c.split(":")[2]} for c in batch]
        req=urllib.request.Request("https://api.osv.dev/v1/querybatch",data=json.dumps({"queries":queries}).encode(),headers={"Content-Type":"application/json"})
        for attempt in range(3):
            try:
                with urllib.request.urlopen(req,timeout=40) as response:results=json.load(response)["results"]
                assert len(results)==len(batch)
                break
            except Exception:
                if attempt==2:raise
                time.sleep(2**attempt)
        for coord,result in zip(batch,results):
            findings.extend({"coordinate":coord,"id":v["id"]} for v in result.get("vulns",[]))
    (p/"osv-review.json").write_text(json.dumps({"coordinates":len(coords),"findings":findings},indent=2))
    assert not findings,findings
print("13C_FULL_NATIVE_ARTIFACT_AUDIT_PASS",len(records),len(ends))
PY
    guard_input
    cd "$root"
    git diff --exit-code
    printf '%s\n' "$GITHUB_SHA" > "$evidence/commit.txt"
    if [[ "$mode" = --native-full-build ]]; then
        echo 'NATIVE_BUILD_EVIDENCE_PASS (license review and androidApis coverage remain explicit)' >> "$GITHUB_STEP_SUMMARY"
    else
        echo 'NATIVE_TLS_EVIDENCE_PASS' >> "$GITHUB_STEP_SUMMARY"
    fi
    exit 0
fi

# Rev42: reconcile metadata using native operations only; quarantine remains diagnostic.
if [[ "${1:-}" = --native-release-metadata-reconciliation ]]; then
    reviewed=9baa7fad37e6bed9e728307873650460a0567632
    prior=a9e49e12699f68b5f67bff1263c145f7111a0e20
    evidence="$out/native-release-metadata-reconciliation"
    mkdir -p "$evidence"
    python3 - "$base" "$prior" <<'PY'
import subprocess,sys
base,prior=sys.argv[1:]
allowed={
"android-admin/settings.gradle.kts","android-admin/build.gradle.kts","android-admin/gradle/libs.versions.toml",
"android-admin/gradle/verification-metadata.xml","android-admin/app/build.gradle.kts","android-admin/app/gradle.lockfile",
".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md",
"android-admin/app/src/main/AndroidManifest.xml","android-admin/app/src/main/res/xml/backup_rules.xml","android-admin/app/src/main/res/xml/data_extraction_rules.xml"}
paths=set(subprocess.check_output(["git","diff","--name-only",base,"HEAD"],text=True).splitlines())
delta=set(subprocess.check_output(["git","diff","--name-only",prior,"HEAD"],text=True).splitlines())
assert paths<=allowed and len(paths)<=12,paths
assert delta=={".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"},delta
print("13C_P0_RECONCILIATION_SCOPE",len(paths),"/12",flush=True)
PY
    git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml android-admin/app/src/main/java android-admin/app/src/test android-admin/app/src/androidTest android-admin/app/src/main/res/xml/network_security_config.xml
    git diff --exit-code "$reviewed" HEAD -- android-admin/app android-admin/build.gradle.kts android-admin/settings.gradle.kts android-admin/gradle
    scratch="$(mktemp -d "$RUNNER_TEMP/13c-release-reconcile.XXXXXX")"
    trap 'rm -rf "$scratch"' EXIT
    python3 - "$RUNNER_TEMP/13c-release-diagnostic.zip" "$evidence" <<'PY'
import pathlib,sys,zipfile,hashlib,json
archive,p=map(pathlib.Path,sys.argv[1:])
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(archive.read_bytes())=="f19899eebdb4f4501c84d7a0c44b4e368a32fafaf2ffa1c44d397ef0ed2a5c47"
entries={
"reviewed.lock":("reviewed.lock","008d3c5dd71084f4cfcb587b37068e76cbbb9abdeb1e04fbf32229b08ac46588"),
"reviewed-verification.xml":("reviewed-verification.xml","4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22"),
"reviewed-full.json":("reviewed-full.json","2a5f66d5c15f1ae9670de85bcaa41835209b1de4510d4e591952f481f5dbc0ac"),
"reviewed-ksp.json":("reviewed-ksp.json","b14ee1dfc44fd02adf2d3beedee3c632c50ba6fdc2341600a372b832be5b40d0"),
"reviewed-debug.xml":("reviewed-debug.xml","51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406"),
"reviewed-debug-two.xml":("reviewed-debug-two.xml","51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406"),
"native-release-write/proposal.lock":("quarantined.lock","541cde1b56ce48cc51bd1d4f568e8bde2cef295e86b65ca1963d66ad2563c723"),
"native-release-write/resolved-external-graph.json":("quarantined-release-graph.json","1a1841dfbd1bdb91825c29ba8d6fe6b61a28b61fd4e2cba2959f413fbe450f91"),
"native-release-write/release-configurations.json":("reviewed-release-configurations.json","0d85f74bea949983ee3daa6b902a3bc141afafa8b93dc4aa122783feb574d9a9"),
"release-review.json":("prior-release-review.json","cac6ed5e1b5ef6398cc3e36f4ec5ba7ac90cf264040a7004edc24775d4b05684")}
with zipfile.ZipFile(archive) as z:
    assert len(z.namelist())==31 and len(set(z.namelist()))==31 and z.testzip() is None
    for source,(target,expected) in entries.items():
        data=z.read("native-release-coverage/"+source)
        assert sha(data)==expected,source
        (p/target).write_bytes(data)
report=json.loads((p/"prior-release-review.json").read_text())
assert report["promotion"] is False and report["candidate_evidence_pass"] is False
assert report["selected_method"] is None and not report["replays"]
assert report["generation"]["native-release-write"]["eligible"] is False
assert report["generation"]["native-release-write"]["adoption"]=="NONE"
print("13C_P0_RECONCILIATION_PINNED_INPUT_PASS",flush=True)
PY
    reference="$evidence/reviewed.lock"
    seed="$evidence/reviewed-verification.xml"
    git show 712c4713ef3a36c8785356cbb18d9c0546cd1fac:android-admin/scripts/preflight-13c.sh > "$scratch/observer-source.sh"
    python3 - "$scratch" <<'PY'
import sys,pathlib
p=pathlib.Path(sys.argv[1]);s=(p/"observer-source.sh").read_text()
anchor="cat > \"$scratch/p0-resolver.init.gradle\" <<'GROOVY'\n"
assert s.count(anchor)==1
body=s.split(anchor,1)[1].split("\nGROOVY\n",1)[0]
def replace(old,new):
    global body
    assert body.count(old)==1,old
    body=body.replace(old,new)
replace("            def report = [:]\n            names.each { name ->", """            def releaseNames = new TreeSet<String>(app.configurations.findAll { c ->
                c.canBeResolved && c.name.toLowerCase(Locale.ROOT).contains('release')
            }.collect { it.name })
            assert releaseNames.containsAll(['releaseReverseMetadataValues','releaseRuntimeClasspath'])
            def pairScope=System.getenv('P0_GRAPH_SCOPE')=='RELEASE_RUNTIME_PAIR'
            def releaseScope=System.getenv('P0_GRAPH_SCOPE')=='RELEASE_ONLY' || pairScope
            def unionScope=System.getenv('P0_GRAPH_SCOPE')=='RELEASE_UNION'
            new File(System.getenv('P0_OUT'),'release-configurations.json').text=JsonOutput.prettyPrint(JsonOutput.toJson(releaseNames))
            if (releaseScope) { names.clear(); names.addAll(releaseNames) }
            if (pairScope) { names.retainAll(['releaseRuntimeClasspath','releaseUnitTestRuntimeClasspath']); assert names.size()==2 }
            if (unionScope) names.addAll(releaseNames)
            def ordered = names.toList()
            if ((releaseScope || unionScope) && !pairScope) {
                ordered.remove('releaseReverseMetadataValues')
                ordered.remove('releaseRuntimeClasspath')
                ordered.add(0,'releaseRuntimeClasspath')
                ordered.add(0,'releaseReverseMetadataValues')
            }
            def report = [:]
            ordered.each { name ->""")
replace("            if (kspOnly || membershipOnly || controlledSet) {","            if (kspOnly || membershipOnly || controlledSet || releaseScope) {")
(p/"release-observer.init.gradle").write_text(body+"\n")
PY
    cp "$scratch/release-observer.init.gradle" "$evidence/release-observer.init.gradle.txt"
    cat > "$scratch/release-guard.py" <<'PY'
import pathlib,sys,json,hashlib,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);case=pathlib.Path(sys.argv[2]);phase=sys.argv[3]
common='org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21'
def readlock(path):
    result={};empty=set();seen=set()
    for line in path.read_text().splitlines():
        if not line or line.startswith('#'):continue
        coord,sep,configs=line.partition('=')
        assert sep and coord not in seen
        seen.add(coord)
        for c in filter(None,configs.split(',')):
            result.setdefault(c,set())
            if coord=='empty':empty.add(c)
            else:result[c].add(coord)
    assert all(not result[c] for c in empty)
    return result
def read(path):return json.loads(path.read_text())
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
old=readlock(p/'reviewed.lock');prior=read(p/'reviewed-full.json')
assert len(old)==37 and set(old)==set(prior)
assert all('release' not in n.lower() for n in old)
assert not any(common in v for v in old.values())
known=set().union(*old.values())
ns={'v':'https://schema.gradle.org/dependency-verification'}
verified={}
for c in E.parse(p/'reviewed-verification.xml').findall('v:components/v:component',ns):
    coord=':'.join(c.get(k) for k in ('group','name','version'))
    for a in c.findall('v:artifact',ns):
        verified[(coord,a.get('name'))]={h.get('value') for h in a.findall('v:sha256',ns)}
quarantine=readlock(p/'quarantined.lock')
release_graph=read(p/'quarantined-release-graph.json')
release_names=set(read(p/'reviewed-release-configurations.json'))
runtime_pair={'releaseRuntimeClasspath','releaseUnitTestRuntimeClasspath'}
assert len(quarantine)==56 and len(release_names)==19 and set(quarantine)==set(old)|release_names
assert not set(old)&release_names and all(quarantine[n]==old[n] for n in old)
assert sum(map(len,old.values()))==1133 and sum(map(len,quarantine.values()))==1585
assert set(release_graph)==release_names and all(set(g['components'])==quarantine[n] and g['status']=='RESOLVED' for n,g in release_graph.items())
assert {n for n,v in quarantine.items() if common in v}==runtime_pair
# Calculate the acceptance map in memory only. Never serialize a lockfile.
wanted={n:v-{common} if n in runtime_pair else set(v) for n,v in quarantine.items()}
assert sum(map(len,wanted.values()))==1583
assert set().union(*wanted.values())<=known and not any(common in v for v in wanted.values())
def artifacts_ok(g):
    return all(a['sha256'] in verified.get((a['component'],a['file']),set()) for a in g.get('artifacts',[]))
def release_matches(n,g):
    q=release_graph[n]
    return (g['status']=='RESOLVED' and set(g['components'])==wanted[n] and artifacts_ok(g)
            and g['artifacts']==q['artifacts']
            and g.get('consumerAttributes')==q.get('consumerAttributes')
            and g.get('variants',[])==[v for v in q.get('variants',[]) if v['id']!=common])
def difference(a,b):
    return {n:{'added':sorted(b.get(n,set())-a.get(n,set())),
               'removed':sorted(a.get(n,set())-b.get(n,set())),
               'before_present':n in a,'after_present':n in b}
            for n in sorted(set(a)|set(b)) if a.get(n)!=b.get(n) or (n in a)!=(n in b)}
if phase=='bootstrap':
    actual=readlock(case/'bootstrap.lock')
    expected={**old,'releaseReverseMetadataValues':set()}
    report={'phase':phase,'eligible':actual==expected and int((case/'bootstrap.exit').read_text())==0 and not (case/'bootstrap-report-failed').exists(),
            'proposal_sha256':sha(case/'bootstrap.lock'),'delta':difference(old,actual),'adoption':'NONE'}
    (case/'bootstrap-review.json').write_text(json.dumps(report,indent=2))
    print('13C_P0_RECONCILIATION_BOOTSTRAP',json.dumps(report),flush=True)
    sys.exit(0)
if phase=='generation':
    actual=readlock(case/'proposal.lock')
    gfile=case/'resolved-external-graph.json';nfile=case/'release-configurations.json'
    graph=read(gfile) if gfile.exists() else {}
    names=set(read(nfile)) if nfile.exists() else set()
    targets=runtime_pair if case.name=='selective-common-pair' else release_names
    exact=actual==wanted
    graph_ok=names==release_names and set(graph)==targets and all(release_matches(n,g) for n,g in graph.items())
    eligible=int((case/'graph.exit').read_text())==0 and exact and graph_ok
    report={'phase':phase,'proposal_sha256':sha(case/'proposal.lock'),'new_states':sorted(set(actual)-set(old)),
            'prior_state_drift':sorted(n for n in old if actual.get(n)!=old[n]),
            'delta_from_quarantine':difference(quarantine,actual),'delta_from_reviewed':difference(old,actual),
            'exact_expected_state_map':exact,'generation_graph_match':graph_ok,'eligible':eligible,'adoption':'NONE'}
else:
    candidate=readlock(pathlib.Path(sys.argv[4]))
    graph=read(case/'resolved-external-graph.json')
    assert candidate==wanted,'Candidate no longer matches exact allowed state map'
    assert set(graph)==set(candidate),sorted(set(graph)^set(candidate))
    assert all(graph[n]==prior[n] for n in old),'Prior graph/variants/edges/checksum drift'
    ksp=read(p/'reviewed-ksp.json')
    assert len(ksp)==8 and all(graph[n]==g for n,g in ksp.items())
    assert all(release_matches(n,graph[n]) for n in release_names),'Release graph differs from reviewed discovery beyond allowed metadata'
    assert all(artifacts_ok(g) for g in graph.values())
    report={'phase':phase,'eligible':True,'graph_sha256':sha(case/'resolved-external-graph.json'),
            'prior_graph_exact':True,'ksp_graph_exact':True,'release_states':sorted(release_names),
            'physical_artifact_records':sum(len(g.get('artifacts',[])) for g in graph.values()),'adoption':'NONE'}
(case/'delta-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_RECONCILIATION_DELTA',json.dumps({k:v for k,v in report.items() if k not in ('delta_from_quarantine','delta_from_reviewed')}),flush=True)
PY
    cp "$scratch/release-guard.py" "$evidence/release-guard.py.txt"
    prepare_release_project() {
        local name="$1" input="$2"
        test ! -e "$scratch/cache-$name"
        test ! -e "$scratch/$name"
        mkdir -p "$scratch/$name"
        git -C "$root" archive "$GITHUB_SHA" android-admin | tar -xf - -C "$scratch/$name"
        cp "$input" "$scratch/$name/android-admin/app/gradle.lockfile"
        cp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
        echo '81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f  gradle/wrapper/gradle-wrapper.jar' | (cd "$scratch/$name/android-admin";sha256sum -c -)
        grep -Fx 'distributionSha256Sum=20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78' "$scratch/$name/android-admin/gradle/wrapper/gradle-wrapper.properties"
    }
    release_graph() {
        local name="$1" target="$2" scope="$3" code
        shift 3
        mkdir -p "$target"
        cp "$reference" "$target/baseline.lock"
        set +e
        (cd "$scratch/$name/android-admin"; P0_OUT="$target" P0_SELECTIVE_MODE=1 P0_GRAPH_SCOPE="$scope" GRADLE_USER_HOME="$scratch/cache-$name" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/release-observer.init.gradle" "$@" :app:p0ResolveExternalGraph) > "$target/graph.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$target/graph.exit"
        cmp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
        echo "13C_P0_RELEASE_GRAPH $name $scope exit=$code"
        grep -m 6 -E '13C_P0_RESOLUTION_CAUSE|13C_P0_KOTLIN_METADATA|MissingLockStateException|LockOutOfDateException' "$target/graph.log" || true
    }
    # Two selective reconciliation probes use the rejected native proposal
    # only as diagnostic input. Bootstrap starts independently from reviewed.
    chosen=""
    for name in selective-common-pair selective-common-release bootstrap-selective; do
        target="$evidence/$name"
        mkdir -p "$target"
        input="$evidence/quarantined.lock"
        if [[ "$name" = bootstrap-selective ]]; then input="$reference"; fi
        prepare_release_project "$name" "$input"
        scope=RELEASE_ONLY
        modules="org.jetbrains.kotlin:kotlin-stdlib-common"
        if [[ "$name" = selective-common-pair ]]; then scope=RELEASE_RUNTIME_PAIR; fi
        if [[ "$name" = bootstrap-selective ]]; then
            set +e
            (cd "$scratch/$name/android-admin"; GRADLE_USER_HOME="$scratch/cache-$name" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain :app:dependencies --configuration releaseReverseMetadataValues --write-locks) > "$target/bootstrap.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/bootstrap.exit"
            cp "$scratch/$name/android-admin/app/gradle.lockfile" "$target/bootstrap.lock"
            cmp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
            if grep -Eq '(^|[[:space:]])FAILED([[:space:]]|$)' "$target/bootstrap.log"; then touch "$target/bootstrap-report-failed"; fi
            python3 "$scratch/release-guard.py" "$evidence" "$target" bootstrap
            if [[ "$(python3 -c 'import json,sys;print(int(json.load(open(sys.argv[1]))["eligible"]))' "$target/bootstrap-review.json")" != 1 ]]; then
                # Do not resolve using an out-of-scope intermediate lock.
                cp "$target/bootstrap.lock" "$target/proposal.lock"
                printf '125\n' > "$target/graph.exit"
                echo "13C_P0_RECONCILIATION_BOOTSTRAP_BLOCKED: selective generation not started"
                python3 "$scratch/release-guard.py" "$evidence" "$target" generation
                rm -rf "$scratch/$name" "$scratch/cache-$name"
                continue
            fi
            modules+=",androidx.concurrent:concurrent-futures,androidx.room:room-runtime,androidx.room:room-compiler,androidx.room:room-testing,androidx.work:work-runtime,androidx.work:work-testing"
        fi
        printf '%s\n' "$modules" > "$target/update-targets.txt"
        release_graph "$name" "$target" "$scope" --update-locks "$modules"
        cp "$scratch/$name/android-admin/app/gradle.lockfile" "$target/proposal.lock"
        python3 "$scratch/release-guard.py" "$evidence" "$target" generation
        if [[ -z "$chosen" && "$(python3 -c 'import json,sys;print(int(json.load(open(sys.argv[1]))["eligible"]))' "$target/delta-review.json")" = 1 ]]; then chosen="$name"; fi
        rm -rf "$scratch/$name" "$scratch/cache-$name"
    done
    printf '%s\n' "$chosen" > "$evidence/selected-method.txt"
    if [[ -n "$chosen" ]]; then
        proposal="$evidence/$chosen/proposal.lock"
        for name in replay-one replay-two; do
            target="$evidence/$name"
            mkdir -p "$target"
            prepare_release_project "$name" "$proposal"
            for task in processDebugMainManifest mergeDebugResources processReleaseMainManifest mergeReleaseResources; do
                set +e
                (cd "$scratch/$name/android-admin"; GRADLE_USER_HOME="$scratch/cache-$name" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain ":app:$task") > "$target/$task.log" 2>&1
                code=$?
                set -e
                printf '%s\n' "$code" > "$target/$task.exit"
                cmp "$proposal" "$scratch/$name/android-admin/app/gradle.lockfile"
                cmp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
                echo "13C_P0_RELEASE_TASK $name $task exit=$code"
            done
            for variant in debug release; do
                python3 - "$scratch/$name/android-admin" "$target" "$variant" <<'PY'
import sys,pathlib,json,hashlib
project,target=map(pathlib.Path,sys.argv[1:3]);variant=sys.argv[3]
files=list((project/'app/build/intermediates/merged_manifest'/variant).rglob('AndroidManifest.xml'))
if files:
    assert len(files)==1,files
    (target/(variant+'-merged.xml')).write_bytes(files[0].read_bytes())
# Record native merged resources if available. Never synthesize outputs.
root=project/'app/build/intermediates/merged_res'/variant
if root.is_dir():
    inventory={str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest() for f in sorted(root.rglob('*')) if f.is_file()}
    (target/(variant+'-resources-sha256.json')).write_text(json.dumps(inventory,sort_keys=True,indent=2))
PY
            done
            release_graph "$name" "$target/union" RELEASE_UNION
            cmp "$proposal" "$scratch/$name/android-admin/app/gradle.lockfile"
            if [[ "$(cat "$target/union/graph.exit")" = 0 ]]; then
                set +e
                python3 "$scratch/release-guard.py" "$evidence" "$target/union" replay "$proposal" > "$target/union/guard.log" 2>&1
                code=$?
                set -e
                printf '%s\n' "$code" > "$target/union/guard.exit"
                cat "$target/union/guard.log"
            fi
            rm -rf "$scratch/$name" "$scratch/cache-$name"
        done
    fi
    python3 - "$evidence" "$chosen" <<'PY'
import sys,pathlib,json,hashlib,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);chosen=sys.argv[2]
def read(f):return json.loads(f.read_text())
def code(f):return int(f.read_text()) if f.exists() else None
def sha(f):return hashlib.sha256(f.read_bytes()).hexdigest() if f.exists() else None
a='{http://schemas.android.com/apk/res/android}'
def release_policy(f):
    if not f.exists():return False
    m=E.parse(f).getroot();app=m.find('application')
    if app is None:return False
    debug=E.parse(p/'reviewed-debug.xml').getroot()
    def perms(m):return sorted(E.tostring(n,encoding='unicode').strip() for n in m.findall('uses-permission'))
    providers=[x for x in app.findall('provider') if x.get(a+'name')=='androidx.startup.InitializationProvider']
    job=[x for x in app.findall('service') if x.get(a+'name')=='androidx.work.impl.background.systemjob.SystemJobService']
    return (app.get(a+'debuggable','false')=='false' and app.get(a+'allowBackup')=='false' and app.get(a+'usesCleartextTraffic')=='false' and
        app.get(a+'networkSecurityConfig')=='@xml/network_security_config' and app.get(a+'fullBackupContent')=='@xml/backup_rules' and app.get(a+'dataExtractionRules')=='@xml/data_extraction_rules' and
        len(providers)==1 and providers[0].get(a+'exported')=='false' and
        {n.get(a+'name') for n in providers[0].findall('meta-data')}=={'androidx.emoji2.text.EmojiCompatInitializer','androidx.lifecycle.ProcessLifecycleInitializer','androidx.profileinstaller.ProfileInstallerInitializer'} and
        not any(x.get(a+'name')=='androidx.work.impl.diagnostics.DiagnosticsReceiver' for x in app.findall('receiver')) and
        not any(x.get(a+'name')=='androidx.activity.ComponentActivity' for x in app.findall('activity')) and
        len(job)==1 and job[0].get(a+'permission')=='android.permission.BIND_JOB_SERVICE' and perms(m)==perms(debug))
report={'generation':{n:read(p/n/'delta-review.json') for n in ('selective-common-pair','selective-common-release','bootstrap-selective')},'selected_method':chosen or None,'replays':{},'promotion':False,'status':'EVIDENCE_ONLY_OWNER_REVIEW_REQUIRED','runtime_and_86_regressions':'PENDING'}
if chosen:
    for n in ('replay-one','replay-two'):
        d=p/n
        report['replays'][n]={'tasks':{t:code(d/(t+'.exit')) for t in ('processDebugMainManifest','mergeDebugResources','processReleaseMainManifest','mergeReleaseResources')},'debug_sha256':sha(d/'debug-merged.xml'),'release_sha256':sha(d/'release-merged.xml'),'release_policy':release_policy(d/'release-merged.xml'),'resources_sha256':{v:sha(d/(v+'-resources-sha256.json')) for v in ('debug','release')},'graph_exit':code(d/'union/graph.exit'),'guard_exit':code(d/'union/guard.exit'),'graph_sha256':sha(d/'union/resolved-external-graph.json')}
    x,y=report['replays'].values()
    report['resources_inventory_equal']=all(x['resources_sha256'][v] is not None and x['resources_sha256'][v]==y['resources_sha256'][v] for v in ('debug','release'))
    report['candidate_evidence_pass']=(all(all(v==0 for v in r['tasks'].values()) and r['debug_sha256']==sha(p/'reviewed-debug.xml') and r['release_policy'] and r['graph_exit']==0 and r['guard_exit']==0 for r in (x,y)) and x['release_sha256']==y['release_sha256'] and x['graph_sha256']==y['graph_sha256'] and report['resources_inventory_equal'])
else:report['candidate_evidence_pass']=False
(p/'reconciliation-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_RECONCILIATION_REVIEW',json.dumps({'selected_method':report['selected_method'],'candidate_evidence_pass':report['candidate_evidence_pass'],'generation':{n:r['eligible'] for n,r in report['generation'].items()},'replays':report['replays'],'promotion':False}),flush=True)
PY
    git -C "$root" diff --exit-code
    echo '### Release metadata reconciliation experiment only. No promotion, full build, P1 or deployment.' >> "$GITHUB_STEP_SUMMARY"
    exit 1
fi
# Rev40: Release lock coverage from the exact reviewed, unpromoted candidate.
if [[ "${1:-}" = --native-release-coverage ]]; then
    reviewed=9baa7fad37e6bed9e728307873650460a0567632
    prior=be9f6b01ffcf146079c5b3b7d6d9865ddaa82b8c
    evidence="$out/native-release-coverage"
    mkdir -p "$evidence"
    python3 - "$base" "$prior" <<'PY'
import subprocess,sys
base,prior=sys.argv[1:]
allowed={
"android-admin/settings.gradle.kts","android-admin/build.gradle.kts","android-admin/gradle/libs.versions.toml",
"android-admin/gradle/verification-metadata.xml","android-admin/app/build.gradle.kts","android-admin/app/gradle.lockfile",
".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md",
"android-admin/app/src/main/AndroidManifest.xml","android-admin/app/src/main/res/xml/backup_rules.xml","android-admin/app/src/main/res/xml/data_extraction_rules.xml"}
paths=set(subprocess.check_output(["git","diff","--name-only",base,"HEAD"],text=True).splitlines())
delta=set(subprocess.check_output(["git","diff","--name-only",prior,"HEAD"],text=True).splitlines())
assert paths<=allowed and len(paths)<=12,paths
assert delta=={".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"},delta
print("13C_P0_RELEASE_SCOPE",len(paths),"/12",flush=True)
PY
    git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml android-admin/app/src/main/java android-admin/app/src/test android-admin/app/src/androidTest android-admin/app/src/main/res/xml/network_security_config.xml
    git diff --exit-code "$reviewed" HEAD -- android-admin/app android-admin/build.gradle.kts android-admin/settings.gradle.kts android-admin/gradle
    scratch="$(mktemp -d "$RUNNER_TEMP/13c-release.XXXXXX")"
    trap 'rm -rf "$scratch"' EXIT
    python3 - "$RUNNER_TEMP/13c-reviewed-manifest.zip" "$evidence" <<'PY'
import pathlib,sys,zipfile,hashlib,json
archive,p=map(pathlib.Path,sys.argv[1:])
def sha(b):return hashlib.sha256(b).hexdigest()
assert sha(archive.read_bytes())=="2406d7bdec6b2530b50e454d9505072aa11368a6dbfa8e8f84ea157b59be4fbb"
entries={
"manifest-policy/reviewed.lock":("reviewed.lock","008d3c5dd71084f4cfcb587b37068e76cbbb9abdeb1e04fbf32229b08ac46588"),
"manifest-policy/reviewed-verification.xml":("reviewed-verification.xml","4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22"),
"manifest-policy/reviewed-full.json":("reviewed-full.json","2a5f66d5c15f1ae9670de85bcaa41835209b1de4510d4e591952f481f5dbc0ac"),
"manifest-policy/reviewed-ksp.json":("reviewed-ksp.json","b14ee1dfc44fd02adf2d3beedee3c632c50ba6fdc2341600a372b832be5b40d0"),
"manifest-policy/hardened-one/debug-merged.xml":("reviewed-debug.xml","51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406"),
"manifest-policy/hardened-two/debug-merged.xml":("reviewed-debug-two.xml","51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406")}
with zipfile.ZipFile(archive) as z:
    assert len(z.namelist())==92 and len(set(z.namelist()))==92 and z.testzip() is None
    for source,(target,expected) in entries.items():
        b=z.read(source);assert sha(b)==expected,source
        (p/target).write_bytes(b)
    report=json.loads(z.read("manifest-policy/manifest-policy-review.json"))
    assert report["promotion"] is False
    for n in ("hardened-one","hardened-two"):
        assert report["cases"][n]["debug"]["policy_exit"]==0 and report["cases"][n]["full_graph_exact"]
    (p/"prior-policy-review.json").write_text(json.dumps(report,indent=2))
print("13C_P0_RELEASE_PINNED_INPUT_PASS",flush=True)
PY
    reference="$evidence/reviewed.lock"
    seed="$evidence/reviewed-verification.xml"
    git show 712c4713ef3a36c8785356cbb18d9c0546cd1fac:android-admin/scripts/preflight-13c.sh > "$scratch/observer-source.sh"
    python3 - "$scratch" <<'PY'
import sys,pathlib
p=pathlib.Path(sys.argv[1]);s=(p/"observer-source.sh").read_text()
anchor="cat > \"$scratch/p0-resolver.init.gradle\" <<'GROOVY'\n"
assert s.count(anchor)==1
body=s.split(anchor,1)[1].split("\nGROOVY\n",1)[0]
def replace(old,new):
    global body
    assert body.count(old)==1,old
    body=body.replace(old,new)
replace("            def report = [:]\n            names.each { name ->", """            def releaseNames = new TreeSet<String>(app.configurations.findAll { c ->
                c.canBeResolved && c.name.toLowerCase(Locale.ROOT).contains('release')
            }.collect { it.name })
            assert releaseNames.containsAll(['releaseReverseMetadataValues','releaseRuntimeClasspath'])
            def releaseScope=System.getenv('P0_GRAPH_SCOPE')=='RELEASE_ONLY'
            def unionScope=System.getenv('P0_GRAPH_SCOPE')=='RELEASE_UNION'
            new File(System.getenv('P0_OUT'),'release-configurations.json').text=JsonOutput.prettyPrint(JsonOutput.toJson(releaseNames))
            if (releaseScope) { names.clear(); names.addAll(releaseNames) }
            if (unionScope) names.addAll(releaseNames)
            def ordered = names.toList()
            if (releaseScope || unionScope) {
                ordered.remove('releaseReverseMetadataValues')
                ordered.remove('releaseRuntimeClasspath')
                ordered.add(0,'releaseRuntimeClasspath')
                ordered.add(0,'releaseReverseMetadataValues')
            }
            def report = [:]
            ordered.each { name ->""")
replace("            if (kspOnly || membershipOnly || controlledSet) {","            if (kspOnly || membershipOnly || controlledSet || releaseScope) {")
(p/"release-observer.init.gradle").write_text(body+"\n")
PY
    cp "$scratch/release-observer.init.gradle" "$evidence/release-observer.init.gradle.txt"
    cat > "$scratch/release-guard.py" <<'PY'
import pathlib,sys,json,hashlib,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);case=pathlib.Path(sys.argv[2]);phase=sys.argv[3]
common='org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21'
def readlock(path):
    result={};empty=set();seen=set()
    for line in path.read_text().splitlines():
        if not line or line.startswith('#'):continue
        coord,sep,configs=line.partition('=')
        assert sep and coord not in seen
        seen.add(coord)
        for c in filter(None,configs.split(',')):
            result.setdefault(c,set())
            if coord=='empty':empty.add(c)
            else:result[c].add(coord)
    assert all(not result[c] for c in empty)
    return result
def read(path):return json.loads(path.read_text())
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
old=readlock(p/'reviewed.lock');prior=read(p/'reviewed-full.json')
assert len(old)==37 and set(old)==set(prior)
assert all('release' not in n.lower() for n in old)
assert not any(common in v for v in old.values())
known=set().union(*old.values())
ns={'v':'https://schema.gradle.org/dependency-verification'}
verified={}
for c in E.parse(p/'reviewed-verification.xml').findall('v:components/v:component',ns):
    coord=':'.join(c.get(k) for k in ('group','name','version'))
    for a in c.findall('v:artifact',ns):
        verified[(coord,a.get('name'))]={h.get('value') for h in a.findall('v:sha256',ns)}
def peer(name):return name.replace('Release','Debug').replace('release','debug')
def check_new(name,coords):
    # No new coordinate/version beyond the pinned graph. Also reject changed
    # versions relative to the corresponding Debug configuration, if any.
    counterpart=old.get(peer(name),set())
    bymodule={x.rsplit(':',1)[0]:x for x in counterpart}
    return sorted(x for x in coords if x not in known or x==common or (x.rsplit(':',1)[0] in bymodule and bymodule[x.rsplit(':',1)[0]]!=x))
def artifacts_ok(g):
    return all(a['sha256'] in verified.get((a['component'],a['file']),set()) for a in g.get('artifacts',[]))
if phase=='generation':
    actual=readlock(case/'proposal.lock')
    changed={k:{'added':sorted(actual.get(k,set())-old.get(k,set())),'removed':sorted(old.get(k,set())-actual.get(k,set())),'before_present':k in old,'after_present':k in actual} for k in sorted(set(old)|set(actual)) if old.get(k)!=actual.get(k) or (k in old)!=(k in actual)}
    gfile=case/'resolved-external-graph.json';nfile=case/'release-configurations.json'
    graph=read(gfile) if gfile.exists() else {}
    names=set(read(nfile)) if nfile.exists() else set()
    new=set(actual)-set(old)
    drift=sorted(k for k in old if k not in actual or actual[k]!=old[k])
    unsupported={k:check_new(k,actual[k]) for k in sorted(new) if check_new(k,actual[k])}
    eligible=(int((case/'graph.exit').read_text())==0 and not drift and not unsupported and
              new==names==set(graph) and bool(names) and
              all('release' in k.lower() and graph[k]['status']=='RESOLVED' and set(graph[k]['components'])==actual[k] and artifacts_ok(graph[k]) for k in new))
    report={'phase':phase,'proposal_sha256':sha(case/'proposal.lock'),'new_states':sorted(new),'enumerated_release_states':sorted(names),'prior_state_drift':drift,'unsupported_coordinates_or_versions':unsupported,'exact_delta':changed,'eligible':eligible,'adoption':'NONE'}
else:
    candidate=readlock(pathlib.Path(sys.argv[4]))
    graph=read(case/'resolved-external-graph.json')
    new=set(candidate)-set(old)
    assert set(graph)==set(candidate),sorted(set(graph)^set(candidate))
    assert all(graph[n]==prior[n] for n in old),'Prior graph/variants/edges/checksum drift'
    assert all(graph[n]['status']=='RESOLVED' and set(graph[n]['components'])==candidate[n] and not check_new(n,candidate[n]) and artifacts_ok(graph[n]) for n in new)
    assert all(artifacts_ok(g) for g in graph.values())
    report={'phase':phase,'eligible':True,'graph_sha256':sha(case/'resolved-external-graph.json'),'prior_graph_exact':True,'release_states':sorted(new),'physical_artifact_records':sum(len(g.get('artifacts',[])) for g in graph.values()),'adoption':'NONE'}
(case/'delta-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_RELEASE_DELTA',json.dumps({k:v for k,v in report.items() if k!='exact_delta'}),flush=True)
PY
    cp "$scratch/release-guard.py" "$evidence/release-guard.py.txt"
    prepare_release_project() {
        local name="$1" input="$2"
        test ! -e "$scratch/cache-$name"
        test ! -e "$scratch/$name"
        mkdir -p "$scratch/$name"
        git -C "$root" archive "$GITHUB_SHA" android-admin | tar -xf - -C "$scratch/$name"
        cp "$input" "$scratch/$name/android-admin/app/gradle.lockfile"
        cp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
        echo '81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f  gradle/wrapper/gradle-wrapper.jar' | (cd "$scratch/$name/android-admin";sha256sum -c -)
        grep -Fx 'distributionSha256Sum=20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78' "$scratch/$name/android-admin/gradle/wrapper/gradle-wrapper.properties"
    }
    release_graph() {
        local name="$1" target="$2" scope="$3" code
        shift 3
        mkdir -p "$target"
        cp "$reference" "$target/baseline.lock"
        set +e
        (cd "$scratch/$name/android-admin"; P0_OUT="$target" P0_SELECTIVE_MODE=1 P0_GRAPH_SCOPE="$scope" GRADLE_USER_HOME="$scratch/cache-$name" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/release-observer.init.gradle" "$@" :app:p0ResolveExternalGraph) > "$target/graph.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$target/graph.exit"
        cmp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
        echo "13C_P0_RELEASE_GRAPH $name $scope exit=$code"
        grep -m 6 -E '13C_P0_RESOLUTION_CAUSE|13C_P0_KOTLIN_METADATA|MissingLockStateException|LockOutOfDateException' "$target/graph.log" || true
    }
    # Scoped native generation experiments; no proposal is merged with another.
    chosen=""
    for name in selective-futures selective-p0 native-release-write; do
        target="$evidence/$name"
        prepare_release_project "$name" "$reference"
        args=()
        case "$name" in
          selective-futures) args=(--update-locks androidx.concurrent:concurrent-futures);;
          selective-p0) args=(--update-locks androidx.concurrent:concurrent-futures,androidx.room:room-runtime,androidx.room:room-compiler,androidx.room:room-testing,androidx.work:work-runtime,androidx.work:work-testing);;
          native-release-write) args=(--write-locks);;
        esac
        release_graph "$name" "$target" RELEASE_ONLY "${args[@]}"
        cp "$scratch/$name/android-admin/app/gradle.lockfile" "$target/proposal.lock"
        python3 "$scratch/release-guard.py" "$evidence" "$target" generation
        if [[ -z "$chosen" && "$(python3 -c 'import json,sys;print(int(json.load(open(sys.argv[1]))["eligible"]))' "$target/delta-review.json")" = 1 ]]; then chosen="$name"; fi
        rm -rf "$scratch/$name" "$scratch/cache-$name"
    done
    printf '%s\n' "$chosen" > "$evidence/selected-method.txt"
    if [[ -n "$chosen" ]]; then
        proposal="$evidence/$chosen/proposal.lock"
        for name in replay-one replay-two; do
            target="$evidence/$name"
            mkdir -p "$target"
            prepare_release_project "$name" "$proposal"
            for task in processDebugMainManifest mergeDebugResources processReleaseMainManifest mergeReleaseResources; do
                set +e
                (cd "$scratch/$name/android-admin"; GRADLE_USER_HOME="$scratch/cache-$name" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain ":app:$task") > "$target/$task.log" 2>&1
                code=$?
                set -e
                printf '%s\n' "$code" > "$target/$task.exit"
                cmp "$proposal" "$scratch/$name/android-admin/app/gradle.lockfile"
                cmp "$seed" "$scratch/$name/android-admin/gradle/verification-metadata.xml"
                echo "13C_P0_RELEASE_TASK $name $task exit=$code"
            done
            for variant in debug release; do
                python3 - "$scratch/$name/android-admin" "$target" "$variant" <<'PY'
import sys,pathlib
project,target=map(pathlib.Path,sys.argv[1:3]);variant=sys.argv[3]
files=list((project/'app/build/intermediates/merged_manifest'/variant).rglob('AndroidManifest.xml'))
if files:
    assert len(files)==1,files
    (target/(variant+'-merged.xml')).write_bytes(files[0].read_bytes())
PY
            done
            release_graph "$name" "$target/union" RELEASE_UNION
            cmp "$proposal" "$scratch/$name/android-admin/app/gradle.lockfile"
            if [[ "$(cat "$target/union/graph.exit")" = 0 ]]; then
                set +e
                python3 "$scratch/release-guard.py" "$evidence" "$target/union" replay "$proposal" > "$target/union/guard.log" 2>&1
                code=$?
                set -e
                printf '%s\n' "$code" > "$target/union/guard.exit"
                cat "$target/union/guard.log"
            fi
            rm -rf "$scratch/$name" "$scratch/cache-$name"
        done
    fi
    python3 - "$evidence" "$chosen" <<'PY'
import sys,pathlib,json,hashlib,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);chosen=sys.argv[2]
def read(f):return json.loads(f.read_text())
def code(f):return int(f.read_text()) if f.exists() else None
def sha(f):return hashlib.sha256(f.read_bytes()).hexdigest() if f.exists() else None
a='{http://schemas.android.com/apk/res/android}'
def release_policy(f):
    if not f.exists():return False
    m=E.parse(f).getroot();app=m.find('application')
    if app is None:return False
    debug=E.parse(p/'reviewed-debug.xml').getroot()
    def perms(m):return sorted(E.tostring(n,encoding='unicode').strip() for n in m.findall('uses-permission'))
    providers=[x for x in app.findall('provider') if x.get(a+'name')=='androidx.startup.InitializationProvider']
    job=[x for x in app.findall('service') if x.get(a+'name')=='androidx.work.impl.background.systemjob.SystemJobService']
    return (app.get(a+'debuggable','false')=='false' and app.get(a+'allowBackup')=='false' and app.get(a+'usesCleartextTraffic')=='false' and
        app.get(a+'networkSecurityConfig')=='@xml/network_security_config' and app.get(a+'fullBackupContent')=='@xml/backup_rules' and app.get(a+'dataExtractionRules')=='@xml/data_extraction_rules' and
        len(providers)==1 and providers[0].get(a+'exported')=='false' and
        {n.get(a+'name') for n in providers[0].findall('meta-data')}=={'androidx.emoji2.text.EmojiCompatInitializer','androidx.lifecycle.ProcessLifecycleInitializer','androidx.profileinstaller.ProfileInstallerInitializer'} and
        not any(x.get(a+'name')=='androidx.work.impl.diagnostics.DiagnosticsReceiver' for x in app.findall('receiver')) and
        not any(x.get(a+'name')=='androidx.activity.ComponentActivity' for x in app.findall('activity')) and
        len(job)==1 and job[0].get(a+'permission')=='android.permission.BIND_JOB_SERVICE' and perms(m)==perms(debug))
report={'generation':{n:read(p/n/'delta-review.json') for n in ('selective-futures','selective-p0','native-release-write')},'selected_method':chosen or None,'replays':{},'promotion':False,'status':'EVIDENCE_ONLY_OWNER_REVIEW_REQUIRED','runtime_and_86_regressions':'PENDING'}
if chosen:
    for n in ('replay-one','replay-two'):
        d=p/n
        report['replays'][n]={'tasks':{t:code(d/(t+'.exit')) for t in ('processDebugMainManifest','mergeDebugResources','processReleaseMainManifest','mergeReleaseResources')},'debug_sha256':sha(d/'debug-merged.xml'),'release_sha256':sha(d/'release-merged.xml'),'release_policy':release_policy(d/'release-merged.xml'),'graph_exit':code(d/'union/graph.exit'),'guard_exit':code(d/'union/guard.exit'),'graph_sha256':sha(d/'union/resolved-external-graph.json')}
    x,y=report['replays'].values()
    report['candidate_evidence_pass']=(all(all(v==0 for v in r['tasks'].values()) and r['debug_sha256']==sha(p/'reviewed-debug.xml') and r['release_policy'] and r['graph_exit']==0 and r['guard_exit']==0 for r in (x,y)) and x['release_sha256']==y['release_sha256'] and x['graph_sha256']==y['graph_sha256'])
else:report['candidate_evidence_pass']=False
(p/'release-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_RELEASE_REVIEW',json.dumps({'selected_method':report['selected_method'],'candidate_evidence_pass':report['candidate_evidence_pass'],'generation':{n:r['eligible'] for n,r in report['generation'].items()},'replays':report['replays'],'promotion':False}),flush=True)
PY
    git -C "$root" diff --exit-code
    echo '### Release coverage experiment only. No promotion, full build, P1 or deployment.' >> "$GITHUB_STEP_SUMMARY"
    exit 1
fi
# Rev38: exact previously validated candidate; no dependency generation.
if [[ "${1:-}" = --manifest-policy ]]; then
    reviewed=712c4713ef3a36c8785356cbb18d9c0546cd1fac
    prior=cac8962d4a9b8e605fc9f20ed832ad46c2fdd37f
    evidence="$out/manifest-policy"
    mkdir -p "$evidence"
    python3 - "$base" "$prior" <<'PY'
import sys,subprocess
base,prior=sys.argv[1:]
old_allowed={
"android-admin/settings.gradle.kts","android-admin/build.gradle.kts","android-admin/gradle/libs.versions.toml",
"android-admin/gradle/verification-metadata.xml","android-admin/app/build.gradle.kts","android-admin/app/gradle.lockfile",
".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"}
new_allowed={"android-admin/app/src/main/AndroidManifest.xml","android-admin/app/src/main/res/xml/backup_rules.xml","android-admin/app/src/main/res/xml/data_extraction_rules.xml"}
paths=set(subprocess.check_output(["git","diff","--name-only",base,"HEAD"],text=True).splitlines())
delta=set(subprocess.check_output(["git","diff","--name-only",prior,"HEAD"],text=True).splitlines())
assert paths<=old_allowed|new_allowed and len(paths)<=12,paths
assert delta==new_allowed|{".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"},delta
print("13C_P0_MANIFEST_SCOPE",len(paths),"/12; delta",len(delta))
PY
    git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml android-admin/app/src/main/res/xml/network_security_config.xml android-admin/app/src/main/java android-admin/app/src/test android-admin/app/src/androidTest
    git diff --exit-code "$reviewed" HEAD -- android-admin/build.gradle.kts android-admin/app/build.gradle.kts android-admin/settings.gradle.kts android-admin/gradle/libs.versions.toml
    scratch="$(mktemp -d "$RUNNER_TEMP/13c-manifest.XXXXXX")"
    trap 'rm -rf "$scratch"' EXIT
    archive="$RUNNER_TEMP/13c-reviewed-candidate.zip"
    python3 - "$archive" "$evidence" <<'PY'
import hashlib,json,pathlib,sys,zipfile
archive,p=map(pathlib.Path,sys.argv[1:])
def sha(data):return hashlib.sha256(data).hexdigest()
assert sha(archive.read_bytes())=="a235ac12dfd33d3e9d36518075f8b8e278770b4e304a26b87f276dafee652b38","Pinned ZIP hash mismatch"
entries={
"controlled-transitive-kotlin/upgrade/futures-only/proposal.lock":("reviewed.lock","008d3c5dd71084f4cfcb587b37068e76cbbb9abdeb1e04fbf32229b08ac46588"),
"candidate-verification.xml":("reviewed-verification.xml","4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22"),
"native-agp/controlled-replay-one-merged.xml":("reviewed-debug.xml","2d9183f0e42bf375a9b663943097f994f042cc67e16f9f19f31dc54b6cbec980"),
"native-agp/controlled-replay-two-merged.xml":("reviewed-debug-two.xml","2d9183f0e42bf375a9b663943097f994f042cc67e16f9f19f31dc54b6cbec980"),
"controlled-transitive-kotlin/strict-replay-one/ksp/resolved-external-graph.json":("reviewed-ksp.json","b14ee1dfc44fd02adf2d3beedee3c632c50ba6fdc2341600a372b832be5b40d0"),
"controlled-transitive-kotlin/strict-replay-one/full/resolved-external-graph.json":("reviewed-full.json","2a5f66d5c15f1ae9670de85bcaa41835209b1de4510d4e591952f481f5dbc0ac"),
"controlled-transitive-kotlin/controlled-review.json":("prior-review.json","116dbcc18806e370c74657987eaecd02eee37b96f2885ac99ee47fb4600ea369")}
with zipfile.ZipFile(archive) as z:
    assert len(z.namelist())==197 and len(set(z.namelist()))==197 and z.testzip() is None
    for source,(dest,expected) in entries.items():
        data=z.read(source)
        assert sha(data)==expected,source
        (p/dest).write_bytes(data)
review=json.loads((p/"prior-review.json").read_text())
assert review["candidate_evidence_pass"] is True and review["promotion"] is False and review["native_replay_exits"]==[0,0]
print("13C_P0_MANIFEST_PINNED_EVIDENCE_PASS",flush=True)
PY
    git show "$base:android-admin/app/gradle.lockfile" > "$evidence/baseline.lock"
    git show "$reviewed:android-admin/scripts/preflight-13c.sh" > "$scratch/reviewed-script.sh"
    python3 - "$scratch" <<'PY'
import pathlib,sys
p=pathlib.Path(sys.argv[1]);s=(p/"reviewed-script.sh").read_text()
anchor="cat > \"$scratch/p0-resolver.init.gradle\" <<'GROOVY'\n"
# Extract only the previously reviewed Groovy observer, not executable shell.
assert s.count(anchor)==1
body=s.split(anchor,1)[1].split("\nGROOVY\n",1)[0]
assert "p0ResolveExternalGraph" in body and len(body)>5000
(p/"reviewed-resolver.init.gradle").write_text(body+"\n")
PY
    cat > "$scratch/manifest-policy.py" <<'PY'
import sys,pathlib,json,xml.etree.ElementTree as E
a="{http://schemas.android.com/apk/res/android}";t="{http://schemas.android.com/tools}"
p=pathlib.Path(sys.argv[1]);mode=sys.argv[2]
def canon(x):
    return (x.tag,tuple(sorted(x.attrib.items())),(x.text or "").strip(),tuple(sorted((canon(c) for c in x),key=repr)))
def component(app,tag,name):
    matches=[x for x in app.findall(tag) if x.get(a+"name")==name]
    assert len(matches)==1,(tag,name,len(matches))
    return matches[0]
def check_resources(project):
    domains={"root","file","database","sharedpref","external","device_root","device_file","device_database","device_sharedpref"}
    r=project/"app/src/main/res/xml"
    legacy=E.parse(r/"backup_rules.xml").getroot()
    modern=E.parse(r/"data_extraction_rules.xml").getroot()
    assert legacy.tag=="full-backup-content" and not legacy.attrib
    assert modern.tag=="data-extraction-rules" and not modern.attrib
    assert [x.tag for x in modern]==["cloud-backup","device-transfer"]
    assert modern[0].attrib=={"disableIfNoEncryptionCapabilities":"true"} and not modern[1].attrib
    for section in (legacy,*modern):
        assert len(section)==9 and all(x.tag=="exclude" and x.attrib=={"domain":x.get("domain"),"path":"."} and not len(x) for x in section)
        assert {x.get("domain") for x in section}==domains
    security=E.parse(r/"network_security_config.xml").getroot()
    assert security.find("base-config").get("cleartextTrafficPermitted")=="false"
    assert [x.get("src") for x in security.findall(".//certificates")]==["system"] and security.find("debug-overrides") is None
    return {"backup_domains":sorted(domains),"legacy_cloud_d2d":True,"network_config_preserved":True}
if mode=="source":
    project=pathlib.Path(sys.argv[3]);report=check_resources(project)
    f=project/"app/src/main/AndroidManifest.xml";m=E.parse(f).getroot();app=m.find("application")
    provider=component(app,"provider","androidx.startup.InitializationProvider")
    assert provider.get(a+"exported")=="false" and provider.get(t+"node")=="merge"
    assert len(provider)==1 and provider[0].get(a+"name")=="androidx.work.WorkManagerInitializer" and provider[0].get(t+"node")=="remove"
    assert component(app,"receiver","androidx.work.impl.diagnostics.DiagnosticsReceiver").get(t+"node")=="remove"
    if sys.argv[4]=="foreground":
        E.SubElement(m,"uses-permission",{a+"name":"android.permission.FOREGROUND_SERVICE",t+"node":"remove"})
        E.SubElement(app,"service",{a+"name":"androidx.work.impl.foreground.SystemForegroundService",t+"node":"remove"})
    if sys.argv[4]=="directboot":
        E.SubElement(app,"service",{a+"name":"androidx.room.MultiInstanceInvalidationService",a+"directBootAware":"false",t+"replace":"android:directBootAware"})
    if sys.argv[4] in ("foreground","directboot"):
        E.register_namespace("android",a[1:-1]);E.register_namespace("tools",t[1:-1]);E.ElementTree(m).write(f,encoding="utf-8",xml_declaration=True)
    (p/"source-review.json").write_text(json.dumps(report,indent=2))
    sys.exit(0)
actual=E.parse(p).getroot();old=E.parse(sys.argv[3]).getroot();case=sys.argv[4];variant=sys.argv[5]
app=actual.find("application");expected=old.find("application")
if case!="control":
    provider=component(expected,"provider","androidx.startup.InitializationProvider")
    provider.remove(component(provider,"meta-data","androidx.work.WorkManagerInitializer"))
    expected.remove(component(expected,"receiver","androidx.work.impl.diagnostics.DiagnosticsReceiver"))
    if case=="foreground":
        old.remove(component(old,"uses-permission","android.permission.FOREGROUND_SERVICE"))
        expected.remove(component(expected,"service","androidx.work.impl.foreground.SystemForegroundService"))
    if case=="directboot":
        component(expected,"service","androidx.room.MultiInstanceInvalidationService").set(a+"directBootAware","false")
assert canon(actual)==canon(old),"Unexpected merged manifest delta"
assert app.get(a+"allowBackup")=="false" and app.get(a+"usesCleartextTraffic")=="false"
assert app.get(a+"networkSecurityConfig")=="@xml/network_security_config"
assert app.get(a+"fullBackupContent")=="@xml/backup_rules" and app.get(a+"dataExtractionRules")=="@xml/data_extraction_rules"
assert component(app,"provider","androidx.startup.InitializationProvider").get(a+"exported")=="false"
assert component(app,"service","androidx.work.impl.background.systemjob.SystemJobService").get(a+"permission")=="android.permission.BIND_JOB_SERVICE"
if variant=="release":
    assert app.get(a+"debuggable","false")=="false"
    assert not any(x.get(a+"name")=="androidx.activity.ComponentActivity" for x in app.findall("activity"))
print("13C_P0_MANIFEST_EXACT_DELTA_PASS",case,variant,flush=True)
PY
    run_task() {
        local project="$1" cache="$2" target="$3" task="$4" code
        set +e
        (cd "$project"; GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain "$task") > "$target.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$target.exit"
        cmp "$evidence/reviewed.lock" "$project/app/gradle.lockfile"
        cmp "$evidence/reviewed-verification.xml" "$project/gradle/verification-metadata.xml"
        echo "13C_P0_MANIFEST_TASK $task $target exit=$code"
        if [[ "$code" != 0 ]]; then grep -m 10 -E 'MissingLockStateException|LockOutOfDateException|Could not resolve|What went wrong|Execution failed' "$target.log" || true; fi
    }
    for name in control hardened-one hardened-two foreground directboot; do
        target="$evidence/$name"
        project="$scratch/$name/android-admin"
        cache="$scratch/cache-$name"
        mkdir -p "$scratch/$name" "$target"
        test ! -e "$cache"
        revision="$GITHUB_SHA"
        if [[ "$name" = control ]]; then revision="$reviewed"; fi
        git -C "$root" archive "$revision" android-admin | tar -xf - -C "$scratch/$name"
        cp "$evidence/reviewed.lock" "$project/app/gradle.lockfile"
        cp "$evidence/reviewed-verification.xml" "$project/gradle/verification-metadata.xml"
        echo '81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f  gradle/wrapper/gradle-wrapper.jar' | (cd "$project";sha256sum -c -)
        grep -Fx 'distributionSha256Sum=20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78' "$project/gradle/wrapper/gradle-wrapper.properties"
        if [[ "$name" != control ]]; then python3 "$scratch/manifest-policy.py" "$target" source "$project" "$name"; fi
        cp "$project/app/src/main/AndroidManifest.xml" "$target/source.xml"
        cp "$project/app/src/main/res/xml/backup_rules.xml" "$target/backup_rules.xml"
        cp "$project/app/src/main/res/xml/data_extraction_rules.xml" "$target/data_extraction_rules.xml"
        for variant in debug release; do
            case "$variant" in debug) cap=Debug;; release) cap=Release;; esac
            run_task "$project" "$cache" "$target/$variant-manifest" ":app:process${cap}MainManifest"
            if [[ "$(cat "$target/$variant-manifest.exit")" = 0 ]]; then
                python3 - "$project" "$target" "$variant" <<'PY'
import pathlib,sys
project,target=map(pathlib.Path,sys.argv[1:3]);variant=sys.argv[3]
files=list((project/"app/build/intermediates/merged_manifest"/variant).rglob("AndroidManifest.xml"))
assert len(files)==1,files
(target/(variant+"-merged.xml")).write_bytes(files[0].read_bytes())
PY
                if [[ "$name" = control && "$variant" = debug ]]; then cmp "$evidence/reviewed-debug.xml" "$target/debug-merged.xml"; fi
                baseline="$evidence/control/$variant-merged.xml"
                if [[ -s "$baseline" ]]; then
                    set +e
                    python3 "$scratch/manifest-policy.py" "$target/$variant-merged.xml" compare "$baseline" "$name" "$variant" > "$target/$variant-policy.log" 2>&1
                    code=$?
                    set -e
                    printf '%s\n' "$code" > "$target/$variant-policy.exit"
                    cat "$target/$variant-policy.log"
                fi
            fi
            run_task "$project" "$cache" "$target/$variant-resources" ":app:merge${cap}Resources"
        done
        if [[ "$name" = hardened-one || "$name" = hardened-two ]]; then
            mkdir -p "$target/full-graph"
            cp "$evidence/baseline.lock" "$target/full-graph/baseline.lock"
            set +e
            (cd "$project"; P0_OUT="$target/full-graph" P0_SELECTIVE_MODE=1 P0_GRAPH_SCOPE=FULL GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/reviewed-resolver.init.gradle" :app:p0ResolveExternalGraph) > "$target/full-graph/graph.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/full-graph/graph.exit"
            cmp "$evidence/reviewed.lock" "$project/app/gradle.lockfile"
            cmp "$evidence/reviewed-verification.xml" "$project/gradle/verification-metadata.xml"
            echo "13C_P0_MANIFEST_GRAPH $name exit=$code"
        fi
        rm -rf "$scratch/$name" "$cache"
    done
    python3 - "$evidence" <<'PY'
import pathlib,sys,json,hashlib
p=pathlib.Path(sys.argv[1])
def outcome(path):
    return int(path.read_text()) if path.exists() else None
def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.exists() else None
cases={}
for name in ("control","hardened-one","hardened-two","foreground","directboot"):
    d=p/name
    cases[name]={v:{"manifest_exit":outcome(d/(v+"-manifest.exit")),"resources_exit":outcome(d/(v+"-resources.exit")),"policy_exit":outcome(d/(v+"-policy.exit")),"manifest_sha256":digest(d/(v+"-merged.xml"))} for v in ("debug","release")}
    if name.startswith("hardened"):
        g=d/"full-graph"
        cases[name]["full_graph_exit"]=outcome(g/"graph.exit")
        cases[name]["full_graph_exact"]=digest(g/"resolved-external-graph.json")==digest(p/"reviewed-full.json")
def passed(name,variant):
    c=cases[name][variant]
    return all(c[k]==0 for k in ("manifest_exit","resources_exit","policy_exit"))
primary=all(passed(n,"debug") and passed(n,"release") and cases[n]["full_graph_exit"]==0 and cases[n]["full_graph_exact"] for n in ("hardened-one","hardened-two"))
repro=all(cases["hardened-one"][v]["manifest_sha256"] is not None and cases["hardened-one"][v]["manifest_sha256"]==cases["hardened-two"][v]["manifest_sha256"] for v in ("debug","release"))
report={"cases":cases,"tracked_policy_static_evidence_pass":primary and repro,"foreground_experiment_only":True,"directboot_experiment_only":True,"runtime_security_and_86_regressions":"PENDING","promotion":False,"status":"EVIDENCE_ONLY_OWNER_REVIEW_REQUIRED"}
(p/"manifest-policy-review.json").write_text(json.dumps(report,indent=2))
print("13C_P0_MANIFEST_POLICY_REVIEW",json.dumps(report),flush=True)
PY
    git -C "$root" diff --exit-code
    echo '### Manifest policy evidence only; no promotion, no full build or P1. Release missing locks and runtime security remain gated.' >> "$GITHUB_STEP_SUMMARY"
    # Intentional hold, even if all static evidence passes.
    exit 1
fi
export P0_SELECTIVE_MODE=0
export P0_KSP_COVERAGE=0
export P0_MEMBERSHIP_COVERAGE=0
export P0_CONTROLLED_TRANSITIVE=0
if [[ "${1:-}" = --selective-p0 || "${1:-}" = --native-ksp-coverage || "${1:-}" = --native-membership-coverage || "${1:-}" = --controlled-transitive-kotlin ]]; then export P0_SELECTIVE_MODE=1; fi
if [[ "${1:-}" = --native-ksp-coverage || "${1:-}" = --native-membership-coverage || "${1:-}" = --controlled-transitive-kotlin ]]; then export P0_KSP_COVERAGE=1; fi
if [[ "${1:-}" = --native-membership-coverage ]]; then export P0_MEMBERSHIP_COVERAGE=1; fi
if [[ "${1:-}" = --controlled-transitive-kotlin ]]; then export P0_CONTROLLED_TRANSITIVE=1; fi
python3 - "$base" <<'PY'
import sys,subprocess
base=sys.argv[1]
allowed={
"android-admin/settings.gradle.kts","android-admin/build.gradle.kts","android-admin/gradle/libs.versions.toml",
"android-admin/gradle/verification-metadata.xml","android-admin/app/build.gradle.kts","android-admin/app/gradle.lockfile",
".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"}
rows=subprocess.check_output(["git","diff","--name-status",base,"HEAD"],text=True).splitlines()
assert rows and all(x.split("\t")[0] in ("A","M") and x.split("\t")[1] in allowed for x in rows),rows
assert len(rows)<=9
print("13C_P0_SCOPE",len(rows),"authorized paths only")
PY
git show "$base:android-admin/app/gradle.lockfile" > "$out/baseline.lock"
git show "$base:android-admin/gradle/verification-metadata.xml" > "$out/baseline-verification.xml"
echo 'c74e97416b8ca1cd6935ada27d4c611ba112695f6709285f32a56c4fe582ccb5  baseline.lock' | (cd "$out";sha256sum -c -)
git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml
scratch="$(mktemp -d "$RUNNER_TEMP/13c-graph.XXXXXX")"
trap 'rm -rf "$scratch"' EXIT
git archive HEAD android-admin | tar -xf - -C "$scratch"
cd "$scratch/android-admin"
export GRADLE_USER_HOME="$scratch/gradle-home"
echo '81a82aaea5abcc8ff68b3dfcb58b3c3c429378efd98e7433460610fecd7ae45f  gradle/wrapper/gradle-wrapper.jar' | sha256sum -c -
grep -Fx 'distributionSha256Sum=20f1b1176237254a6fc204d8434196fa11a4cfb387567519c61556e8710aed78' gradle/wrapper/gradle-wrapper.properties
# Owner-authorized revision20: baseline-only selective lock experiment.
# Keep the previous P0 experiment intact; explicitly select this separate
# diagnostic mode from CI. No native candidate promotion or P0 discovery.
if [[ "${1:-}" = --selective-13b ]]; then
    evidence="$out/selective-13b"
    mkdir -p "$evidence"
    export SELECTIVE_EVIDENCE="$evidence"
    cat > "$scratch/selective-readonly.init.gradle" <<'GROOVY'
import org.gradle.api.artifacts.component.ModuleComponentIdentifier
import org.gradle.api.artifacts.result.ResolvedDependencyResult
import org.gradle.api.artifacts.result.UnresolvedDependencyResult
import groovy.json.JsonOutput
import java.security.MessageDigest

// Read-only observation in a separate no-write Gradle invocation.
// Never attach this task to native lock generation or alter selection rules.
gradle.projectsEvaluated {
    def app=gradle.rootProject.project(':app')
    def config=app.configurations.getByName('debugRuntimeClasspath')
    app.tasks.register('p0SelectiveReadOnlyGraph') {
        doLast {
            def graph=config.incoming.resolutionResult
            def attrs={ a -> a.keySet().collectEntries { k -> [(k.name):String.valueOf(a.getAttribute(k))] } }
            def components=graph.allComponents.findAll { it.id instanceof ModuleComponentIdentifier }.collect { c ->
                [id:c.id.displayName,variants:c.variants.collect { v -> [name:v.displayName,attributes:attrs(v.attributes)] }.sort { it.name },
                 reasons:c.selectionReason.descriptions.collect { it.description }.sort()]
            }.sort { it.id }
            def edges=graph.allDependencies.findAll { it instanceof ResolvedDependencyResult }.collect { e ->
                [from:e.from.id.displayName,requested:e.requested.displayName,selected:e.selected.id.displayName,constraint:e.isConstraint()]
            }.sort { it.from+'|'+it.requested+'|'+it.selected+'|'+it.constraint }
            def failures=graph.allDependencies.findAll { it instanceof UnresolvedDependencyResult }.collect { f ->
                def causes=[];def cause=f.failure
                for(int i=0;cause!=null&&i<12;i++,cause=cause.cause) {
                    causes.add([type:cause.class.name,message:cause.message ?: '(no message)'])
                }
                [from:f.from.id.displayName,requested:f.requested.displayName,causes:causes]
            }
            def target=new File(System.getenv('SELECTIVE_GRAPH'))
            def report=[configuration:config.name,consumerAttributes:attrs(config.attributes),components:components,edges:edges,failures:failures,artifacts:[]]
            target.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
            if(!failures.isEmpty()) throw new GradleException("Strict graph unresolved: "+JsonOutput.toJson(failures))
            report.artifacts=config.incoming.artifactView {
                componentFilter { id -> id instanceof ModuleComponentIdentifier }
                lenient(false)
            }.artifacts.artifacts.collect { a ->
                def sha=MessageDigest.getInstance('SHA-256')
                a.file.withInputStream { stream ->
                    byte[] buf=new byte[65536];int n
                    while((n=stream.read(buf))!=-1) sha.update(buf,0,n)
                }
                [component:a.id.componentIdentifier.displayName,file:a.file.name,sha256:sha.digest().encodeHex().toString()]
            }.sort { it.component+'|'+it.file }
            target.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
            logger.lifecycle("13C_P0_SELECTIVE_GRAPH components="+components.size()+" artifacts="+report.artifacts.size())
        }
    }
}
GROOVY
    cp "$scratch/selective-readonly.init.gradle" "$evidence/readonly.init.gradle.txt"
    # The exact certified lock and verification seed are retained. Every case
    # gets a separate source archive. Replay gets a separate source archive
    # and a separate Gradle user home for a clean-cache check.
    selective_case() {
        local name="$1" mode="$2" input="$3" module="$4" cache="$5"
        local project="$scratch/selective-$name/android-admin" code
        local -a args=(--no-daemon --dependency-verification strict --stacktrace --console=plain --rerun-tasks)
        mkdir -p "$scratch/selective-$name" "$cache"
        git -C "$root" archive "$base" android-admin | tar -xf - -C "$scratch/selective-$name"
        cmp "$out/baseline-verification.xml" "$project/gradle/verification-metadata.xml"
        cmp "$out/baseline.lock" "$project/app/gradle.lockfile"
        cp "$input" "$project/app/gradle.lockfile"
        cp "$input" "$evidence/$name-input.lock"
        case "$mode" in
            selective)
                case "$module" in
                    org.jetbrains.kotlin:kotlin-stdlib|androidx.core:core-ktx|androidx.compose.runtime:runtime-android) ;;
                    *) echo "Unapproved selective coordinate: $module"; return 1 ;;
                esac
                # --update-locks is a native Gradle lock generation operation.
                # It is not a version override or a manual lock modification.
                args+=(--update-locks "$module")
                ;;
            full) args+=(--write-locks) ;;
            replay) ;;
            *) return 1 ;;
        esac
        set +e
        (cd "$project"; GRADLE_USER_HOME="$cache" ./gradlew "${args[@]}" :app:checkDebugAarMetadata :app:processDebugMainManifest) > "$evidence/$name-native.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$evidence/$name-native.exit"
        cp "$project/app/gradle.lockfile" "$evidence/$name.lock"
        cmp "$out/baseline-verification.xml" "$project/gradle/verification-metadata.xml"
        if [[ "$mode" = replay ]]; then cmp "$input" "$evidence/$name.lock"; fi
        echo "13C_P0_SELECTIVE_NATIVE $name $mode module=$module exit=$code"
        if [[ "$code" = 0 ]]; then
            python3 - "$project" "$evidence" "$name" <<'PY'
import pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);out=pathlib.Path(sys.argv[2]);name=sys.argv[3]
files=list((p/"app/build/intermediates/merged_manifest").rglob("AndroidManifest.xml"))
assert len(files)==1,files
data=files[0].read_bytes();(out/(name+"-merged.xml")).write_bytes(data)
app=E.fromstring(data).find("application");ns="{http://schemas.android.com/apk/res/android}"
assert app is not None and app.get(ns+"allowBackup")=="false" and app.get(ns+"usesCleartextTraffic")=="false"
PY
        fi
        # Separate strict no-write observation; never generates the lock.
        set +e
        (cd "$project"; GRADLE_USER_HOME="$cache" SELECTIVE_GRAPH="$evidence/$name-graph.json" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/selective-readonly.init.gradle" :app:p0SelectiveReadOnlyGraph) > "$evidence/$name-graph.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$evidence/$name-graph.exit"
        cmp "$evidence/$name.lock" "$project/app/gradle.lockfile"
        cmp "$out/baseline-verification.xml" "$project/gradle/verification-metadata.xml"
        echo "13C_P0_SELECTIVE_GRAPH_CASE $name exit=$code"
        # Native Gradle report for Kotlin metadata, constraints and variants.
        set +e
        (cd "$project"; GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --console=plain :app:dependencyInsight --configuration debugRuntimeClasspath --dependency org.jetbrains.kotlin:kotlin-stdlib-common --all-variants) > "$evidence/$name-kotlin-insight.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$evidence/$name-kotlin-insight.exit"
        cmp "$evidence/$name.lock" "$project/app/gradle.lockfile"
        cmp "$out/baseline-verification.xml" "$project/gradle/verification-metadata.xml"
    }
    selective_case certified replay "$out/baseline.lock" none "$scratch/selective-generation-cache"
    test "$(cat "$evidence/certified-native.exit")" = 0
    test "$(cat "$evidence/certified-graph.exit")" = 0
    # A full-generation reference confirms whether the original failure is
    # reproduced with this exact runner. It cannot approve any strategy.
    selective_case full-reference full "$out/baseline.lock" none "$scratch/selective-generation-cache"
    if [[ "$(cat "$evidence/full-reference-native.exit")" = 0 ]]; then
        selective_case full-reference-replay replay "$evidence/full-reference.lock" none "$scratch/selective-generation-cache"
    fi
    for item in kotlin-stdlib core-ktx compose-runtime; do
        case "$item" in
            kotlin-stdlib) coordinate=org.jetbrains.kotlin:kotlin-stdlib ;;
            core-ktx) coordinate=androidx.core:core-ktx ;;
            compose-runtime) coordinate=androidx.compose.runtime:runtime-android ;;
        esac
        selective_case "$item-generate" selective "$out/baseline.lock" "$coordinate" "$scratch/selective-generation-cache"
        if [[ "$(cat "$evidence/$item-generate-native.exit")" = 0 ]]; then
            # Refuse to replay changed selected version sets. No new trust.
            if python3 - "$out/baseline.lock" "$evidence/$item-generate.lock" <<'PY'
import pathlib,sys
def coords(path):
    return {l.split("=",1)[0] for l in pathlib.Path(path).read_text().splitlines() if l and not l.startswith(("#","empty="))}
a,b=map(coords,sys.argv[1:])
assert a==b,"Selected coordinate set changed; review without further replay"
PY
            then
                selective_case "$item-replay" replay "$evidence/$item-generate.lock" none "$scratch/selective-generation-cache"
                if [[ "$(cat "$evidence/$item-replay-native.exit")" = 0 && "$(cat "$evidence/$item-replay-graph.exit")" = 0 ]]; then
                    selective_case "$item-clean-replay" replay "$evidence/$item-generate.lock" none "$scratch/selective-clean-$item-cache"
                fi
            else
                echo "13C_P0_SELECTIVE_REPLAY_BLOCKED_COORDINATE_DELTA $item"
            fi
        fi
    done
    python3 - "$out" <<'PY'
import pathlib,sys,hashlib,json,xml.etree.ElementTree as E
out=pathlib.Path(sys.argv[1]);p=out/"selective-13b"
ns={"v":"https://schema.gradle.org/dependency-verification"}
seed={}
for c in E.parse(out/"baseline-verification.xml").findall("v:components/v:component",ns):
    coord=":".join(c.get(k) for k in ("group","name","version"))
    for a in c.findall("v:artifact",ns):
        seed[(coord,a.get("name"))]={h.get("value") for h in a.findall("v:sha256",ns)}
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
def lock(path):
    return {k:sorted(v.split(",")) for k,v in (l.split("=",1) for l in path.read_text().splitlines() if l and not l.startswith("#"))}
baseline=lock(out/"baseline.lock")
control=json.loads((p/"certified-graph.json").read_text())
def projection(g):
    return {c["id"]:c["variants"] for c in g.get("components",[])}
def edges(g):
    ids=set(projection(g))
    return sorted((e["from"],e["requested"],e["selected"],e["constraint"]) for e in g.get("edges",[]) if e["from"] in ids)
def artifacts(g):
    return sorted((a["component"],a["file"],a["sha256"]) for a in g.get("artifacts",[]))
def exitcode(name,phase):
    f=p/(name+"-"+phase+".exit")
    return int(f.read_text()) if f.exists() else None
results={}
for f in sorted(p.glob("*-native.exit")):
    name=f.name.removesuffix("-native.exit")
    current=lock(p/(name+".lock"))
    graphpath=p/(name+"-graph.json")
    g=json.loads(graphpath.read_text()) if graphpath.exists() else {}
    aa=artifacts(g)
    bad=[{"component":c,"file":n,"sha256":h} for c,n,h in aa if h not in seed.get((c,n),set())]
    common="org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21"
    manifest=p/(name+"-merged.xml")
    report={"native_exit":exitcode(name,"native"),"graph_exit":exitcode(name,"graph"),"insight_exit":exitcode(name,"kotlin-insight"),
        "lock_sha256":sha(p/(name+".lock")),"lock_matches_certified":current==baseline,
        "added_lock_rows":sorted(set(current)-set(baseline)),"removed_lock_rows":sorted(set(baseline)-set(current)),
        "changed_configuration_memberships":sorted(k for k in set(current)&set(baseline) if current[k]!=baseline[k]),
        "components":len(projection(g)),"common_metadata_variants":projection(g).get(common,[]),
        "same_components_variants":projection(g)==projection(control),"same_external_edges":edges(g)==edges(control),
        "artifact_count":len(aa),"sha256_matches_certified_inventory":bool(aa) and not bad,
        "checksum_mismatches_or_unlisted":bad,"same_artifact_bytes":aa==artifacts(control),
        "manifest_matches_certified":manifest.exists() and manifest.read_bytes()==(p/"certified-merged.xml").read_bytes(),
        "failures":g.get("failures",[])}
    results[name]=report
def passed(r):
    return r is not None and r["native_exit"]==r["graph_exit"]==r["insight_exit"]==0 and all(r[k] for k in ("lock_matches_certified","same_components_variants","same_external_edges","sha256_matches_certified_inventory","same_artifact_bytes","manifest_matches_certified"))
strategies={}
for item in ("kotlin-stdlib","core-ktx","compose-runtime"):
    phases=[results.get(item+"-"+phase) for phase in ("generate","replay","clean-replay")]
    strategies[item]="REPRODUCIBLE_BASELINE_ONLY" if passed(results.get("certified")) and all(passed(r) for r in phases) else "BLOCKED_OR_INCOMPLETE"
summary={"scope":"13B only; no P0 or lock promotion","certified_lock_sha256":sha(out/"baseline.lock"),"verification_seed_sha256":sha(out/"baseline-verification.xml"),"cases":results,"strategies":strategies}
(p/"summary.json").write_text(json.dumps(summary,indent=2))
print("13C_P0_SELECTIVE_SUMMARY",json.dumps(summary),flush=True)
assert passed(results.get("certified")),"Certified graph/checksum control failed"
assert "REPRODUCIBLE_BASELINE_ONLY" in strategies.values(),"No selective strategy reproduced the certified lock and graph"
PY
    git -C "$root" diff --exit-code
    echo '13C_P0_SELECTIVE_13B_EXPERIMENT_COMPLETE — BASELINE ONLY; NO P0 OR LOCK PROMOTION'
    echo '### Selective native update: 13B-only experiment. Inspect per-case evidence; full P0, manifest review, full lock coverage, licenses and 86 regressions remain pending.' >> "$GITHUB_STEP_SUMMARY"
    exit 0
fi

# Native AGP lock experiment: only compile-free metadata and manifest tasks.
# No custom resolver, KSP processor execution, APK, app execution or lock edits.
native_dir="$out/native-agp"
mkdir -p "$native_dir"
p0_native_case() {
    local name="$1" revision="$2" seed="$3" initial_lock="$4" mode="$5"
    local project="$scratch/native-$name/android-admin" code
    local cache="${6:-$GRADLE_USER_HOME}"
    local -a args=(--no-daemon --dependency-verification strict --stacktrace --console=plain --rerun-tasks)
    mkdir -p "$scratch/native-$name"
    git -C "$root" archive "$revision" android-admin | tar -xf - -C "$scratch/native-$name"
    # Copy only reviewed seed and an existing Gradle-produced lock into the
    # disposable project. Never write to the tracked repository.
    cp "$seed" "$project/gradle/verification-metadata.xml"
    cp "$initial_lock" "$project/app/gradle.lockfile"
    cp "$project/app/gradle.lockfile" "$native_dir/$name-input.lock"
    if [[ "$mode" = generate ]]; then args+=(--write-locks); fi
    if [[ "$mode" = selective ]]; then
        args+=(--update-locks "androidx.room:room-runtime,androidx.room:room-compiler,androidx.room:room-testing,androidx.work:work-runtime,androidx.work:work-testing")
    fi
    args+=(:app:checkDebugAarMetadata :app:processDebugMainManifest)
    set +e
    (cd "$project"; GRADLE_USER_HOME="$cache" ./gradlew "${args[@]}") > "$native_dir/$name.log" 2>&1
    code=$?
    set -e
    printf '%s\n' "$code" > "$native_dir/$name.exit"
    cp "$project/app/gradle.lockfile" "$native_dir/$name.lock"
    cmp "$seed" "$project/gradle/verification-metadata.xml"
    if [[ "$mode" = replay ]]; then
        cmp "$initial_lock" "$native_dir/$name.lock"
    fi
    echo "13C_P0_NATIVE_AGP_CASE $name $mode exit=$code"
    if [[ "$code" != 0 ]]; then
        tail -n 35 "$native_dir/$name.log"
        # Record both independent Gradle outcomes; only defer the native
        # exit decision for these two exact candidate replay cases.
        # Seed/lock integrity checks above still fail closed immediately.
        if [[ "$P0_SELECTIVE_MODE" = 1 && "$mode" = replay && ( "$name" = p0-replay || "$name" = p0-replay-two || "$name" = ksp-replay-one || "$name" = ksp-replay-two || "$name" = controlled-replay-one || "$name" = controlled-replay-two ) ]]; then
            return 0
        fi
        return "$code"
    fi
    python3 - "$project" "$native_dir" "$name" <<'PY'
import pathlib,sys,hashlib,json,xml.etree.ElementTree as E
project=pathlib.Path(sys.argv[1]);out=pathlib.Path(sys.argv[2]);name=sys.argv[3]
files=list((project/"app/build/intermediates/merged_manifest").rglob("AndroidManifest.xml"))
assert len(files)==1,"Expected exact debug merged manifest: "+str(files)
data=files[0].read_bytes()
(out/(name+"-merged.xml")).write_bytes(data)
root=E.fromstring(data);ns="{http://schemas.android.com/apk/res/android}"
app=root.find("application")
assert app is not None
assert app.get(ns+"allowBackup")=="false" and app.get(ns+"usesCleartextTraffic")=="false","Baseline manifest security controls changed"
report={"case":name,"manifest_sha256":hashlib.sha256(data).hexdigest(),"lock_sha256":hashlib.sha256((out/(name+".lock")).read_bytes()).hexdigest(),"scope":"compile-free native AGP tasks only"}
(out/(name+".json")).write_text(json.dumps(report,indent=2))
print("13C_P0_NATIVE_AGP_EVIDENCE",json.dumps(report),flush=True)
PY
}
# First validate the untouched certified 13B lock, then generate using native
# tasks and replay in a separate archived project. Require original lock and
# merged manifest unchanged; any drift is evidence and blocks candidate tests.
p0_native_case b13-certified "$base" "$out/baseline-verification.xml" "$out/baseline.lock" replay
if [[ "$P0_SELECTIVE_MODE" = 0 ]]; then
p0_native_case b13-generate "$base" "$out/baseline-verification.xml" "$out/baseline.lock" generate
p0_native_case b13-replay "$base" "$out/baseline-verification.xml" "$native_dir/b13-generate.lock" replay
python3 - "$native_dir" "$out/baseline.lock" <<'PY'
import pathlib,sys,json,hashlib
p=pathlib.Path(sys.argv[1]);original=pathlib.Path(sys.argv[2]).read_bytes()
def rows(data):
    return {line.split("=",1)[0]:sorted(line.split("=",1)[1].split(",")) for line in data.decode().splitlines() if line and not line.startswith("#")}
a=rows(original);b=rows((p/"b13-generate.lock").read_bytes())
delta={"added":sorted(set(b)-set(a)),"removed":sorted(set(a)-set(b)),"changed_membership":sorted(k for k in set(a)&set(b) if a[k]!=b[k]),"original_sha256":hashlib.sha256(original).hexdigest(),"generated_sha256":hashlib.sha256((p/"b13-generate.lock").read_bytes()).hexdigest()}
(p/"b13-lock-delta.json").write_text(json.dumps(delta,indent=2))
print("13C_P0_NATIVE_13B_LOCK_DELTA",json.dumps(delta),flush=True)
assert a==b,"Native 13B lock differs semantically from certified baseline; review required"
assert (p/"b13-certified-merged.xml").read_bytes()==(p/"b13-generate-merged.xml").read_bytes()==(p/"b13-replay-merged.xml").read_bytes(),"13B merged manifest drift"
print("13C_P0_NATIVE_13B_CONTROL_PASSED",flush=True)
PY
fi

# Before discovery, configure only with the existing strict verification seed:
# KSP plugin graph must be covered. No application tasks executed.
# Independently probe the exact reviewed marker only when bootstrap fails.
# No alternate repository, version, checksum, or verification mode is used.
# Keep every attempt's diagnostic and stop on any integrity failure.
for attempt in 1 2 3; do
    log="$out/strict-plugin-configuration-attempt-$attempt.txt"
    set +e
    ./gradlew --no-daemon --dependency-verification strict --stacktrace help 2>&1 | tee "$log"
    statuses=("${PIPESTATUS[@]}")
    set -e
    test "${statuses[1]}" = 0
    cp "$log" "$out/strict-plugin-configuration.txt"
    if test "${statuses[0]}" = 0; then
        echo "13C_P0_STRICT_PLUGIN_OK attempt=$attempt"
        break
    fi
    # Verification or other failures are never retried as availability errors.
    if grep -Eiq 'dependency verification failed|checksum.*(mismatch|failed)|verification metadata.*(missing|failed)' "$log"; then
        exit 1
    fi
    if ! grep -Fq "could not resolve plugin artifact 'org.jetbrains.kotlin.android:org.jetbrains.kotlin.android.gradle.plugin:2.4.21'" "$log"; then
        exit 1
    fi
    python3 - "$out" "$attempt" <<'PY'
import hashlib,json,pathlib,sys,urllib.request,urllib.error,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);attempt=sys.argv[2]
ns={"v":"https://schema.gradle.org/dependency-verification"}
root=E.parse(p/"baseline-verification.xml")
name="org.jetbrains.kotlin.android.gradle.plugin-2.4.21.pom"
components=[c for c in root.findall("v:components/v:component",ns) if (c.get("group"),c.get("name"),c.get("version"))==("org.jetbrains.kotlin.android","org.jetbrains.kotlin.android.gradle.plugin","2.4.21")]
assert len(components)==1,"Missing reviewed plugin marker"
expected={h.get("value") for a in components[0].findall("v:artifact",ns) if a.get("name")==name for h in a.findall("v:sha256",ns)}
assert expected,"Missing reviewed marker POM checksum"
url="https://repo.maven.apache.org/maven2/org/jetbrains/kotlin/android/org.jetbrains.kotlin.android.gradle.plugin/2.4.21/"+name
record={"url":url,"expected_sha256":sorted(expected)}
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
try:
    with urllib.request.build_opener(NoRedirect()).open(url,timeout=30) as response:
        data=response.read(1024*1024+1)
        assert len(data)<=1024*1024
        record.update(status=response.status,sha256=hashlib.sha256(data).hexdigest())
except (urllib.error.URLError,TimeoutError) as exc:
    record.update(error=str(exc),status=getattr(exc,"code",None))
(p/("plugin-marker-probe-"+attempt+".json")).write_text(json.dumps(record,indent=2))
print("13C_P0_PLUGIN_MARKER_PROBE",json.dumps(record),flush=True)
if "sha256" in record:
    assert record["sha256"] in expected,"Official marker checksum mismatch; stop"
PY
    if test "$attempt" = 3; then
        echo "13C_P0_PLUGIN_REPOSITORY_BLOCKED"
        exit 1
    fi
    sleep "$((attempt * 15))"
done
# Dry-run schedules tasks but did not download app classpath artifacts.
# Register an ephemeral resolver task in this disposable copy. Only external
# Maven components are materialized; no application/KSP compile tasks execute.
cat > "$scratch/p0-resolver.init.gradle" <<'GROOVY'
import org.gradle.api.artifacts.component.ModuleComponentIdentifier
import org.gradle.api.artifacts.result.UnresolvedDependencyResult
import org.gradle.api.artifacts.result.ResolvedDependencyResult
import groovy.json.JsonOutput
import java.security.MessageDigest

gradle.projectsEvaluated {
    def app = gradle.rootProject.project(':app')
    app.tasks.register('p0ResolveExternalGraph') {
        doLast {
            def baseline = new File(System.getenv('P0_OUT'), 'baseline.lock')
            def names = new TreeSet<String>()
            def baselineEmpty = new TreeSet<String>()
            def baselinePopulated = new TreeSet<String>()
            baseline.eachLine { line ->
                if (line && !line.startsWith('#') && line.contains('=')) {
                    def fields = line.split('=', 2)
                    def configs = fields[1].split(',').findAll { it }
                    names.addAll(configs)
                    if (fields[0] == 'empty') baselineEmpty.addAll(configs)
                    else baselinePopulated.addAll(configs)
                }
            }
            assert Collections.disjoint(baselineEmpty, baselinePopulated)
            def evidence = new File(System.getenv('P0_OUT'), 'resolved-external-graph.json')
            // KSP processor and tooling configurations are absent from 13B.
            // Resolve debug variants and shared KSP tool configurations, not
            // unrelated release variants or internal consumable configurations.
            app.configurations.findAll { c ->
                c.canBeResolved && c.name.toLowerCase(Locale.ROOT).contains('ksp') &&
                    !c.name.toLowerCase(Locale.ROOT).contains('release')
            }.each { names.add(it.name) }
            assert names.contains('debugRuntimeClasspath')
            assert names.contains('debugAndroidTestRuntimeClasspath')
            assert names.any { it.toLowerCase(Locale.ROOT).contains('ksp') }
            def kspOnly=System.getenv('P0_GRAPH_SCOPE') == 'KSP_ONLY'
            def membershipOnly=System.getenv('P0_GRAPH_SCOPE') == 'MEMBERSHIP_ONE'
            def controlledSet=System.getenv('P0_GRAPH_SCOPE') == 'CONTROLLED_SET'
            if (controlledSet) {
                def targets=[
                    'debugAndroidTestCompileClasspath','debugAndroidTestRuntimeClasspath',
                    'debugCompileClasspath','debugUnitTestCompileClasspath','debugUnitTestRuntimeClasspath',
                    'kotlinCompilerPluginClasspathDebug','kotlinCompilerPluginClasspathDebugAndroidTest',
                    'kotlinCompilerPluginClasspathDebugUnitTest']
                assert names.containsAll(targets)
                names.retainAll(targets)
            }
            if (membershipOnly) {
                def target=System.getenv('P0_MEMBERSHIP_TARGET')
                def permitted=[
                    'debugAndroidTestCompileClasspath','debugAndroidTestRuntimeClasspath',
                    'debugCompileClasspath','debugRuntimeClasspath',
                    'debugUnitTestCompileClasspath','debugUnitTestRuntimeClasspath',
                    'kotlinCompilerPluginClasspathDebug','kotlinCompilerPluginClasspathDebugAndroidTest',
                    'kotlinCompilerPluginClasspathDebugUnitTest']
                assert permitted.contains(target) && names.contains(target)
                names.retainAll([target])
            }
            if (kspOnly) {
                def exactKsp = new TreeSet<String>([
                    '_agp_internal_javaPreCompileDebugAndroidTest_kspClasspath',
                    '_agp_internal_javaPreCompileDebugUnitTest_kspClasspath',
                    '_agp_internal_javaPreCompileDebug_kspClasspath',
                    'kspDebugAndroidTestKotlinProcessorClasspath',
                    'kspDebugKotlinProcessorClasspath',
                    'kspDebugUnitTestKotlinProcessorClasspath',
                    'kspPluginClasspath','kspPluginClasspathNonEmbeddable'])
                assert names.containsAll(exactKsp)
                names.retainAll(exactKsp)
            }
            def report = [:]
            names.each { name ->
                def c = app.configurations.findByName(name)
                if ((c == null || !c.canBeResolved) && baselineEmpty.contains(name)) {
                    // These entries had zero Maven coordinates in the certified
                    // lock. AGP may create them only during actual build tasks.
                    // Explicitly defer to mandatory strict build, never mark pass.
                    report[name] = [status:'DEFERRED_BASELINE_EMPTY', components:[], edges:[], artifacts:[]]
                    evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
                    logger.lifecycle("13C_P0_DEFERRED_EMPTY " + name + " requires strict build replay")
                    return
                }
                assert c != null && c.canBeResolved : "Missing nonempty baseline or new configuration: " + name
                def resolution = c.incoming.resolutionResult
                def failures = resolution.allDependencies.findAll { it instanceof UnresolvedDependencyResult }
                if (!failures.isEmpty()) {
                    def detail = failures.collect { failure ->
                        def causes = []
                        def cause = failure.failure
                        for (int depth=0; cause != null && depth<12; depth++, cause=cause.cause) {
                            causes.add([type:cause.class.name, message:cause.message ?: '(no message)'])
                        }
                        [requested:failure.requested.displayName, from:failure.from.id.displayName, causes:causes]
                    }
                    // Preserve the successful portion of the failed graph and
                    // requested/selected edge details before failing closed.
                    def partialNodes = resolution.allComponents.findAll { it.id instanceof ModuleComponentIdentifier }.collect { it.id.displayName }.sort()
                    def partialEdges = resolution.allDependencies.findAll { it instanceof ResolvedDependencyResult }.collect { e ->
                        [from:e.from.id.displayName, requested:e.requested.displayName,
                         selected:e.selected.id.displayName, constraint:e.isConstraint()]
                    }.sort { it.from + '|' + it.requested + '|' + it.selected }
                    new File(System.getenv('P0_OUT'), 'resolution-failure.json').text=JsonOutput.prettyPrint(JsonOutput.toJson([configuration:name,failures:detail,partialComponents:partialNodes,partialEdges:partialEdges]))
                    detail.each { entry -> logger.error("13C_P0_RESOLUTION_CAUSE " + JsonOutput.toJson(entry)) }
                    throw new GradleException("Unresolved dependency in " + name, failures.first().failure)
                }
                def external = resolution.allComponents.findAll { it.id instanceof ModuleComponentIdentifier }
                def nodes = external.collect { it.id.displayName }.sort()
                def kotlinMetadata = external.findAll { it.id.displayName == 'org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21' }.collect { component ->
                    [id:component.id.displayName, reasons:component.selectionReason.descriptions.collect { it.description },
                     variants:component.variants.collect { variant -> [name:variant.displayName, attributes:variant.attributes.keySet().collectEntries { key -> [(key.name):String.valueOf(variant.attributes.getAttribute(key))] }] }]
                }
                if (!kotlinMetadata.isEmpty()) logger.lifecycle("13C_P0_KOTLIN_METADATA " + name + " " + JsonOutput.toJson(kotlinMetadata))
                def edges = resolution.allDependencies.findAll { it instanceof ResolvedDependencyResult && it.selected.id instanceof ModuleComponentIdentifier }.collect {
                    [from:it.from.id.displayName, to:it.selected.id.displayName]
                }.unique().sort { it.from + '|' + it.to }
                // Filter project components to avoid triggering Android project
                // artifact builds while fetching external library artifacts.
                def view = c.incoming.artifactView {
                    componentFilter { id -> id instanceof ModuleComponentIdentifier }
                    lenient(false)
                }
                def artifacts = view.artifacts.artifacts.collect { a ->
                    def sha=MessageDigest.getInstance('SHA-256')
                    a.file.withInputStream { stream ->
                        byte[] buf=new byte[65536]; int n
                        while((n=stream.read(buf))!=-1) sha.update(buf,0,n)
                    }
                    [component:a.id.componentIdentifier.displayName, file:a.file.name, sha256:sha.digest().encodeHex().toString()]
                }.sort { it.component + '|' + it.file }
                def attrs={ a -> a.keySet().collectEntries { k -> [(k.name):String.valueOf(a.getAttribute(k))] } }
                def variants=external.collect { component -> [id:component.id.displayName,variants:component.variants.collect { variant -> [name:variant.displayName,attributes:attrs(variant.attributes)] }.sort { it.name }] }.sort { it.id }
                def requestedEdges=resolution.allDependencies.findAll { it instanceof ResolvedDependencyResult }.collect { e -> [from:e.from.id.displayName,requested:e.requested.displayName,selected:e.selected.id.displayName,constraint:e.isConstraint()] }.sort { it.from+'|'+it.requested+'|'+it.selected+'|'+it.constraint }
                report[name] = [status:'RESOLVED', components:nodes, edges:edges, artifacts:artifacts, variants:variants, requestedEdges:requestedEdges, consumerAttributes:attrs(c.attributes)]
                evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
                logger.lifecycle("13C_P0_RESOLVED " + name + " components=" + nodes.size() + " artifacts=" + artifacts.size())
            }
            if (kspOnly || membershipOnly || controlledSet) {
                assert report.keySet()==names
                assert report.values().every { it.status=='RESOLVED' }
                evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
                return
            }
            def runtime=report['debugRuntimeClasspath'].components
            assert runtime.contains('androidx.work:work-runtime:2.12.0') : 'WorkManager runtime not selected'
            assert runtime.contains('androidx.room:room-runtime:2.8.4') : 'Room runtime not selected'
            assert runtime.contains('androidx.concurrent:concurrent-futures-ktx:1.2.0') : 'Previously certified concurrent-futures-ktx not retained'
            if (System.getenv('P0_SELECTIVE_MODE') != '1') ['debugRuntimeClasspath','debugUnitTestRuntimeClasspath'].each { name ->
                assert report[name].components.contains('org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21') : 'Kotlin common metadata missing from ' + name
                assert report[name].edges.any { edge -> edge.from == 'androidx.compose.runtime:runtime-android:1.9.4' && edge.to == 'org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21' } : 'Expected Compose common metadata edge missing in ' + name
            }
            assert report.values().every { item -> !item.components.contains('androidx.concurrent:concurrent-futures-ktx:1.1.0') } : 'Unexpected KTX downgrade'
            assert report.keySet()==names
            evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
        }
    }
}
GROOVY
# Candidate discovery is explicitly non-certifying. Gradle writes only into
# scratch; every newly discovered hash is independently checked below.
set +e
./gradlew --no-daemon --init-script "$scratch/p0-resolver.init.gradle" \
 --write-verification-metadata sha256 --write-locks :app:p0ResolveExternalGraph \
 2>&1 | tee "$out/discovery.txt"
discovery_status=("${PIPESTATUS[@]}")
rc="${discovery_status[0]}"
set -e
test "${discovery_status[1]}" = 0 || { echo "13C_P0_DISCOVERY_LOG_FAILED"; exit 1; }
cp gradle/verification-metadata.xml "$out/candidate-verification.xml"
cp app/gradle.lockfile "$out/discovery-combined.lock"
test "$rc" = 0 || { echo '13C_P0_DISCOVERY_FAILED'; exit "$rc"; }
test -s "$out/resolved-external-graph.json"
cp "$out/resolved-external-graph.json" "$out/discovered-external-graph.json"
# Verify added hashes independently against official distribution repositories.
# No application bytecode or candidate APK is executed in discovery.
python3 - "$out" <<'PY'
import hashlib,json,pathlib,re,sys,urllib.request,urllib.error,urllib.parse,xml.etree.ElementTree as E,zipfile,io,time
p=pathlib.Path(sys.argv[1])
ns={"v":"https://schema.gradle.org/dependency-verification"}
tag="{"+ns["v"]+"}"
def inventory(file):
    root=E.parse(file)
    cfg=root.find("v:configuration",ns)
    assert cfg is not None and cfg.findtext("v:verify-metadata",namespaces=ns)=="true"
    assert not cfg.findall("v:trusted-artifacts/*",ns),"Unexpected blanket trust"
    result={}
    for c in root.findall("v:components/v:component",ns):
        coord=tuple(c.get(k) for k in ("group","name","version"))
        assert all(x and re.fullmatch(r"[A-Za-z0-9_.+-]+",x) for x in coord)
        for a in c.findall("v:artifact",ns):
            name=a.get("name")
            assert name and re.fullmatch(r"[A-Za-z0-9_.+-]+",name)
            hashes={v.get("value") for v in a.findall("v:sha256",ns)}
            assert hashes and all(re.fullmatch("[0-9a-f]{64}",h) for h in hashes)
            key=coord+(name,)
            assert key not in result
            result[key]=hashes
    return result
old=inventory(p/"baseline-verification.xml");new=inventory(p/"candidate-verification.xml")
assert all(new.get(k)==v for k,v in old.items()),"Existing verification hashes changed or removed"
delta=sorted(set(new)-set(old))
assert delta,"No new verified artifacts discovered; WorkManager graph missing"
assert all(len(new[k])==1 for k in delta),"Ambiguous new checksums"
assert any(k[:3]==("androidx.work","work-runtime","2.12.0") for k in delta),"WorkManager runtime absent"
hosts={"dl.google.com","dl.googleusercontent.com","maven.google.com","repo.maven.apache.org","plugins.gradle.org","plugins-artifacts.gradle.org"}
class ApprovedRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,req,fp,code,msg,headers,newurl):
        dest=urllib.parse.urlsplit(newurl)
        if dest.scheme!="https" or dest.hostname not in hosts or dest.username or dest.password:
            raise ValueError("Unapproved repository redirect")
        return super().redirect_request(req,fp,code,msg,headers,newurl)
opener=urllib.request.build_opener(ApprovedRedirect())
repos=["https://dl.google.com/dl/android/maven2/","https://repo.maven.apache.org/maven2/","https://plugins.gradle.org/m2/"]
def fetch(relative):
    for repo in repos:
        try:
            with opener.open(repo+relative,timeout=60) as res:
                assert urllib.parse.urlsplit(res.url).hostname in hosts
                data=res.read(128*1024*1024+1)
                assert len(data)<=128*1024*1024
                return data,res.url
        except urllib.error.HTTPError as e:
            if e.code not in (404,403): raise
    raise RuntimeError("Artifact unavailable from approved repositories: "+relative)
checks=[];manifests=[]
for g,n,v,name in delta:
    relative=g.replace(".","/")+"/"+n+"/"+v+"/"+name
    data,url=fetch(relative)
    actual=hashlib.sha256(data).hexdigest()
    assert actual in new[(g,n,v,name)],"Independent SHA256 mismatch: "+relative
    checks.append({"coordinate":g+":"+n+":"+v,"artifact":name,"sha256":actual,"official_repository_url":url,"method":"independent HTTPS retrieval, not publisher signature"})
    print("13C_P0_CHECKSUM",g+":"+n+":"+v,name,actual,flush=True)
    if name.endswith(".aar"):
        with zipfile.ZipFile(io.BytesIO(data)) as z:
            aar={}
            for entry in ("AndroidManifest.xml","META-INF/com/android/build/gradle/aar-metadata.properties"):
                if entry in z.namelist():
                    aar[entry]=z.read(entry).decode("utf-8")
            manifests.append({"coordinate":g+":"+n+":"+v,"artifact":name,"metadata":aar})
(p/"new-artifact-checks.json").write_text(json.dumps(checks,indent=2))
(p/"aar-manifest-candidates.json").write_text(json.dumps(manifests,indent=2))
print("13C_P0_NEW_ARTIFACTS",len(delta))
# The candidate inventory is conservative: includes seed-only/build tooling.
oldcoords={k[:3] for k in old};coords=sorted({k[:3] for k in new})
graph=json.loads((p/"discovered-external-graph.json").read_text())
selected={tuple(c.split(":")) for item in graph.values() for c in item["components"]}
assert selected<=set(coords),"Resolved external coordinate absent from verification inventory"
base_locked={tuple(l.split("=",1)[0].split(":")) for l in (p/"baseline.lock").read_text().splitlines() if l and not l.startswith(("#","empty="))}
new_selected=selected-base_locked
components=[]
for g,n,v in coords:
    entry={"type":"library","group":g,"name":n,"version":v,"purl":"pkg:maven/"+g+"/"+n+"@"+v,
           "properties":[{"name":"synmeron:inventory","value":"retained-verification-seed" if (g,n,v) in oldcoords else "new-candidate"}]}
    entry["bom-ref"]=entry["purl"]
    if (g,n,v) in new_selected or (g,n,v) not in oldcoords:
        try:
            pom,url=fetch(g.replace(".","/")+"/"+n+"/"+v+"/"+n+"-"+v+".pom")
            root=E.fromstring(pom)
            names=[x.text for x in root.findall("./{*}licenses/{*}license/{*}name") if x.text]
            entry["licenses"]=[{"license":{"name":x}} for x in names]
            if not names:entry["properties"].append({"name":"synmeron:license-review","value":"NOASSERTION (inheritance/manual review)"})
        except RuntimeError:
            entry["properties"].append({"name":"synmeron:license-review","value":"NOASSERTION (POM not retrieved)"})
    components.append(entry)
# Report the actually resolved named external graph separately from the
# conservative verification inventory (which includes build tools and unused seed).
(p/"candidate-inventory.cdx.json").write_text(json.dumps({"bomFormat":"CycloneDX","specVersion":"1.5","version":1,"components":components},indent=2))
def ref(c):
    g,n,v=c.split(":")
    return "pkg:maven/"+g+"/"+n+"@"+v
selected_strings={":".join(c) for c in selected}
edges={c:set() for c in selected_strings}
for item in graph.values():
    for edge in item["edges"]:
        if edge["from"] in selected_strings and edge["to"] in selected_strings:
            edges[edge["from"]].add(ref(edge["to"]))
sbom={"bomFormat":"CycloneDX","specVersion":"1.5","version":1,
      "components":[entry for entry in components if (entry["group"],entry["name"],entry["version"]) in selected],
      "dependencies":[{"ref":ref(c),"dependsOn":sorted(edges[c])} for c in sorted(edges)]}
(p/"resolved-named-graph.cdx.json").write_text(json.dumps(sbom,indent=2))
(p/"new-selected-license-review.json").write_text(json.dumps([entry for entry in components if (entry["group"],entry["name"],entry["version"]) in new_selected],indent=2))
print("13C_P0_SELECTED_COORDINATES",len(selected),"newly selected",len(new_selected),flush=True)
findings=[]
for offset in range(0,len(coords),50):
    batch=coords[offset:offset+50]
    payload={"queries":[{"package":{"ecosystem":"Maven","name":g+":"+n},"version":v} for g,n,v in batch]}
    req=urllib.request.Request("https://api.osv.dev/v1/querybatch",data=json.dumps(payload).encode(),headers={"Content-Type":"application/json"})
    for attempt in range(3):
        try:
            with urllib.request.urlopen(req,timeout=45) as res: result=json.load(res)["results"]
            assert len(result)==len(batch)
            break
        except Exception:
            if attempt==2:raise
            time.sleep(2**attempt)
    for coord,entry in zip(batch,result):
        for vuln in entry.get("vulns",[]):findings.append({"coordinate":":".join(coord),"advisory":vuln["id"]})
(p/"candidate-osv.json").write_text(json.dumps({"coordinates":len(coords),"findings":findings},indent=2))
print("13C_P0_OSV",len(coords),"coordinates",len(findings),"findings")
assert not findings,"Candidate advisory findings: stop for owner review"
PY
# Diagnostic matrix: independent from the native generation authority.
p0_isolate_lock_conflict() {
    local lab="$scratch/isolated-lock-lab" evidence="$out/isolated-lock-lab"
    mkdir -p "$lab" "$evidence"
    cat > "$lab/probe.init.gradle" <<'GROOVY'
import org.gradle.api.artifacts.component.ModuleComponentIdentifier
import org.gradle.api.artifacts.result.ResolvedDependencyResult
import org.gradle.api.artifacts.result.UnresolvedDependencyResult
import org.gradle.api.artifacts.dsl.LockMode
import groovy.json.JsonOutput
gradle.projectsEvaluated {
    def app = gradle.rootProject.project(':app')
    def target = System.getenv('P0_ISOLATE_TARGET')
    def original = app.configurations.getByName('debugRuntimeClasspath')
    // Cases are prepared as archived 13B trees with one audited overlay
    // at a time, or the full P0 candidate. Resolve the identical real
    // Android configuration, never a synthetic consumer.
    assert target in ['b13Certified','b13Regenerated','b13Metadata','b13Ksp','b13KspMetadata','b13KspCompilerMetadata','p0Full']
    def config = original
    app.dependencyLocking.lockMode.set(LockMode.STRICT)
    config.resolutionStrategy.activateDependencyLocking()
    app.tasks.register('p0IsolatedLockProbe') {
        doLast {
            def graph=config.incoming.resolutionResult
            def components=graph.allComponents.findAll { it.id instanceof ModuleComponentIdentifier }.collect { component ->
                [id:component.id.displayName,variants:component.variants.collect { it.displayName }.sort(),
                 reasons:component.selectionReason.descriptions.collect { it.description }.sort()]
            }.sort { it.id }
            def edges=graph.allDependencies.findAll { it instanceof ResolvedDependencyResult }.collect { e ->
                [from:e.from.id.displayName,requested:e.requested.displayName,selected:e.selected.id.displayName,constraint:e.isConstraint()]
            }.sort { it.from+'|'+it.requested+'|'+it.selected }
            def failures=graph.allDependencies.findAll { it instanceof UnresolvedDependencyResult }.collect { f ->
                def causes=[]
                def cause=f.failure
                for (int i=0;cause!=null&&i<12;i++,cause=cause.cause) {
                    causes.add([type:cause.class.name,message:cause.message ?: '(no message)'])
                }
                [from:f.from.id.displayName,requested:f.requested.displayName,causes:causes]
            }
            def evidence=new File(System.getenv('P0_ISOLATE_REPORT'))
            def report=[target:target,kspApplied:app.plugins.hasPlugin('com.google.devtools.ksp'),rootRequests:config.allDependencies.collect { [group:it.group,name:it.name,version:it.version] },
                attributes:config.attributes.keySet().collectEntries { key -> [(key.name):String.valueOf(config.attributes.getAttribute(key))] },
                components:components,edges:edges,failures:failures,artifacts:[]]
            evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
            if (!failures.isEmpty()) throw new GradleException("P0 isolated resolution failed: "+JsonOutput.toJson(failures))
            report.artifacts=config.incoming.artifactView {
                componentFilter { id -> id instanceof ModuleComponentIdentifier }
                lenient(false)
            }.artifacts.artifacts.collect { a -> [component:a.id.componentIdentifier.displayName,file:a.file.name] }.sort { it.component+'|'+it.file }
            evidence.text=JsonOutput.prettyPrint(JsonOutput.toJson(report))
            logger.lifecycle("13C_P0_ISOLATED_OK "+target+" components="+components.size()+" artifacts="+report.artifacts.size())
        }
    }
}
GROOVY
    cp "$lab/probe.init.gradle" "$evidence/probe.init.gradle.txt"
    # Every fixture starts from the immutable certified 13B archive except
    # the full P0 reference. Compare original locked replay and regenerated
    # replay separately. Keep certified verification metadata in all 13B
    # fixtures, including KSP/metadata overlays; no new trust is added.
    local target phase case_dir code log seed
    local -a phases args
    for target in b13Certified b13Regenerated b13Metadata b13Ksp b13KspMetadata b13KspCompilerMetadata p0Full; do
        case_dir="$lab/$target"
        mkdir -p "$case_dir"
        if [[ "$target" = p0Full ]]; then
            git -C "$root" archive HEAD android-admin | tar -xf - -C "$case_dir"
            seed="$out/candidate-verification.xml"
            cp "$out/discovery-combined.lock" "$case_dir/android-admin/app/gradle.lockfile"
            cp "$seed" "$case_dir/android-admin/gradle/verification-metadata.xml"
            phases=(replay)
        else
            git -C "$root" archive "$base" android-admin | tar -xf - -C "$case_dir"
            seed="$out/baseline-verification.xml"
            cmp "$seed" "$case_dir/android-admin/gradle/verification-metadata.xml"
            cmp "$out/baseline.lock" "$case_dir/android-admin/app/gradle.lockfile"
            phases=(generate replay)
            if [[ "$target" = b13Certified ]]; then phases=(replay agp); fi
            # Isolate only the P0 Kotlin common metadata rule. Do not copy
            # the unrelated KTX alignment or weaken 13B security rules.
            if python3 - "$case_dir/android-admin" "$target" "$root" > "$evidence/$target-prepare.log" 2>&1 <<'PY'
import pathlib,sys,subprocess,json
p=pathlib.Path(sys.argv[1]);target=sys.argv[2];root=sys.argv[3]
def current(name):
    return subprocess.check_output(["git","-C",root,"show","HEAD:android-admin/"+name],text=True)
def replace_once(text,old,new):
    assert text.count(old)==1,old
    return text.replace(old,new,1)
changes=[]
if target in ("b13Metadata","b13KspMetadata","b13KspCompilerMetadata"):
    path=p/"settings.gradle.kts"
    text=path.read_text()
    candidate=current("settings.gradle.kts")
    start=candidate.index("        // 13C-P0: normalize only")
    end=candidate.index("        context.details.allVariants {",start)
    rule=candidate[start:end]
    assert 'composeRuntime' in rule and '"org.jetbrains.kotlin:kotlin-stdlib-common:2.0.21"' in rule and '"2.4.21"' in rule, "Exact Kotlin metadata overlay not found"
    text=replace_once(text,"        context.details.allVariants {",rule+"        context.details.allVariants {")
    assert text.count("val patched = patchedVersions[key]")==2
    text=text.replace("val patched = patchedVersions[key]","val patched = reviewedVersion(key)")
    path.write_text(text);changes.append("settings.gradle.kts: exact P0 Compose/Kotlin rule only")
if target in ("b13Ksp","b13KspMetadata","b13KspCompilerMetadata"):
    for name in ("build.gradle.kts","gradle/libs.versions.toml"):
        # Use only the KSP alias in the root and KSP catalog entries, except
        # the compiler case also needs the existing approved Room aliases.
        path=p/name;text=path.read_text();candidate=current(name)
        old=text.splitlines();new=candidate.splitlines()
        if name=="build.gradle.kts":
            assert "    alias(libs.plugins.ksp) apply false" in new
            text=replace_once(text,"    alias(libs.plugins.kotlin.compose) apply false","    alias(libs.plugins.kotlin.compose) apply false\n    alias(libs.plugins.ksp) apply false")
        else:
            # Reuse exact existing catalog lines in their original sections.
            lines=[line for line in new if line not in old and (line.startswith("ksp = ") or (target=="b13KspCompilerMetadata" and (line.startswith("room = ") or line.startswith("room-compiler = "))))]
            assert len(lines)==(4 if target=="b13KspCompilerMetadata" else 2),lines
            section=None;out=[]
            for line in new:
                if line.startswith("["):section=line
                if line in lines:
                    assert section in ("[versions]","[libraries]","[plugins]")
                    text=replace_once(text,section+"\n",section+"\n"+line+"\n")
            assert all(line in text.splitlines() for line in lines)
        path.write_text(text);changes.append(name+": exact existing approved aliases")
    path=p/"app/build.gradle.kts";text=path.read_text()
    text=replace_once(text,"    alias(libs.plugins.kotlin.compose)\n","    alias(libs.plugins.kotlin.compose)\n    alias(libs.plugins.ksp)\n")
    if target=="b13KspCompilerMetadata":
        text=replace_once(text,"dependencies {\n","dependencies {\n    ksp(libs.room.compiler)\n")
    path.write_text(text);changes.append("app/build.gradle.kts: KSP plugin"+(" and compiler declaration" if target=="b13KspCompilerMetadata" else " only"))
(p.parent/"fixture-overlays.json").write_text(json.dumps({"target":target,"base":"6e8dd367fe6dd1d784b043ac9ebb1e56ecf1e31d","changes":changes},indent=2))
PY
            then
                printf '0\n' > "$evidence/$target-prepare.exit"
                cp "$case_dir/fixture-overlays.json" "$evidence/$target-overlays.json"
            else
                code=$?
                printf '%s\n' "$code" > "$evidence/$target-prepare.exit"
                echo "13C_P0_BASE_COMPARISON_PREPARE_BLOCKED $target exit=$code"
                continue
            fi
        fi
        for phase in "${phases[@]}"; do
            log="$evidence/$target-$phase.log"
            args=(--no-daemon --dependency-verification strict --stacktrace)
            if [[ "$phase" = agp ]]; then
                # Native AGP control on untouched certified lock. No KSP
                # execution, Kotlin compile, installation or app runtime.
                args+=(:app:checkDebugAarMetadata :app:processDebugMainManifest)
            else
                args+=(--init-script "$lab/probe.init.gradle")
                if [[ "$phase" = generate ]]; then args+=(--write-locks); fi
                args+=(:app:p0IsolatedLockProbe)
            fi
            set +e
            (cd "$case_dir/android-admin"; P0_ISOLATE_TARGET="$target" P0_ISOLATE_REPORT="$evidence/$target-$phase.json" ./gradlew "${args[@]}") > "$log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$evidence/$target-$phase.exit"
            cp "$case_dir/android-admin/app/gradle.lockfile" "$evidence/$target-$phase.lock"
            cmp "$seed" "$case_dir/android-admin/gradle/verification-metadata.xml"
            if [[ "$target" = b13Certified ]]; then cmp "$out/baseline.lock" "$case_dir/android-admin/app/gradle.lockfile"; fi
            if [[ "$target" = p0Full ]]; then cmp "$out/discovery-combined.lock" "$case_dir/android-admin/app/gradle.lockfile"; fi
            echo "13C_P0_BASE_COMPARISON $target $phase exit=$code"
            if [[ "$phase" = generate && "$code" != 0 ]]; then break; fi
        done
    done
    python3 - "$evidence" <<'PY'
import pathlib,sys,json,hashlib
p=pathlib.Path(sys.argv[1])
results={}
common="org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21"
for target in ("b13Certified","b13Regenerated","b13Metadata","b13Ksp","b13KspMetadata","b13KspCompilerMetadata","p0Full"):
    entry={}
    prep=p/(target+"-prepare.exit")
    if prep.exists():
        entry["prepare_exit"]=int(prep.read_text())
    for phase in ("generate","replay","agp"):
        stem=f"{target}-{phase}"
        status=p/(stem+".exit")
        if not status.exists():continue
        code=int(status.read_text()); source=p/(stem+".json")
        report=json.loads(source.read_text()) if source.exists() else {}
        lock=(p/(stem+".lock")).read_bytes()
        failure=report.get("failures",[])
        log=(p/(stem+".log")).read_text(errors="replace")
        entry[phase]={"exit":code,"lock_sha256":hashlib.sha256(lock).hexdigest(),"components":len(report.get("components",[])),"ksp_applied":report.get("kspApplied"),"graph_report_available":bool(report),"common_selected":any(c["id"]==common for c in report.get("components",[])),"failures":failure,"artifact_verification_blocked":"Dependency verification failed" in log,"common_lock_out_of_date":any(f["requested"]==common and any("LockOutOfDateException" in c["type"] for c in f["causes"]) for f in failure)}
    if "generate" in entry and "replay" in entry:
        entry["unchanged_lock"]=entry["generate"]["lock_sha256"]==entry["replay"]["lock_sha256"]
        assert entry["unchanged_lock"],"Strict replay mutated isolated lock"
    results[target]=entry
(p/"summary.json").write_text(json.dumps(results,indent=2))
print("13C_P0_BASE_COMPARISON_SUMMARY",json.dumps(results),flush=True)
PY
}
# The combined lock is historical/discovery evidence only. The candidate
# authority for this limited experiment is native AGP --write-locks under
# independently checked verification metadata, starting with certified lock.
# No application compile or install is permitted before manifest review.
cp "$out/baseline.lock" app/gradle.lockfile
cmp "$out/candidate-verification.xml" gradle/verification-metadata.xml
if [[ "$P0_SELECTIVE_MODE" = 1 ]]; then
    # Only exact approved direct modules are update targets. No broad glob,
    # manual lock rewrite, version override or candidate promotion.
    p0_native_case p0-generate "$GITHUB_SHA" "$out/candidate-verification.xml" "$out/baseline.lock" selective "$scratch/p0-generation-cache"
    python3 - "$out" <<'PY'
import pathlib,sys,json,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);ns={"v":"https://schema.gradle.org/dependency-verification"}
def rows(path):
    return {k:set(v.split(",")) for k,v in (l.split("=",1) for l in path.read_text().splitlines() if l and not l.startswith(("#","empty=")))}
old=rows(p/"baseline.lock");new=rows(p/"native-agp/p0-generate.lock")
seed={":".join(c.get(k) for k in ("group","name","version")) for c in E.parse(p/"candidate-verification.xml").findall("v:components/v:component",ns)}
discovery=json.loads((p/"discovered-external-graph.json").read_text())
discovered={c for g in discovery.values() for c in g["components"]}
removed={k:sorted(v-new.get(k,set())) for k,v in old.items() if v-new.get(k,set())}
added={k:sorted(v-old.get(k,set())) for k,v in new.items() if v-old.get(k,set())}
unknown=sorted(set(new)-seed)
unexplained=sorted(k for k in added if k not in discovered)
# Owner authorization SentinelX rev24: exactly one reviewed transitive
# membership substitution; all other baseline memberships remain mandatory.
runtime="debugRuntimeClasspath"
prior="androidx.concurrent:concurrent-futures:1.1.0"
upgrade="androidx.concurrent:concurrent-futures:1.2.0"
expected_removed={prior:[runtime]}
# Pin the exact additions previously observed in artifact 16452241949,
# not a module wildcard or general permission to change the graph.
expected_added={k:[runtime] for k in (
    "androidx.concurrent:concurrent-futures-ktx:1.2.0",
    upgrade,
    "androidx.lifecycle:lifecycle-livedata-core-ktx:2.9.4",
    "androidx.lifecycle:lifecycle-livedata:2.9.4",
    "androidx.lifecycle:lifecycle-service:2.9.4",
    "androidx.room:room-common-jvm:2.8.4",
    "androidx.room:room-common:2.8.4",
    "androidx.room:room-runtime-android:2.8.4",
    "androidx.room:room-runtime:2.8.4",
    "androidx.sqlite:sqlite-android:2.6.2",
    "androidx.sqlite:sqlite-framework-android:2.6.2",
    "androidx.sqlite:sqlite-framework:2.6.2",
    "androidx.sqlite:sqlite:2.6.2",
    "androidx.tracing:tracing-ktx:1.2.0",
    "androidx.work:work-runtime:2.12.0",
)}
def empty(path):
    return sorted(l.split("=",1)[1] for l in path.read_text().splitlines() if l.startswith("empty="))
expected_edges={
    ("androidx.work:work-runtime:2.12.0","androidx.concurrent:concurrent-futures-ktx:1.2.0"),
    ("androidx.concurrent:concurrent-futures-ktx:1.2.0",upgrade),
}
runtime_discovery=discovery.get(runtime,{})
observed_edges={(e["from"],e["to"]) for e in runtime_discovery.get("edges",[])}
empty_preserved=empty(p/"baseline.lock")==empty(p/"native-agp/p0-generate.lock")
chain_present=expected_edges<=observed_edges
report={"removed_memberships":removed,"added_memberships":added,"unverified":unknown,"outside_discovered_graph":unexplained,
        "authorization":"SentinelX rev24 exact debugRuntimeClasspath upgrade",
        "expected_removed_memberships":expected_removed,"expected_added_memberships":expected_added,
        "empty_configurations_preserved":empty_preserved,"reviewed_discovery_chain_present":chain_present}
(p/"selective-lock-scope.json").write_text(json.dumps(report,indent=2))
print("13C_P0_SELECTIVE_LOCK_SCOPE",json.dumps(report),flush=True)
assert removed==expected_removed,"Unapproved baseline membership removal or reviewed substitution absent"
assert added==expected_added,"Unexpected or missing previously reviewed runtime addition"
assert old[prior]=={runtime,"debugAndroidTestCompileClasspath","debugAndroidTestRuntimeClasspath","debugUnitTestRuntimeClasspath"},"Certified prior memberships differ"
assert new[prior]==old[prior]-{runtime},"Prior version changed outside authorized configuration"
assert new[upgrade]==old.get(upgrade,set())|{runtime},"Upgrade version changed outside authorized configuration"
assert empty_preserved,"Baseline empty configurations changed"
assert chain_present and prior not in runtime_discovery.get("components",[]),"Reviewed discovery chain absent or old runtime version selected"
assert not unknown and not unexplained,"Unverified or unexplained dependency addition"
for k,configs in added.items():
    assert all(k in discovery.get(c,{}).get("components",[]) for c in configs),"Addition outside named discovered configuration: "+k
print("13C_P0_AUTHORIZED_TRANSITIVE_UPGRADE_PASS",prior,upgrade,runtime,flush=True)
PY
    test ! -e "$scratch/p0-clean-replay-one"
    test ! -e "$scratch/p0-clean-replay-two"
    p0_native_case p0-replay "$GITHUB_SHA" "$out/candidate-verification.xml" "$native_dir/p0-generate.lock" replay "$scratch/p0-clean-replay-one"
    test ! -e "$scratch/p0-clean-replay-two"
    p0_native_case p0-replay-two "$GITHUB_SHA" "$out/candidate-verification.xml" "$native_dir/p0-generate.lock" replay "$scratch/p0-clean-replay-two"
    test "$(cat "$native_dir/p0-replay.exit")" = 0
    test "$(cat "$native_dir/p0-replay-two.exit")" = 0
    cmp "$native_dir/p0-generate.lock" "$native_dir/p0-replay-two.lock"
    cmp "$native_dir/p0-generate-merged.xml" "$native_dir/p0-replay-two-merged.xml"
else
    p0_native_case p0-generate "$GITHUB_SHA" "$out/candidate-verification.xml" "$out/baseline.lock" generate
    p0_native_case p0-replay "$GITHUB_SHA" "$out/candidate-verification.xml" "$native_dir/p0-generate.lock" replay
fi
# Evidence only; never promote this partial native lock into tracked files.
cp "$native_dir/p0-generate.lock" "$out/native-candidate.lock"
cmp "$native_dir/p0-generate.lock" "$native_dir/p0-replay.lock"
cmp "$native_dir/p0-generate-merged.xml" "$native_dir/p0-replay-merged.xml"
python3 - "$out" <<'PY'
import pathlib,sys,json,hashlib,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);ns={"v":"https://schema.gradle.org/dependency-verification"}
seed={(c.get("group"),c.get("name"),c.get("version")) for c in E.parse(p/"candidate-verification.xml").findall("v:components/v:component",ns)}
def rows(f):
    return {l.split("=",1)[0]:set(l.split("=",1)[1].split(",")) for l in f.read_text().splitlines() if l and not l.startswith(("#","empty="))}
old=rows(p/"baseline.lock");new=rows(p/"native-candidate.lock")
discovery=rows(p/"discovery-combined.lock")
def memberships(data):
    result={}
    for coordinate,configs in data.items():
        for c in configs:result.setdefault(c,set()).add(coordinate)
    return result
old_by=memberships(old);new_by=memberships(new)
delta={"added":sorted(set(new)-set(old)),"removed":sorted(set(old)-set(new)),
       "changed_membership":sorted(k for k in set(old)&set(new) if old[k]!=new[k]),
       "configuration_deltas":{k:{"added":sorted(new_by.get(k,set())-old_by.get(k,set())),"removed":sorted(old_by.get(k,set())-new_by.get(k,set()))} for k in sorted(set(old_by)|set(new_by)) if old_by.get(k,set())!=new_by.get(k,set())},
       "native_vs_discovery_only_coordinates":sorted(set(discovery)-set(new)),
       "native_candidate_sha256":hashlib.sha256((p/"native-candidate.lock").read_bytes()).hexdigest(),
       "status":"PARTIAL_NATIVE_LOCK_NOT_PROMOTED"}
(p/"native-lock-delta.json").write_text(json.dumps(delta,indent=2))
print("13C_P0_NATIVE_LOCK_DELTA",json.dumps(delta),flush=True)
assert new and all(tuple(c.split(":")) in seed for c in new),"Native lock contains unreviewed coordinate"
runtime=new_by.get("debugRuntimeClasspath",set())
assert {"androidx.work:work-runtime:2.12.0","androidx.room:room-runtime:2.8.4","androidx.concurrent:concurrent-futures-ktx:1.2.0"}<=runtime,"Native tasks did not lock all required runtime coordinates"
assert not any(c=="androidx.concurrent:concurrent-futures-ktx:1.1.0" for c in new),"Unexpected KTX downgrade"
# Keep original configurations that native tasks did not refresh; don't
# equate the synthetic discovery inventory with the actual native lock.
assert set(old_by)<=set(new_by),"Previously locked populated configuration lost"
print("13C_P0_NATIVE_RUNTIME_COORDINATES",len(runtime),flush=True)
# Compare actual certified merged manifest with actual candidate merged
# manifest, not an inferred permission baseline.
android="{http://schemas.android.com/apk/res/android}"
def manifest(path):
    root=E.parse(path).getroot();app=root.find("application");assert app is not None
    permissions=sorted({e.get(android+"name") for e in root if e.tag.startswith("uses-permission") and e.get(android+"name")})
    components=[]
    for e in app:
        if e.tag in ("activity","activity-alias","provider","receiver","service"):
            components.append({"type":e.tag,"name":e.get(android+"name"),"exported":e.get(android+"exported"),"permission":e.get(android+"permission"),"enabled":e.get(android+"enabled"),"metadata":[{"name":m.get(android+"name"),"value":m.get(android+"value")} for m in e.findall("meta-data")]})
    return {"permissions":permissions,"components":components,"allow_backup":app.get(android+"allowBackup"),"cleartext":app.get(android+"usesCleartextTraffic")}
before=manifest(p/"native-agp/b13-certified-merged.xml")
after=manifest(p/"native-agp/p0-replay-merged.xml")
report={"certified_13b":before,"candidate_p0":after,"added_permissions":sorted(set(after["permissions"])-set(before["permissions"])),"removed_permissions":sorted(set(before["permissions"])-set(after["permissions"])),"added_components":[c for c in after["components"] if c not in before["components"]],"removed_or_changed_components":[c for c in before["components"] if c not in after["components"]],"status":"OWNER_REVIEW_REQUIRED_BEFORE_RUNTIME"}
(p/"merged-permission-review.json").write_text(json.dumps(report,indent=2))
print("13C_P0_MERGED_MANIFEST",json.dumps(report),flush=True)
assert after["allow_backup"]=="false" and after["cleartext"]=="false"
# Additional permissions and automatic WorkManager initialization require
# owner review; no runtime tests are executed here.
PY
if [[ "$P0_SELECTIVE_MODE" = 1 ]]; then
    graph_lock="$out/native-candidate.lock"
    graph_names=(p0-generate p0-replay p0-replay-two)
    if [[ "$P0_KSP_COVERAGE" = 1 ]]; then
        # Rev30: only these eight previously absent configurations may gain
        # lock state. Native Gradle dependency reports write it; Python below
        # reads and validates, never writes a lockfile. No runtime compilation.
        coverage="$out/native-ksp-coverage"
        mkdir -p "$coverage"
        echo 'f4b0356b5788cc383b23957eaca31fc3ed5c1416473b7acce03b92c02eaa3439  native-candidate.lock' | (cd "$out";sha256sum -c -)
        echo '4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22  candidate-verification.xml' | (cd "$out";sha256sum -c -)
        ksp_configs=(
            _agp_internal_javaPreCompileDebugAndroidTest_kspClasspath
            _agp_internal_javaPreCompileDebugUnitTest_kspClasspath
            _agp_internal_javaPreCompileDebug_kspClasspath
            kspDebugAndroidTestKotlinProcessorClasspath
            kspDebugKotlinProcessorClasspath
            kspDebugUnitTestKotlinProcessorClasspath
            kspPluginClasspath
            kspPluginClasspathNonEmbeddable
        )
        cat > "$scratch/ksp-lock-guard.py" <<'PY'
import hashlib,json,pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);before=pathlib.Path(sys.argv[2]);after=pathlib.Path(sys.argv[3]);name=sys.argv[4]
evidence=pathlib.Path(sys.argv[5])
# Digests of sorted coordinates (newline-separated, no trailing newline),
# independently recovered from reviewed ZIP 16710790286, not the new discovery alone.
empty='e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'
processor='25e42a720dcf8e105a84241d87e74c9c661aef6b58261080a96e97488689eee9'
plugin='7e1e6a8d369c0512188eefafec89791060b606449778fa2bfe2bcedc234cf2e6'
expected={
    '_agp_internal_javaPreCompileDebugAndroidTest_kspClasspath':empty,
    '_agp_internal_javaPreCompileDebugUnitTest_kspClasspath':empty,
    '_agp_internal_javaPreCompileDebug_kspClasspath':processor,
    'kspDebugAndroidTestKotlinProcessorClasspath':empty,
    'kspDebugKotlinProcessorClasspath':processor,
    'kspDebugUnitTestKotlinProcessorClasspath':empty,
    'kspPluginClasspath':plugin,
    'kspPluginClasspathNonEmbeddable':plugin,
}
def by_config(path):
    result={}; empties=set(); seen=set()
    for line in path.read_text().splitlines():
        if not line or line.startswith('#'): continue
        coord,sep,configs=line.partition('=')
        assert sep and coord not in seen, 'Invalid or duplicate lock row'
        seen.add(coord)
        for config in filter(None,configs.split(',')):
            if coord=='empty':
                empties.add(config); result.setdefault(config,set())
            else: result.setdefault(config,set()).add(coord)
    assert all(not result[c] for c in empties),'Populated config marked empty'
    return result
old=by_config(before);new=by_config(after)
graph=json.loads((p/'discovered-external-graph.json').read_text())
assert name in expected and graph[name]['status']=='RESOLVED'
selected=set(graph[name]['components'])
digest=hashlib.sha256('\n'.join(sorted(selected)).encode()).hexdigest()
ns={'v':'https://schema.gradle.org/dependency-verification'}
seed={':'.join(c.get(k) for k in ('group','name','version')) for c in E.parse(p/'candidate-verification.xml').findall('v:components/v:component',ns)}
assert digest==expected[name], 'Previously reviewed KSP coordinates changed'
assert selected<=seed, 'Unverified selected KSP component'
assert name not in old, 'Target configuration already has lock state'
wanted={**old,name:selected}
changed={k:{'before':sorted(old[k]) if k in old else None,'after':sorted(new[k]) if k in new else None} for k in sorted(set(old)|set(new)) if old.get(k)!=new.get(k) or (k in old)!=(k in new)}
report={'target':name,'expected_components_sha256':expected[name],'observed_components_sha256':digest,'changed_configurations':changed,'exact_delta':new==wanted,'before_sha256':hashlib.sha256(before.read_bytes()).hexdigest(),'after_sha256':hashlib.sha256(after.read_bytes()).hexdigest()}
evidence.write_text(json.dumps(report,indent=2))
print('13C_P0_KSP_NATIVE_DELTA',json.dumps(report),flush=True)
assert new==wanted, 'Native generation changed or omitted unapproved lock state'
PY
        cp "$scratch/ksp-lock-guard.py" "$coverage/lock-guard.py.txt"
        project="$scratch/native-ksp-generate/android-admin"
        test ! -e "$scratch/ksp-generation-cache"
        mkdir -p "$scratch/native-ksp-generate"
        git -C "$root" archive "$GITHUB_SHA" android-admin | tar -xf - -C "$scratch/native-ksp-generate"
        cp "$out/native-candidate.lock" "$project/app/gradle.lockfile"
        cp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
        for config in "${ksp_configs[@]}"; do
            case_dir="$coverage/$config"
            mkdir -p "$case_dir"
            cp "$project/app/gradle.lockfile" "$case_dir/before.lock"
            set +e
            (cd "$project"; GRADLE_USER_HOME="$scratch/ksp-generation-cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain :app:dependencies --configuration "$config" --write-locks) > "$case_dir/native.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$case_dir/native.exit"
            cp "$project/app/gradle.lockfile" "$case_dir/after.lock"
            cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
            echo "13C_P0_KSP_NATIVE_CASE $config exit=$code"
            if [[ "$code" != 0 ]] || grep -Eq '(^|[[:space:]])FAILED([[:space:]]|$)' "$case_dir/native.log"; then
                tail -n 45 "$case_dir/native.log"
                echo "13C_P0_KSP_NATIVE_REPORT_BLOCKED $config"
                exit 1
            fi
            python3 "$scratch/ksp-lock-guard.py" "$out" "$case_dir/before.lock" "$case_dir/after.lock" "$config" "$case_dir/delta.json"
        done
        cp "$project/app/gradle.lockfile" "$coverage/native-ksp-candidate.lock"
        graph_lock="$coverage/native-ksp-candidate.lock"
        test ! -e "$scratch/ksp-clean-replay-one"
        test ! -e "$scratch/ksp-clean-replay-two"
        p0_native_case ksp-replay-one "$GITHUB_SHA" "$out/candidate-verification.xml" "$graph_lock" replay "$scratch/ksp-clean-replay-one"
        test ! -e "$scratch/ksp-clean-replay-two"
        p0_native_case ksp-replay-two "$GITHUB_SHA" "$out/candidate-verification.xml" "$graph_lock" replay "$scratch/ksp-clean-replay-two"
        test "$(cat "$native_dir/ksp-replay-one.exit")" = 0
        test "$(cat "$native_dir/ksp-replay-two.exit")" = 0
        cmp "$native_dir/p0-generate-merged.xml" "$native_dir/ksp-replay-one-merged.xml"
        cmp "$native_dir/p0-generate-merged.xml" "$native_dir/ksp-replay-two-merged.xml"
        graph_names=(ksp-generate ksp-replay-one ksp-replay-two)
        # Targeted no-write graph comparison is independent of the remaining
        # named configurations. Full graph audit below is mandatory too.
        ksp_graph_failed=0
        for name in "${graph_names[@]}"; do
            case "$name" in
                ksp-generate) cache="$scratch/ksp-generation-cache" ;;
                ksp-replay-one) cache="$scratch/ksp-clean-replay-one" ;;
                ksp-replay-two) cache="$scratch/ksp-clean-replay-two" ;;
            esac
            project="$scratch/native-$name/android-admin"
            target="$coverage/graphs/$name"
            mkdir -p "$target"
            cp "$out/baseline.lock" "$target/baseline.lock"
            set +e
            (cd "$project"; P0_GRAPH_SCOPE=KSP_ONLY P0_OUT="$target" GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/p0-resolver.init.gradle" :app:p0ResolveExternalGraph) > "$target/graph.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/graph.exit"
            echo "13C_P0_KSP_STRICT_GRAPH $name exit=$code"
            if [[ "$code" != 0 ]]; then ksp_graph_failed=1; tail -n 35 "$target/graph.log"; fi
            cmp "$graph_lock" "$project/app/gradle.lockfile"
            cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
        done
        test "$ksp_graph_failed" = 0 || { echo "13C_P0_KSP_STRICT_GRAPH_BLOCKED"; exit 1; }
        python3 - "$out" <<'PY'
import hashlib,json,pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);coverage=p/'native-ksp-coverage'
names=('ksp-generate','ksp-replay-one','ksp-replay-two')
graphs=[json.loads((coverage/'graphs'/n/'resolved-external-graph.json').read_text()) for n in names]
assert graphs[0]==graphs[1]==graphs[2],'KSP graph/variants/edges/checksum drift'
discovery=json.loads((p/'discovered-external-graph.json').read_text())
assert len(graphs[0])==8
ns={'v':'https://schema.gradle.org/dependency-verification'}
seed={}
for c in E.parse(p/'candidate-verification.xml').findall('v:components/v:component',ns):
    coord=':'.join(c.get(k) for k in ('group','name','version'))
    for a in c.findall('v:artifact',ns):
        seed[(coord,a.get('name'))]={h.get('value') for h in a.findall('v:sha256',ns)}
for name,g in graphs[0].items():
    assert g['status']=='RESOLVED'
    assert g['components']==discovery[name]['components'],'KSP selected version drift'
    assert g['artifacts']==discovery[name]['artifacts'],'KSP physical artifact drift'
    for a in g['artifacts']:
        assert a['sha256'] in seed.get((a['component'],a['file']),set()),'Unverified selected artifact'
report={'configurations':8,'graph_cases':3,'same_graph_variants_edges_checksums':True,'candidate_sha256':hashlib.sha256((coverage/'native-ksp-candidate.lock').read_bytes()).hexdigest(),'status':'KSP_ONLY_EVIDENCE_FULL_GRAPH_STILL_REQUIRED'}
(coverage/'ksp-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_KSP_COVERAGE_PASS',json.dumps(report),flush=True)
PY
    fi
    if [[ "$P0_CONTROLLED_TRANSITIVE" = 1 ]]; then
        # Rev34: authorized version substitutions are exactly concurrent-futures
        # 1.1.0 -> 1.2.0 in three test configurations. Kotlin common evidence
        # is a separate disposable experiment, never a candidate input.
        controlled="$out/controlled-transitive-kotlin"
        mkdir -p "$controlled"
        reference="$coverage/native-ksp-candidate.lock"
        seed="$out/candidate-verification.xml"
        echo 'd43803df0f4c82836b7714bd74304d8327062b19605fd8532f393b4f700ce8da  native-ksp-candidate.lock' | (cd "$coverage";sha256sum -c -)
        echo '4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22  candidate-verification.xml' | (cd "$out";sha256sum -c -)
        controlled_project() {
            local project="$1" input="$2" cache="$3"
            test ! -e "$project"
            test ! -e "$cache"
            mkdir -p "$project"
            git -C "$root" archive "$GITHUB_SHA" android-admin | tar -xf - -C "$project"
            cp "$input" "$project/android-admin/app/gradle.lockfile"
            cp "$seed" "$project/android-admin/gradle/verification-metadata.xml"
        }
        controlled_graph() {
            local project="$1" cache="$2" target="$3" scope="$4" config="$5"
            shift 5
            local code
            mkdir -p "$target"
            cp "$out/baseline.lock" "$target/baseline.lock"
            set +e
            (cd "$project"; P0_GRAPH_SCOPE="$scope" P0_MEMBERSHIP_TARGET="$config" P0_OUT="$target" GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/p0-resolver.init.gradle" "$@" :app:p0ResolveExternalGraph) > "$target/graph.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/graph.exit"
            cmp "$seed" "$project/gradle/verification-metadata.xml"
            echo "13C_P0_CONTROLLED_GRAPH $target exit=$code"
            grep -m 8 -E '13C_P0_KOTLIN_METADATA|13C_P0_RESOLUTION_CAUSE|LockOutOfDateException|MissingLockStateException' "$target/graph.log" || true
        }
        cat > "$scratch/controlled-delta.py" <<'PY'
import hashlib,json,pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);base=pathlib.Path(sys.argv[2]);proposal=pathlib.Path(sys.argv[3]);mode=sys.argv[4];report_path=pathlib.Path(sys.argv[5])
common='org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21'
oldcf='androidx.concurrent:concurrent-futures:1.1.0'
newcf='androidx.concurrent:concurrent-futures:1.2.0'
approved={'debugAndroidTestCompileClasspath','debugAndroidTestRuntimeClasspath','debugUnitTestRuntimeClasspath'}
# Exact reviewed coordinate digests from ZIP16721864810, excluding the two
# unapproved common memberships. Existing KSP and all other states remain fixed.
expected={
'debugAndroidTestCompileClasspath':'b1c49065de0f9f727473916ebddcacde50707dd5f5336cb7fe3a1791d9fb8757',
'debugAndroidTestRuntimeClasspath':'6619fb857cc413db17f78d8c92b02ad5605c0afda368c7f74564bcb206e8f874',
'debugCompileClasspath':'aecdff9d06bd47dc1fd05261324a4739fc918ff3aa0c0b0fa5fc86e4475f5642',
'debugRuntimeClasspath':'76867cbee9d5fe1c2ec4c21cb09578958ac6806e6ae930250b4c382ac335cac8',
'debugUnitTestCompileClasspath':'d8ca34feeb54eb7426315be3df4e5df7ae7537839a6a77730fc2bd3445171d82',
'debugUnitTestRuntimeClasspath':'f0315f3c873b7e17a22a79d895a89b7f518c79882689f223d76fb800e68b1a98',
'kotlinCompilerPluginClasspathDebug':'4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07',
'kotlinCompilerPluginClasspathDebugAndroidTest':'4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07',
'kotlinCompilerPluginClasspathDebugUnitTest':'4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07'}
def by_config(path):
    result={};empty=set();seen=set()
    for line in path.read_text().splitlines():
        if not line or line.startswith('#'):continue
        coord,sep,configs=line.partition('=')
        assert sep and coord not in seen
        seen.add(coord)
        for c in filter(None,configs.split(',')):
            result.setdefault(c,set())
            if coord=='empty':empty.add(c)
            else:result[c].add(coord)
    assert all(not result[c] for c in empty)
    return result
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
def digest(items):return hashlib.sha256('\n'.join(sorted(items)).encode()).hexdigest()
def diff(a,b):
    return {k:{'added':sorted(b.get(k,set())-a.get(k,set())),'removed':sorted(a.get(k,set())-b.get(k,set())),'before_present':k in a,'after_present':k in b} for k in sorted(set(a)|set(b)) if a.get(k)!=b.get(k) or (k in a)!=(k in b)}
old=by_config(base);actual=by_config(proposal)
graph=json.loads((p/'discovered-external-graph.json').read_text())
wanted={k:set(v) for k,v in old.items()}
for k,h in expected.items():
    assert graph[k]['status']=='RESOLVED'
    selected=set(graph[k]['components'])-{common}
    assert digest(selected)==h,'Previously reviewed target drift: '+k
    wanted[k]=selected
delta=diff(old,wanted)
assert sum(len(v['added']) for v in delta.values())==88
assert {k: v['removed'] for k,v in delta.items() if v['removed']}=={k:[oldcf] for k in approved}
assert all(newcf in delta[k]['added'] for k in approved)
ns={'v':'https://schema.gradle.org/dependency-verification'}
verified={':'.join(c.get(k) for k in ('group','name','version')) for c in E.parse(p/'candidate-verification.xml').findall('v:components/v:component',ns)}
unknown=sorted(set().union(*actual.values())-verified)
observed=diff(old,actual)
metadata={k:sorted(v) for k,v in actual.items() if common in v}
# Diagnostic write experiments may be replayed only if their sole delta is
# the disputed runtime membership. This is not authorization to adopt it.
meta_wanted={k:set(v) for k,v in old.items()}
meta_wanted['debugRuntimeClasspath'].add(common)
if mode=='metadata':
    eligible=(actual==old or actual==meta_wanted) and not unknown
    status='METADATA_DIAGNOSTIC_ONLY' if eligible else 'QUARANTINED_METADATA_SCOPE'
else:
    eligible=actual==wanted and not unknown and not metadata
    status='EXACT_CONTROLLED_DELTA_EVIDENCE_ONLY' if eligible else 'QUARANTINED_CONTROLLED_DELTA'
report={'mode':mode,'reference_sha256':sha(base),'proposal_sha256':sha(proposal),'expected_controlled_delta':delta,'observed_delta':observed,'unverified_coordinates':unknown,'common_memberships':sorted(metadata),'eligible_for_no_write_diagnostic':eligible,'status':status,'adoption':'NONE'}
report_path.write_text(json.dumps(report,indent=2))
print('13C_P0_CONTROLLED_DELTA',json.dumps(report),flush=True)
PY
        cp "$scratch/controlled-delta.py" "$controlled/delta-guard.py.txt"
        # Lane A: compare strict control, native write and selective common
        # generation. Fresh projects, no version forcing and no seed change.
        # Every admissible proposal is replayed in two empty Gradle homes.
        for method in strict-control native-write selective-common; do
            case_dir="$controlled/metadata/$method"
            project="$scratch/metadata-$method"
            cache="$scratch/metadata-cache-$method"
            mkdir -p "$case_dir"
            controlled_project "$project" "$reference" "$cache"
            args=()
            if [[ "$method" = native-write ]]; then args+=(--write-locks); fi
            if [[ "$method" = selective-common ]]; then args+=(--update-locks org.jetbrains.kotlin:kotlin-stdlib-common); fi
            controlled_graph "$project/android-admin" "$cache" "$case_dir/generation" MEMBERSHIP_ONE debugRuntimeClasspath "${args[@]}"
            cp "$project/android-admin/app/gradle.lockfile" "$case_dir/proposal.lock"
            if [[ "$method" = strict-control ]]; then cmp "$reference" "$case_dir/proposal.lock"; fi
            python3 "$scratch/controlled-delta.py" "$out" "$reference" "$case_dir/proposal.lock" metadata "$case_dir/delta.json"
            eligible="$(python3 -c 'import json,sys;print(int(json.load(open(sys.argv[1]))["eligible_for_no_write_diagnostic"]))' "$case_dir/delta.json")"
            if [[ "$eligible" = 1 && "$(cat "$case_dir/generation/graph.exit")" = 0 ]]; then
                for replay in one two; do
                    rp="$scratch/metadata-$method-replay-$replay"
                    rc="$scratch/metadata-cache-$method-replay-$replay"
                    controlled_project "$rp" "$case_dir/proposal.lock" "$rc"
                    controlled_graph "$rp/android-admin" "$rc" "$case_dir/replay-$replay" MEMBERSHIP_ONE debugRuntimeClasspath
                    cmp "$case_dir/proposal.lock" "$rp/android-admin/app/gradle.lockfile"
                    rm -rf "$rp" "$rc"
                done
            fi
            rm -rf "$project" "$cache"
        done
        # Lane B: independent selective native generation strategies.
        # Do not seed with a metadata proposal or manually edit a lock.
        # One precise target and one original five-module set plus target.
        chosen=""
        for method in futures-only futures-plus-p0; do
            case_dir="$controlled/upgrade/$method"
            project="$scratch/upgrade-$method"
            cache="$scratch/upgrade-cache-$method"
            mkdir -p "$case_dir"
            controlled_project "$project" "$reference" "$cache"
            modules="androidx.concurrent:concurrent-futures"
            if [[ "$method" = futures-plus-p0 ]]; then
                modules+=",androidx.room:room-runtime,androidx.room:room-compiler,androidx.room:room-testing,androidx.work:work-runtime,androidx.work:work-testing"
            fi
            printf '%s\n' "$modules" > "$case_dir/update-targets.txt"
            controlled_graph "$project/android-admin" "$cache" "$case_dir/generation" CONTROLLED_SET "" --update-locks "$modules"
            cp "$project/android-admin/app/gradle.lockfile" "$case_dir/proposal.lock"
            python3 "$scratch/controlled-delta.py" "$out" "$reference" "$case_dir/proposal.lock" upgrade "$case_dir/delta.json"
            eligible="$(python3 -c 'import json,sys;print(int(json.load(open(sys.argv[1]))["eligible_for_no_write_diagnostic"]))' "$case_dir/delta.json")"
            if [[ "$eligible" = 1 && "$(cat "$case_dir/generation/graph.exit")" = 0 && -z "$chosen" ]]; then
                chosen="$method"
            fi
            rm -rf "$project" "$cache"
        done
        printf '%s\n' "$chosen" > "$controlled/selected-method.txt"
        if [[ -n "$chosen" ]]; then
            proposal="$controlled/upgrade/$chosen/proposal.lock"
            # Both fresh native replays are recorded before evaluating outcomes.
            test ! -e "$scratch/controlled-cache-one"
            test ! -e "$scratch/controlled-cache-two"
            p0_native_case controlled-replay-one "$GITHUB_SHA" "$seed" "$proposal" replay "$scratch/controlled-cache-one"
            test ! -e "$scratch/controlled-cache-two"
            p0_native_case controlled-replay-two "$GITHUB_SHA" "$seed" "$proposal" replay "$scratch/controlled-cache-two"
            for replay in one two; do
                rp="$scratch/native-controlled-replay-$replay/android-admin"
                rc="$scratch/controlled-cache-$replay"
                controlled_graph "$rp" "$rc" "$controlled/strict-replay-$replay/ksp" KSP_ONLY ""
                controlled_graph "$rp" "$rc" "$controlled/strict-replay-$replay/full" FULL ""
                cmp "$proposal" "$rp/app/gradle.lockfile"
            done
        fi
        python3 - "$out" "$chosen" <<'PY'
import hashlib,json,pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);d=p/'controlled-transitive-kotlin';chosen=sys.argv[2]
def read(f):return json.loads(f.read_text())
def result(dir):
    f=dir/'graph.exit';g=dir/'resolved-external-graph.json';err=dir/'resolution-failure.json'
    return {'exit':int(f.read_text()) if f.exists() else None,'graph_sha256':hashlib.sha256(g.read_bytes()).hexdigest() if g.exists() else None,'failure_json_present':err.exists()}
def graph(dir):
    return read(dir/'resolved-external-graph.json')
meta={}
for method in ('strict-control','native-write','selective-common'):
    c=d/'metadata'/method
    meta[method]={'delta':read(c/'delta.json'),'generation':result(c/'generation'),'replays':[result(c/('replay-'+n)) for n in ('one','two')]}
    if all(r['exit']==0 for r in meta[method]['replays']):
        meta[method]['strict_graphs_equal']=graph(c/'replay-one')==graph(c/'replay-two')
        meta[method]['generation_equals_strict']=graph(c/'generation')==graph(c/'replay-one')
upgrade={m:{'delta':read(d/'upgrade'/m/'delta.json'),'generation':result(d/'upgrade'/m/'generation')} for m in ('futures-only','futures-plus-p0')}
report={'metadata':meta,'upgrade':upgrade,'selected_method':chosen or None,'status':'EVIDENCE_ONLY_OWNER_REVIEW_REQUIRED','promotion':False}
if chosen:
    native=[int((p/'native-agp'/('controlled-replay-'+n+'.exit')).read_text()) for n in ('one','two')]
    ksp=[d/('strict-replay-'+n)/'ksp' for n in ('one','two')]
    full=[d/('strict-replay-'+n)/'full' for n in ('one','two')]
    report['native_replay_exits']=native
    report['ksp_replays']=[result(q) for q in ksp]
    report['full_replays']=[result(q) for q in full]
    manifest_equal=False
    if native==[0,0]:
        original=(p/'native-agp/p0-generate-merged.xml').read_bytes()
        manifest_equal=all((p/'native-agp'/('controlled-replay-'+n+'-merged.xml')).read_bytes()==original for n in ('one','two'))
    report['manifest_equal_to_reviewed']=manifest_equal
    report['ksp_graphs_equal_to_reviewed']=all(result(q)['exit']==0 and graph(q)==read(p/'native-ksp-coverage/graphs/ksp-generate/resolved-external-graph.json') for q in ksp)
    report['full_graphs_equal']=all(result(q)['exit']==0 for q in full) and graph(full[0])==graph(full[1])
    if report['full_graphs_equal']:
        ns={'v':'https://schema.gradle.org/dependency-verification'}
        verified={}
        for c in E.parse(p/'candidate-verification.xml').findall('v:components/v:component',ns):
            coord=':'.join(c.get(k) for k in ('group','name','version'))
            for a in c.findall('v:artifact',ns):
                verified[(coord,a.get('name'))]={h.get('value') for h in a.findall('v:sha256',ns)}
        actual=graph(full[0]);discovery=read(p/'discovered-external-graph.json')
        common='org.jetbrains.kotlin:kotlin-stdlib-common:2.4.21'
        comparison={}
        for name,g in actual.items():
            expected_components=[c for c in discovery[name]['components'] if c!=common]
            comparison[name]={'status':g['status']==discovery[name]['status'],'components':g['components']==expected_components,'artifacts':g['artifacts']==discovery[name]['artifacts'],'consumerAttributes':g.get('consumerAttributes')==discovery[name].get('consumerAttributes'),'variants':g.get('variants',[])==[v for v in discovery[name].get('variants',[]) if v['id']!=common],'verified_artifacts':all(a['sha256'] in verified.get((a['component'],a['file']),set()) for a in g['artifacts'])}
        report['full_comparison']=comparison
        report['full_graph_verified']=set(actual)==set(discovery) and all(all(v.values()) for v in comparison.values())
        report['deferred_configs']=[name for name,g in actual.items() if g['status']!='RESOLVED']
    report['candidate_evidence_pass']=native==[0,0] and manifest_equal and report['ksp_graphs_equal_to_reviewed'] and report['full_graphs_equal'] and report.get('full_graph_verified',False)
else:
    report['candidate_evidence_pass']=False
(d/'controlled-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_CONTROLLED_REVIEW',json.dumps({'selected_method':report['selected_method'],'candidate_evidence_pass':report['candidate_evidence_pass'],'metadata':{k:[v['generation']['exit']]+[r['exit'] for r in v['replays']] for k,v in meta.items()},'upgrade':{k:[v['generation']['exit'],v['delta']['status']] for k,v in upgrade.items()},'promotion':False}),flush=True)
PY
        cmp "$reference" "$graph_lock"
        echo 'd43803df0f4c82836b7714bd74304d8327062b19605fd8532f393b4f700ce8da  native-ksp-candidate.lock' | (cd "$coverage";sha256sum -c -)
        git -C "$root" diff --exit-code
        echo '### Controlled transitive and metadata experiments: evidence only. No promotion, P0 remains gated on review and remaining controls.' >> "$GITHUB_STEP_SUMMARY"
        exit 1
    fi
    if [[ "$P0_MEMBERSHIP_COVERAGE" = 1 ]]; then
        # Rev32: diagnostic only. Each proposal starts from identical KSP
        # evidence, never another proposal. No consolidated candidate is made.
        membership="$out/native-membership-coverage"
        mkdir -p "$membership"
        echo 'd43803df0f4c82836b7714bd74304d8327062b19605fd8532f393b4f700ce8da  native-ksp-candidate.lock' | (cd "$coverage";sha256sum -c -)
        echo '4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22  candidate-verification.xml' | (cd "$out";sha256sum -c -)
        membership_configs=(
            debugAndroidTestCompileClasspath
            debugAndroidTestRuntimeClasspath
            debugCompileClasspath
            debugRuntimeClasspath
            debugUnitTestCompileClasspath
            debugUnitTestRuntimeClasspath
            kotlinCompilerPluginClasspathDebug
            kotlinCompilerPluginClasspathDebugAndroidTest
            kotlinCompilerPluginClasspathDebugUnitTest
        )
        cat > "$scratch/membership-review.py" <<'PY'
import hashlib,json,pathlib,sys,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);case=pathlib.Path(sys.argv[2]);name=sys.argv[3]
# Exact coordinate sets from independently recovered ZIP 16712269543.
expected={
 'debugAndroidTestCompileClasspath':('d80c274128c4a1e3affc3d71adcff6c8b129ff653b4f36b87161dd237b368c4d','b1c49065de0f9f727473916ebddcacde50707dd5f5336cb7fe3a1791d9fb8757'),
 'debugAndroidTestRuntimeClasspath':('a6529d4eb9bac3026c5fdf1fcb85d3f1b51a3b49caa7485e701681ea3f1a889c','6619fb857cc413db17f78d8c92b02ad5605c0afda368c7f74564bcb206e8f874'),
 'debugCompileClasspath':('68651b5562b3547546be735587252bd6430795fe79e67c140569c4a962941836','aecdff9d06bd47dc1fd05261324a4739fc918ff3aa0c0b0fa5fc86e4475f5642'),
 'debugRuntimeClasspath':('76867cbee9d5fe1c2ec4c21cb09578958ac6806e6ae930250b4c382ac335cac8','227857f2be409e7ea9e0e8961080bfd16b5e546c0a39859a68646c28b9906d1f'),
 'debugUnitTestCompileClasspath':('dc8e3308c01dae29cebc1dd8e62aaec47306d28a76c4aa01aeb4df9dacfc8a34','d8ca34feeb54eb7426315be3df4e5df7ae7537839a6a77730fc2bd3445171d82'),
 'debugUnitTestRuntimeClasspath':('8697acef8315264204f71de4a5828ea427366235100bd02c3c6aad7cbc14ef93','3eeadd933ce6b48373a836806747b41be40679ec47595a112d0246861b7d8b4b'),
 'kotlinCompilerPluginClasspathDebug':('390308ad6bef45561bd94e61a0cbab86a14cbf975ee0114855986d44c43ff59d','4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07'),
 'kotlinCompilerPluginClasspathDebugAndroidTest':('390308ad6bef45561bd94e61a0cbab86a14cbf975ee0114855986d44c43ff59d','4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07'),
 'kotlinCompilerPluginClasspathDebugUnitTest':('390308ad6bef45561bd94e61a0cbab86a14cbf975ee0114855986d44c43ff59d','4fcda0024177556ff4cfc4b40c6d5501a60d62eadcd1d6d3f3f06cc6e040bb07'),
}
def by_config(path):
    result={};empty=set();seen=set()
    for line in path.read_text().splitlines():
        if not line or line.startswith('#'):continue
        coord,sep,configs=line.partition('=')
        assert sep and coord not in seen
        seen.add(coord)
        for config in filter(None,configs.split(',')):
            result.setdefault(config,set())
            if coord=='empty':empty.add(config)
            else:result[config].add(coord)
    assert all(not result[k] for k in empty)
    return result
def digest(items):return hashlib.sha256('\n'.join(sorted(items)).encode()).hexdigest()
old=by_config(case/'before.lock');new=by_config(case/'proposal.lock')
discovery=json.loads((p/'discovered-external-graph.json').read_text())
assert discovery[name]['status']=='RESOLVED'
selected=set(discovery[name]['components'])
assert (digest(old[name]),digest(selected))==expected[name],'Reviewed coordinate sets drifted'
ns={'v':'https://schema.gradle.org/dependency-verification'}
seed={':'.join(c.get(k) for k in ('group','name','version')) for c in E.parse(p/'candidate-verification.xml').findall('v:components/v:component',ns)}
added=sorted(new.get(name,set())-old[name]);removed=sorted(old[name]-new.get(name,set()))
changes={k:{'added':sorted(new.get(k,set())-old.get(k,set())),'removed':sorted(old.get(k,set())-new.get(k,set())),'before_present':k in old,'after_present':k in new} for k in sorted(set(old)|set(new)) if old.get(k)!=new.get(k) or (k in old)!=(k in new)}
outside=sorted(set(changes)-{name})
unknown=sorted({coord for k in new for coord in new[k]}-seed)
substitutions=[{'before':a,'after':b} for a in removed for b in added if a.rsplit(':',1)[0]==b.rsplit(':',1)[0]]
native_exit=int((case/'native.exit').read_text())
report_failed=(case/'native-report-failed').exists()
matches=name in new and new[name]==selected
# Any removal/substitution requires explicit owner approval. Even additions
# are proposals only and will never be copied into another case or a tracked lock.
status=('BLOCKED_NATIVE_REPORT' if native_exit or report_failed else
        'BLOCKED_UNEXPECTED_SCOPE_OR_SEED' if outside or unknown or name not in new else
        'OWNER_AUTHORIZATION_REQUIRED' if removed else
        'BLOCKED_DISCOVERY_MISMATCH' if not matches else 'ADDITIONS_ONLY_DIAGNOSTIC')
report={'configuration':name,'native_exit':native_exit,'report_failed':report_failed,'strict_before_exit':int((case/'before-strict'/'graph.exit').read_text()),'before_sha256':hashlib.sha256((case/'before.lock').read_bytes()).hexdigest(),'proposal_sha256':hashlib.sha256((case/'proposal.lock').read_bytes()).hexdigest(),'native_added':added,'native_removed':removed,'version_substitutions':substitutions,'discovery_added':sorted(selected-old[name]),'discovery_removed':sorted(old[name]-selected),'outside_target':outside,'unverified_coordinates':unknown,'native_matches_discovery':matches,'changed_configurations':changes,'status':status,'adoption':'NONE'}
(case/'delta.json').write_text(json.dumps(report,indent=2))
print('13C_P0_MEMBERSHIP_DELTA',json.dumps(report),flush=True)
PY
        cp "$scratch/membership-review.py" "$membership/review.py.txt"
        for config in "${membership_configs[@]}"; do
            target="$membership/$config"
            project="$scratch/membership-$config/android-admin"
            cache="$scratch/membership-cache-$config"
            test ! -e "$cache"
            mkdir -p "$scratch/membership-$config" "$target/before-strict"
            git -C "$root" archive "$GITHUB_SHA" android-admin | tar -xf - -C "$scratch/membership-$config"
            cp "$graph_lock" "$project/app/gradle.lockfile"
            cp "$graph_lock" "$target/before.lock"
            cp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
            cp "$out/baseline.lock" "$target/before-strict/baseline.lock"
            set +e
            (cd "$project"; P0_GRAPH_SCOPE=MEMBERSHIP_ONE P0_MEMBERSHIP_TARGET="$config" P0_OUT="$target/before-strict" GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/p0-resolver.init.gradle" :app:p0ResolveExternalGraph) > "$target/before-strict/graph.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/before-strict/graph.exit"
            cmp "$graph_lock" "$project/app/gradle.lockfile"
            cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
            echo "13C_P0_MEMBERSHIP_STRICT_BEFORE $config exit=$code"
            # Isolated diagnostic proposal only. No forced versions or
            # substitutions. A native removal is quarantined, not replayed.
            set +e
            (cd "$project"; GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain :app:dependencies --configuration "$config" --write-locks) > "$target/native.log" 2>&1
            code=$?
            set -e
            printf '%s\n' "$code" > "$target/native.exit"
            cp "$project/app/gradle.lockfile" "$target/proposal.lock"
            cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
            if grep -Eq '(^|[[:space:]])FAILED([[:space:]]|$)' "$target/native.log"; then touch "$target/native-report-failed"; fi
            python3 "$scratch/membership-review.py" "$out" "$target" "$config"
            status="$(python3 -c 'import json,sys;print(json.load(open(sys.argv[1]))["status"])' "$target/delta.json")"
            if [[ "$status" = ADDITIONS_ONLY_DIAGNOSTIC ]]; then
                mkdir -p "$target/after-strict"
                cp "$out/baseline.lock" "$target/after-strict/baseline.lock"
                set +e
                (cd "$project"; P0_GRAPH_SCOPE=MEMBERSHIP_ONE P0_MEMBERSHIP_TARGET="$config" P0_OUT="$target/after-strict" GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/p0-resolver.init.gradle" :app:p0ResolveExternalGraph) > "$target/after-strict/graph.log" 2>&1
                code=$?
                set -e
                printf '%s\n' "$code" > "$target/after-strict/graph.exit"
                cmp "$target/proposal.lock" "$project/app/gradle.lockfile"
                cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
                echo "13C_P0_MEMBERSHIP_STRICT_AFTER $config exit=$code"
                if [[ "$code" = 0 ]]; then
                    python3 - "$out" "$target" "$config" <<'PY'
import json,pathlib,sys
p=pathlib.Path(sys.argv[1]);target=pathlib.Path(sys.argv[2]);name=sys.argv[3]
actual=json.loads((target/'after-strict/resolved-external-graph.json').read_text())[name]
reviewed=json.loads((p/'discovered-external-graph.json').read_text())[name]
result={key:actual.get(key)==reviewed.get(key) for key in ('status','components','artifacts','variants','consumerAttributes')}
(target/'after-strict/comparison.json').write_text(json.dumps(result,indent=2))
print('13C_P0_MEMBERSHIP_GRAPH_COMPARE',name,json.dumps(result),flush=True)
PY
                fi
            else
                echo "13C_P0_MEMBERSHIP_QUARANTINED $config $status"
            fi
            # The independent project is not a source of any later proposal.
            rm -rf "$scratch/membership-$config" "$cache"
        done
        python3 - "$membership" "${membership_configs[@]}" <<'PY'
import json,pathlib,sys
p=pathlib.Path(sys.argv[1]);names=sys.argv[2:]
rows=[]
for name in names:
    case=p/name
    row=json.loads((case/'delta.json').read_text())
    f=case/'after-strict/graph.exit'
    row['strict_after_exit']=int(f.read_text()) if f.exists() else None
    f=case/'after-strict/comparison.json'
    row['strict_after_comparison']=json.loads(f.read_text()) if f.exists() else None
    rows.append(row)
assert len(rows)==9
report={'cases':rows,'status':'DIAGNOSTIC_ONLY_OWNER_REVIEW_REQUIRED','consolidated_candidate_created':False,'promotion':False}
(p/'membership-review.json').write_text(json.dumps(report,indent=2))
print('13C_P0_MEMBERSHIP_REVIEW',json.dumps({'cases':[{k:r[k] for k in ('configuration','status','native_exit','strict_before_exit','strict_after_exit','version_substitutions')} for r in rows],'status':report['status']}),flush=True)
PY
        echo 'd43803df0f4c82836b7714bd74304d8327062b19605fd8532f393b4f700ce8da  native-ksp-candidate.lock' | (cd "$coverage";sha256sum -c -)
        git -C "$root" diff --exit-code
        echo '### Nine independent membership diagnostics only. No consolidated candidate, no new authorization, P0 blocked pending review.' >> "$GITHUB_STEP_SUMMARY"
        # Deliberately keep the P0 gate blocked until owner reviews deltas.
        exit 1
    fi
    # No-write audit in generation and each clean replay. Capture all named
    # configurations, variants, constraints, edges and actual artifact hashes.
    # If native compile-free tasks did not populate other locks, fail closed.
    graph_failed=0
    for name in "${graph_names[@]}"; do
        case "$name" in
            p0-generate) cache="$scratch/p0-generation-cache" ;;
            p0-replay) cache="$scratch/p0-clean-replay-one" ;;
            p0-replay-two) cache="$scratch/p0-clean-replay-two" ;;
            ksp-generate) cache="$scratch/ksp-generation-cache" ;;
            ksp-replay-one) cache="$scratch/ksp-clean-replay-one" ;;
            ksp-replay-two) cache="$scratch/ksp-clean-replay-two" ;;
        esac
        project="$scratch/native-$name/android-admin"
        mkdir -p "$out/selective-graphs/$name"
        cp "$out/baseline.lock" "$out/selective-graphs/$name/baseline.lock"
        set +e
        (cd "$project"; P0_OUT="$out/selective-graphs/$name" GRADLE_USER_HOME="$cache" ./gradlew --no-daemon --dependency-verification strict --stacktrace --console=plain --init-script "$scratch/p0-resolver.init.gradle" :app:p0ResolveExternalGraph) > "$out/selective-graphs/$name/graph.log" 2>&1
        code=$?
        set -e
        printf '%s\n' "$code" > "$out/selective-graphs/$name/graph.exit"
        echo "13C_P0_FULL_STRICT_GRAPH $name exit=$code"
        if [[ "$code" != 0 ]]; then
            graph_failed=1
            if [[ "$P0_KSP_COVERAGE" = 1 ]]; then
                grep -m 8 -E 'MissingLockStateException|LockOutOfDateException|13C_P0_RESOLUTION_CAUSE|Could not resolve|Unresolved dependency' "$out/selective-graphs/$name/graph.log" || true
            fi
        fi
        cmp "$graph_lock" "$project/app/gradle.lockfile"
        cmp "$out/candidate-verification.xml" "$project/gradle/verification-metadata.xml"
    done
    test "$graph_failed" = 0 || { echo "13C_P0_SELECTIVE_FULL_NAMED_GRAPH_BLOCKED"; exit 1; }
    python3 - "$out" "${graph_names[@]}" <<'PY'
import pathlib,sys,json,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1]);ns={"v":"https://schema.gradle.org/dependency-verification"}
names=tuple(sys.argv[2:]);assert len(names)==3
graphs=[json.loads((p/"selective-graphs"/n/"resolved-external-graph.json").read_text()) for n in names]
assert graphs[0]==graphs[1]==graphs[2],"Graph, variants, edges or artifact checksum drift"
seed={}
for c in E.parse(p/"candidate-verification.xml").findall("v:components/v:component",ns):
    coord=":".join(c.get(k) for k in ("group","name","version"))
    for a in c.findall("v:artifact",ns):
        seed[(coord,a.get("name"))]={h.get("value") for h in a.findall("v:sha256",ns)}
for name,g in graphs[0].items():
    for a in g["artifacts"]:
        assert a["sha256"] in seed.get((a["component"],a["file"]),set()),"Unverified selected artifact: "+str(a)
deferred=[k for k,g in graphs[0].items() if g["status"]!="RESOLVED"]
licenses=json.loads((p/"new-selected-license-review.json").read_text())
pending=[x["purl"] for x in licenses if not x.get("licenses") or any("NOASSERTION" in a.get("value","") for a in x.get("properties",[]))]
report={"named_configurations":len(graphs[0]),"deferred_configurations":deferred,"unresolved_license_evidence":pending,"same_graph_variants_edges_checksums":True,"manifest_status":"OWNER_REVIEW_REQUIRED_BEFORE_RUNTIME","status":"EVIDENCE_ONLY_NOT_PROMOTED","full_native_build_and_86_regressions":"PENDING"}
(p/"selective-p0-review.json").write_text(json.dumps(report,indent=2))
print("13C_P0_SELECTIVE_REVIEW",json.dumps(report),flush=True)
PY
    git -C "$root" diff --exit-code
    echo '### Selective P0 compile-free evidence only. Manifest policy, license review, deferred and complete native configuration coverage and all 86 regressions remain gated; no promotion.' >> "$GITHUB_STEP_SUMMARY"
    exit 0
fi
# Complete the previously interrupted comparative diagnostic matrix using
# the historical synthetic discovery lock, not the native candidate. Its
# write-locks cases remain disposable experiments only.
p0_isolate_lock_conflict
git -C "$root" diff --exit-code
echo '13C_P0_NATIVE_AGP_PARTIAL_PASS — candidate evidence only; owner manifest review and full native lock/build/86 regression pending'
echo '### Native AGP experiment: 13B control and candidate compile-free native generation/replay completed; not full lock or APK approval. Review manifest permissions, exact native lock coverage, licenses and complete native build/test replays before any promotion or runtime.' >> "$GITHUB_STEP_SUMMARY"
