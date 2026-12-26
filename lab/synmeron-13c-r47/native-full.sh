#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ "$GITHUB_REF_NAME" = lab/synmeron-13c-full-regression-r47 && "$GITHUB_ACTIONS" = true ]]
root="$(git rev-parse --show-toplevel)"
base=6e8dd367fe6dd1d784b043ac9ebb1e56ecf1e31d
test "$(git rev-parse HEAD)" = "$GITHUB_SHA"
out="$RUNNER_TEMP/13c-preflight"
mkdir -p "$out"
export P0_OUT="$out"
# Rev47: isolated metadata-only extension and native regression; never promote lab inputs.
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
canonical="cd24caaf1fea575d55455c289b53536b1b54fdf7"
lab={'.github/workflows/synmeron-13c-full-regression-r47.yml','lab/synmeron-13c-r47/native-full.sh','lab/synmeron-13c-r47/extend-input.py','lab/synmeron-13c-r47/pinned-inputs.zip'}
assert changed(base,canonical)<=allowed
assert changed(canonical,"HEAD")==lab
assert changed(prior,canonical)=={".github/workflows/synmeron-android-admin-quality-gate.yml","android-admin/scripts/preflight-13c.sh","docs/admin/STAGE-13C-OFFLINE-SYNC.md"}
print("13C_FULL_SCOPE_PASS",len(changed(base,canonical)),"/12 canonical;",len(lab),"isolated lab additions")
PY
    git diff --exit-code "$base" HEAD -- android-admin/app/gradle.lockfile android-admin/gradle/verification-metadata.xml android-admin/app/src/main/java android-admin/app/src/test android-admin/app/src/androidTest android-admin/scripts/core-auth-lab.sh
    git diff --exit-code "$prior" HEAD -- android-admin/app android-admin/build.gradle.kts android-admin/settings.gradle.kts android-admin/gradle core
    scratch="$(mktemp -d "$RUNNER_TEMP/13c-full.XXXXXX")"
    trap 'rm -rf "$scratch"' EXIT
    python3 "$root/lab/synmeron-13c-r47/extend-input.py" "$root/lab/synmeron-13c-r47/pinned-inputs.zip" "$scratch" "$RUNNER_TEMP/r46-one.zip" "$RUNNER_TEMP/r46-two.zip" "$evidence"
    echo '5d79e7eb4285659cb1d090135737de4267302a35b104d80c9318a7ec6a1925e6  seed.xml' | (cd "$scratch"; sha256sum -c -)
    python3 - "$scratch" <<'PY'
import pathlib,sys,json,xml.etree.ElementTree as E
p=pathlib.Path(sys.argv[1])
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
        cmp "$scratch/unit-cases-reference.json" "$evidence/unit-cases.json"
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

echo "Unsupported isolated mode" >&2
exit 2
