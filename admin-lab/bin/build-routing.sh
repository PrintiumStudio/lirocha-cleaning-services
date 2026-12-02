#!/usr/bin/env bash
set -euo pipefail
[[ "$#" = 1 && -d "$1" && -z "$(ls -A "$1")" ]]
[[ "${GITHUB_ACTIONS:-}" = true && "${RUNNER_ENVIRONMENT:-}" = github-hosted ]] || { echo 'Disposable GitHub-hosted CI required'; exit 1; }
dir="$(realpath "$1")"
image='ghcr.io/project-osrm/osrm-backend@sha256:5116c66d814485be70bc7b239be890e4d36f62b1025a2f1c8139c20fa2697309'
docker pull "$image"
# Only on the disposable runner; no production install.
sudo apt-get update -qq
sudo apt-get install -y --no-install-recommends osmium-tool
osmium --version
# Public cartographic data only. No user coordinates, credentials or external runtime.
# Each range is bounded, independently retried and joined only after validation.
python3 - "$dir" <<'PY'
import concurrent.futures
import datetime
import hashlib
import html.parser
import http.server
import json
import os
import pathlib
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time
import urllib.parse

ROOT = pathlib.Path(sys.argv[1])
BASE = "https://download.geofabrik.de/north-america/us/"
MAX_BYTES = 600_000_000
CHUNK = 16 * 1024 * 1024
DEADLINE = time.monotonic() + 32 * 60

class BadRange(Exception):
    pass

class SnapshotMismatch(ValueError):
    pass

# A redirect can be the last received header when the next hop times out.
# Such headers never prove a byte range. Retry only recognized transport
# failures, not terminal redirects, protocol/TLS policy errors or bad ranges.
TRANSIENT_CURL = frozenset((5,6,7,16,18,28,35,52,55,56,92))
REDIRECT_STATUS = frozenset(('301','302','303','307','308'))

def fetch_range(url, start, end, dest, deadline, testing=False):
    remain = deadline - time.monotonic()
    if remain < 1:
        raise TimeoutError("cartographic transfer deadline reached")
    hdr = dest.with_suffix(".headers")
    dest.unlink(missing_ok=True)
    hdr.unlink(missing_ok=True)
    proto = "=http" if testing else "=https"
    args = ["curl", "--silent", "--show-error", "--fail", "--location",
            "--max-redirs", "3", "--proto", proto, "--proto-redir", proto,
            "--connect-timeout", "20", "--max-time", str(min(2 if testing else 180, max(1,int(remain)))),
            "--max-filesize", str(max(65536, end-start+1)), "--header", "Accept-Encoding: identity",
            "--range", f"{start}-{end}", "--dump-header", str(hdr), "--output", str(dest), url]
    if testing:
        args[1:1] = ["--noproxy", "*"]
    try:
        result = subprocess.run(args, capture_output=True, text=True, timeout=min(185, max(2, remain+2)))
    except subprocess.TimeoutExpired:
        # A process killed before curl returns cannot attest to its body.
        dest.unlink(missing_ok=True)
        hdr.unlink(missing_ok=True)
        return None, 0
    headers = hdr.read_text(encoding="iso-8859-1") if hdr.exists() else ""
    hdr.unlink(missing_ok=True)
    blocks = [block for block in re.split(r"\n\s*\n", headers) if block.startswith("HTTP/")]
    size = dest.stat().st_size if dest.exists() else 0
    if not blocks:
        dest.unlink(missing_ok=True)
        if result.returncode in TRANSIENT_CURL:
            return None, 0
        raise BadRange(f"missing range response headers (curl {result.returncode})")
    lines = blocks[-1].splitlines()
    status = lines[0].split()
    code = status[1] if len(status)>1 else ""
    if code != "206":
        dest.unlink(missing_ok=True)
        if code in ("408","429","500","502","503","504"):
            return None, 0
        if code in REDIRECT_STATUS and result.returncode in TRANSIENT_CURL:
            locations = [line.split(":",1)[1].strip() for line in lines[1:]
                         if ":" in line and line.split(":",1)[0].strip().lower()=="location"]
            if len(locations)==1 and locations[0] and not any(ord(c)<32 or ord(c)==127 for c in locations[0]):
                print(f"Interrupted redirect ({code}, curl {result.returncode}); retry without body",flush=True)
                return None, 0
        # Proxy CONNECT may succeed before the TLS/HTTP request is interrupted.
        if code=="200" and lines[0].lower().endswith("connection established") and result.returncode in TRANSIENT_CURL:
            return None, 0
        raise BadRange("source did not honor byte range: " + lines[0])
    if not headers.endswith("\n\n"):
        dest.unlink(missing_ok=True)
        if result.returncode in TRANSIENT_CURL:
            return None, 0
        raise BadRange("incomplete range response headers")
    fields = {}
    for line in lines[1:]:
        if ":" in line:
            key,value = line.split(":",1)
            key=key.lower().strip()
            if key in ("content-range","content-length","content-encoding") and key in fields:
                raise BadRange("duplicate range response header")
            fields[key]=value.strip()
    match = re.fullmatch(r"bytes (\d+)-(\d+)/(\d+)",fields.get("content-range",""))
    if not match:
        raise BadRange("missing or invalid Content-Range")
    lo,hi,total = map(int,match.groups())
    length = end-start+1
    if (lo!=start or hi!=end or not end<total<=MAX_BYTES
        or fields.get("content-encoding","identity").lower()!="identity"
        or ("content-length" in fields and fields["content-length"]!=str(length))
        or not 0<=size<=length):
        raise BadRange("range response offset, size or encoding mismatch")
    # Curl may report interrupted transfer (18/28/56). Preserve only bytes
    # from an independently verified range; never append an HTTP error body.
    if result.returncode not in (0,18,28,56):
        dest.unlink(missing_ok=True)
        if result.returncode in TRANSIENT_CURL:
            return None,0
        raise BadRange(f"non-retryable range transfer failure (curl {result.returncode})")
    if result.returncode==0 and size!=length:
        raise BadRange("successful range has incorrect byte count")
    return total,size

def probe(url, folder, deadline, testing=False):
    for attempt in range(8):
        try:
            total, size = fetch_range(url,0,0,folder/"probe.part",deadline,testing)
        except subprocess.TimeoutExpired:
            total,size=None,0
        if total is not None and size==1:
            return total
        if attempt<7:
            backoff(attempt,deadline,testing)
    raise RuntimeError("unable to obtain authoritative byte range size")

def segment(url, folder, start, end, total, deadline, testing=False):
    part = folder/f"{start:012d}.part"
    temp = folder/f"{start:012d}.transfer"
    received = 0
    failures = 0
    attempts = 0
    while received < end-start+1:
        attempts += 1
        if attempts>24 or failures>=8 or time.monotonic()>=deadline:
            raise TimeoutError(f"segment incomplete at {start+received}")
        try:
            actual, size = fetch_range(url,start+received,end,temp,deadline,testing)
        except subprocess.TimeoutExpired:
            temp.unlink(missing_ok=True)
            actual,size=None,0
        if actual is not None and actual!=total:
            raise BadRange("source changed during download")
        if size:
            with part.open("ab") as out, temp.open("rb") as src:
                shutil.copyfileobj(src,out,262144)
            received += size
            failures=0
            if received<end-start+1:
                print(f"Resuming verified segment at byte {start+received}",flush=True)
        else:
            failures += 1
            backoff(failures-1,deadline,testing)
        temp.unlink(missing_ok=True)
    if part.stat().st_size!=end-start+1:
        raise BadRange("segment file size mismatch")
    return part

def digest(path, algorithm):
    h=hashlib.new(algorithm,usedforsecurity=False)
    with path.open("rb") as f:
        for data in iter(lambda:f.read(1024*1024),b""):
            h.update(data)
    return h.hexdigest()

def assemble(url, output, folder, expected, deadline, chunk=CHUNK, testing=False):
    total=probe(url,folder,deadline,testing)
    ranges=[(i,min(i+chunk-1,total-1)) for i in range(0,total,chunk)]
    print(f"Range plan: {output.name}, {total} bytes, {len(ranges)} segments",flush=True)
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
        futures=[pool.submit(segment,url,folder,a,b,total,deadline,testing) for a,b in ranges]
        parts=[f.result() for f in futures]
    assembled=folder/"assembled.pbf"
    with assembled.open("wb") as out:
        for part in parts:
            with part.open("rb") as src:
                shutil.copyfileobj(src,out,262144)
    if assembled.stat().st_size!=total or digest(assembled,"md5")!=expected:
        raise SnapshotMismatch("assembled source length or publisher checksum mismatch")
    assembled.replace(output)
    return len(ranges)

def backoff(attempt, deadline, testing=False):
    remain=deadline-time.monotonic()
    if remain<=1:
        raise TimeoutError("cartographic transfer deadline reached")
    delay=0.05 if testing else min(60, 2**min(attempt+2,6))
    time.sleep(min(delay,remain-1))

def checksum(url, deadline, testing=False):
    # A transient TCP/DNS/TLS/HTTP failure must not abort the complete build
    # on the first request. Retry only transport failures, never invalid MD5.
    proto="=http" if testing else "=https"
    for attempt in range(8):
        remain=deadline-time.monotonic()
        if remain<1:
            raise TimeoutError("checksum deadline reached")
        args=["curl","--fail","--silent","--show-error","--location",
              "--max-redirs","3","--proto",proto,"--proto-redir",proto,"--connect-timeout","20",
              "--max-time",str(min(45,max(1,int(remain)))),"--max-filesize","4096",url+".md5"]
        if testing:
            args[1:1]=["--noproxy","*"]
        try:
            raw=subprocess.check_output(args,timeout=min(50,max(2,remain+2)),text=True)
        except (subprocess.CalledProcessError,subprocess.TimeoutExpired) as exc:
            if isinstance(exc,subprocess.CalledProcessError) and exc.returncode not in (5,6,7,18,22,28,35,52,55,56):
                raise
            if attempt==7:
                raise RuntimeError("publisher checksum unavailable after bounded retries") from exc
            print(f"Publisher checksum transport retry {attempt+1}/7",flush=True)
            backoff(attempt,deadline,testing)
            continue
        values=raw.split()
        if not values or not re.fullmatch(r"[a-fA-F0-9]{32}",values[0]):
            raise ValueError("publisher checksum missing or invalid")
        return values[0].lower()
    raise RuntimeError("publisher checksum unavailable")

STATES=("new-hampshire","massachusetts")
MAX_SNAPSHOT_AGE_DAYS=14

class SnapshotLinks(html.parser.HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.links=[]
    def handle_starttag(self,tag,attrs):
        if tag=="a":
            self.links.extend(value for key,value in attrs if key=="href" and value)

def official_url(url):
    p=urllib.parse.urlsplit(url)
    return (p.scheme=="https" and p.hostname in ("download.geofabrik.de","download-ssl.geofabrik.de")
            and p.netloc==p.hostname and not p.query and not p.fragment
            and p.path.startswith("/north-america/us/") and "%" not in p.path
            and not any(x in (".","..") for x in p.path.split("/")))

def snapshot_candidates(state,document,index_url,today):
    if state not in STATES or not official_url(index_url):
        raise ValueError("invalid regional publisher index")
    parser=SnapshotLinks()
    parser.feed(document)
    files={}
    pattern=re.compile(r"^"+re.escape(state)+r"-(\d{6})\.osm\.pbf(\.md5)?$")
    for href in parser.links:
        candidate=urllib.parse.urljoin(index_url,href)
        if not official_url(candidate):
            continue
        p=urllib.parse.urlsplit(candidate)
        name=p.path.rsplit("/",1)[-1]
        m=pattern.fullmatch(name)
        if not m:
            continue
        if p.path not in ("/north-america/us/"+name,"/north-america/us/"+state+"/"+name):
            continue
        try:
            day=datetime.date(2000+int(m[1][:2]),int(m[1][2:4]),int(m[1][4:6]))
        except ValueError:
            continue
        if not 1<=(today-day).days<=MAX_SNAPSHOT_AGE_DAYS:
            continue
        files.setdefault(m[1],set()).add(candidate)
    result={}
    for date,links in files.items():
        # Both dated PBF and its exact sidecar must be present in the index.
        matching=sorted(u for u in links if u.endswith(".osm.pbf") and u+".md5" in links)
        if matching:
            # Prefer the direct regional subdirectory when advertised.
            result[date]=max(matching,key=lambda u:(("/"+state+"/") in urllib.parse.urlsplit(u).path,u))
    return result

# The publisher documents dated filenames. Query the small sidecars directly:
# a regional HTML index is neither needed nor trusted as download evidence.
def direct_sidecar(url,deadline,testing=False):
    if not testing and not official_url(url):
        raise ValueError("untrusted dated publisher URL")
    remain=deadline-time.monotonic()
    if remain<1:
        return None
    proto="=http" if testing else "=https"
    args=["curl","--fail","--silent","--show-error","--location",
          "--max-redirs","3","--proto",proto,"--proto-redir",proto,
          "--connect-timeout","10","--max-time",str(min(2 if testing else 30,max(1,int(remain)))),
          "--max-filesize","4096","--write-out","\n%{http_code}\n%{url_effective}",url+".md5"]
    if testing:
        args[1:1]=["--noproxy","*"]
    try:
        result=subprocess.run(args,capture_output=True,text=True,timeout=min(35,max(2,remain+2)))
    except subprocess.TimeoutExpired:
        return None
    body,sep,effective=result.stdout.rpartition("\n")
    raw,sep2,status=body.rpartition("\n")
    if result.returncode!=0:
        if result.returncode in TRANSIENT_CURL or (result.returncode==22 and status in ("404","410","408","429","500","502","503","504")):
            print(f"Dated sidecar unavailable: {urllib.parse.urlsplit(url).path} HTTP {status or 'unknown'} curl {result.returncode}",flush=True)
            return None
        raise RuntimeError(f"dated publisher checksum transport rejected: curl {result.returncode}")
    if not sep or not sep2 or status!="200" or (not testing and not official_url(effective)):
        raise ValueError("invalid dated publisher checksum response")
    expected_name=urllib.parse.urlsplit(url).path.rsplit("/",1)[-1]
    match=re.fullmatch(r"([a-fA-F0-9]{32})[ \t]+\*?([^\r\n]+)",raw.strip())
    if not match or match[2].removeprefix("./")!=expected_name or len(raw)>4096:
        raise ValueError("dated publisher checksum does not identify the requested file")
    return match[1].lower()

def dated_urls(state,version):
    if state not in STATES or not re.fullmatch(r"\d{6}",version):
        raise ValueError("invalid regional snapshot identifier")
    name=state+"-"+version+".osm.pbf"
    # Nested public paths are the actual links advertised by Geofabrik.
    # Its original flat URLs remain a transport fallback, never a mutable alias.
    return [BASE+state+"/"+name,BASE+name]

def discover_direct(state,version,deadline,testing=False,urls=None):
    for url in (urls if urls is not None else dated_urls(state,version)):
        expected=direct_sidecar(url,deadline,testing)
        if expected is not None:
            return url,expected
    return None

def common_direct_snapshot(today,deadline,discover=discover_direct):
    # Two dates at a time, at most four sidecar requests concurrently.
    # A successful pair must use the same date, not merely two valid files.
    versions=[(today-datetime.timedelta(days=i)).strftime("%y%m%d")
              for i in range(1,MAX_SNAPSHOT_AGE_DAYS+1)]
    for start in range(0,len(versions),2):
        if time.monotonic()>=deadline:
            break
        batch=versions[start:start+2]
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
            tasks={(state,v):pool.submit(discover,state,v,deadline)
                   for v in batch for state in STATES}
            results={key:future.result() for key,future in tasks.items()}
        for v in batch:
            if all(results[state,v] is not None for state in STATES):
                return v,{state:results[state,v] for state in STATES}
    raise RuntimeError("no common dated publisher checksum pair available within discovery deadline")

def choose_snapshot(candidates):
    common=set.intersection(*(set(candidates[s]) for s in STATES))
    if not common:
        raise RuntimeError("no recent common dated snapshot with both publisher checksums")
    version=max(common)
    return version,{s:candidates[s][version] for s in STATES}

def download_snapshot(url,output,expected,deadline,testing=False):
    # A mismatch is never accepted. One complete clean retry is allowed.
    # Never mix bytes from a failed assembly, or silently update its hash.
    for attempt in range(2):
        try:
            with tempfile.TemporaryDirectory(prefix=output.stem+"-",dir=output.parent) as tmp:
                count=assemble(url,output,pathlib.Path(tmp),expected,deadline,testing=testing)
        except SnapshotMismatch:
            output.unlink(missing_ok=True)
            if attempt==1:
                raise
            if checksum(url,deadline,testing)!=expected:
                raise ValueError("frozen publisher checksum changed; refusing snapshot")
            print("Snapshot checksum mismatch; retry entire frozen version from empty files",flush=True)
            backoff(attempt,deadline,testing)
            continue
        try:
            if checksum(url,deadline,testing)!=expected:
                raise ValueError("publisher checksum changed during transfer")
        except BaseException:
            output.unlink(missing_ok=True)
            raise
        return count
    raise RuntimeError("snapshot recovery exhausted")

def download_state(state,url,expected):
    # Freeze the exact sidecar already obtained during discovery. Reconfirm
    # before download; never substitute a different publisher checksum.
    if checksum(url,DEADLINE)!=expected:
        raise ValueError("publisher checksum changed after snapshot selection")
    output=ROOT/(state+".osm.pbf")
    print(f"Frozen source {state}: {url}, publisher MD5 {expected}",flush=True)
    count=download_snapshot(url,output,expected,DEADLINE)
    print(f"OSM source {url} sha256 {digest(output,'sha256')}",flush=True)
    print(f"Verified {state}: {count} segments, publisher MD5 {expected}, {output.stat().st_size} bytes",flush=True)

# The cache contains public, fully verified PBFs only, never customer data,
# credentials, application builds, routing graph binaries or test results.
CACHE_SCHEMA=1
CACHE_DIR_NAME="lirocha-routing-pbf-v1"

def configured_cache():
    raw=os.environ.get("LR_ROUTING_CACHE_DIR","")
    if not raw:
        return None
    runner=os.environ.get("RUNNER_TEMP","")
    if os.environ.get("GITHUB_EVENT_NAME")!="push" or not runner:
        raise RuntimeError("routing cache is restricted to trusted push CI")
    root=pathlib.Path(runner).resolve()/CACHE_DIR_NAME
    configured=pathlib.Path(raw)
    if configured!=root or root.is_symlink():
        raise ValueError("invalid routing cache root")
    root.mkdir(mode=0o700,exist_ok=True)
    if not root.is_dir() or root.resolve()!=root:
        raise ValueError("unsafe routing cache root")
    return root

def valid_version(version,today):
    if type(version) is not str or not re.fullmatch(r"\d{6}",version):
        return False
    try:
        date=datetime.date(2000+int(version[:2]),int(version[2:4]),int(version[4:]))
    except ValueError:
        return False
    return 1<=(today-date).days<=MAX_SNAPSHOT_AGE_DAYS

def validate_cache(folder,state,today):
    if state not in STATES:
        raise ValueError("unknown cached region")
    if folder.is_symlink() or not folder.is_dir():
        raise ValueError("invalid cached directory")
    payload=folder/(state+".osm.pbf")
    manifest=folder/"manifest.json"
    if {x.name for x in folder.iterdir()}!={payload.name,manifest.name}:
        raise ValueError("unexpected cached files")
    for f in (payload,manifest):
        if f.is_symlink() or not f.is_file():
            raise ValueError("cache must contain regular files")
    if not 0<manifest.stat().st_size<=4096:
        raise ValueError("invalid cached manifest size")
    data=json.loads(manifest.read_text(encoding="utf-8"))
    if type(data) is not dict or set(data)!={"schema","state","version","url","bytes","md5","sha256"}:
        raise ValueError("invalid cached manifest fields")
    if type(data["schema"]) is not int or data["schema"]!=CACHE_SCHEMA or data["state"]!=state:
        raise ValueError("cached schema/region mismatch")
    if not valid_version(data["version"],today):
        raise ValueError("cached map date expired or invalid")
    if type(data["url"]) is not str or data["url"] not in dated_urls(state,data["version"]):
        raise ValueError("cached map source mismatch")
    if type(data["bytes"]) is not int or not 0<data["bytes"]<=MAX_BYTES or payload.stat().st_size!=data["bytes"]:
        raise ValueError("cached map length mismatch")
    for alg,n in (("md5",32),("sha256",64)):
        expected=data[alg]
        if type(expected) is not str or not re.fullmatch(r"[a-f0-9]{"+str(n)+r"}",expected):
            raise ValueError("invalid cached digest")
        if digest(payload,alg)!=expected:
            raise ValueError("cached "+alg+" mismatch")
    return data

def load_cache(root,today):
    found={}
    if root is None:
        return found
    for state in STATES:
        folder=root/state
        if not folder.exists() and not folder.is_symlink():
            continue
        try:
            found[state]=validate_cache(folder,state,today)
            print(f"Verified GitHub cache {state} snapshot {found[state]['version']}",flush=True)
        except (ValueError,OSError,UnicodeError,RecursionError):
            print(f"Rejected invalid or expired GitHub cache for {state}; fresh source required",flush=True)
    return found

def cached_or_direct(today,deadline,cached,discover=discover_direct):
    # Prefer the newest usable cached date. If only one state is cached, the
    # other must have a fresh official sidecar for exactly the same date.
    for version in sorted({m["version"] for m in cached.values()},reverse=True):
        sources={}
        for state in STATES:
            m=cached.get(state)
            if m is not None and m["version"]==version:
                sources[state]=(m["url"],m["md5"],True)
            else:
                remote=discover(state,version,deadline)
                if remote is None:
                    break
                sources[state]=(*remote,False)
        if len(sources)==len(STATES):
            return version,sources
    version,pair=common_direct_snapshot(today,deadline,discover)
    return version,{state:(url,expected,False) for state,(url,expected) in pair.items()}

def materialize_cache(root,state,today,expected,output):
    folder=root/state
    data=validate_cache(folder,state,today)
    if data!=expected:
        raise ValueError("cache changed after validation")
    try:
        shutil.copyfile(folder/(state+".osm.pbf"),output)
        if output.stat().st_size!=data["bytes"] or digest(output,"md5")!=data["md5"] or digest(output,"sha256")!=data["sha256"]:
            raise ValueError("copied cache failed verification")
    except BaseException:
        output.unlink(missing_ok=True)
        raise
    print(f"OSM source {data['url']} sha256 {data['sha256']}",flush=True)
    print(f"Verified {state}: cached snapshot {data['version']}, publisher MD5 {data['md5']}, {data['bytes']} bytes",flush=True)

def publish_cache(root,state,version,url,expected,output,today):
    if root is None:
        return False
    # Called only after fresh transfer AND final publisher checksum verification.
    # Publish atomically from an isolated sibling directory.
    with tempfile.TemporaryDirectory(prefix="verified-",dir=root) as tmp:
        stage=pathlib.Path(tmp)/"entry"
        stage.mkdir(mode=0o700)
        payload=stage/(state+".osm.pbf")
        shutil.copyfile(output,payload)
        data={"schema":CACHE_SCHEMA,"state":state,"version":version,"url":url,
              "bytes":output.stat().st_size,"md5":expected,"sha256":digest(output,"sha256")}
        (stage/"manifest.json").write_text(json.dumps(data,sort_keys=True)+"\n",encoding="utf-8")
        validate_cache(stage,state,today)
        target=root/state
        if target.is_symlink() or (target.exists() and not target.is_dir()):
            target.unlink()
        elif target.exists():
            shutil.rmtree(target)
        stage.replace(target)
    print(f"Published verified GitHub cache candidate for {state}",flush=True)
    return True

def prepare_state(state,source,version,root,cached,today):
    url,expected,reuse=source
    output=ROOT/(state+".osm.pbf")
    if reuse:
        materialize_cache(root,state,today,cached[state],output)
        return False
    download_state(state,url,expected)
    return publish_cache(root,state,version,url,expected,output,today)

def self_test():
    # Deterministic local HTTP fixture exercises a real interrupted transfer,
    # exact resume offset, corrupt checksum and invalid range rejection.
    payload=bytes(range(256))*512
    interrupted=set()
    resumed=set()
    checksum_attempts=[]
    redirect_attempts=[]
    recovery_attempts=[]
    lock=threading.Lock()
    class Handler(http.server.BaseHTTPRequestHandler):
        def log_message(self,*args):
            pass
        def do_GET(self):
            if self.path=="/checksum.md5":
                with lock:
                    checksum_attempts.append(1)
                    count=len(checksum_attempts)
                if count<=2:
                    self.send_error(503);return
                value=(hashlib.md5(payload,usedforsecurity=False).hexdigest()+"  fixture.pbf\n").encode()
                self.send_response(200)
                self.send_header("Content-Length",str(len(value)))
                self.end_headers()
                self.wfile.write(value)
                return
            if self.path in ("/snapshot.md5","/snapshot-changed.md5"):
                # Stable sidecar; the changed fixture reports an incompatible hash.
                value=((hashlib.md5(payload,usedforsecurity=False).hexdigest() if self.path=="/snapshot.md5" else "0"*32)+"  fixture.pbf\n").encode()
                self.send_response(200)
                self.send_header("Content-Length",str(len(value)))
                self.end_headers()
                self.wfile.write(value)
                return
            if self.path.startswith("/direct/") and self.path.endswith(".md5"):
                name=self.path.rsplit("/",1)[-1][:-4]
                # Both regions available on older date, only NH on newest.
                if name=="massachusetts-261201.osm.pbf":
                    self.send_error(404);return
                if name=="wrong-name.osm.pbf":
                    name="other.osm.pbf"
                value=(hashlib.md5(payload,usedforsecurity=False).hexdigest()+"  "+name+"\n").encode()
                self.send_response(200)
                self.send_header("Content-Length",str(len(value)))
                self.end_headers()
                self.wfile.write(value)
                return
            if self.path=="/invalid.md5":
                value=b"not-a-checksum"
                self.send_response(200)
                self.send_header("Content-Length",str(len(value)))
                self.end_headers()
                self.wfile.write(value)
                return
            if self.path in ("/redirect","/redirect-interrupted","/redirect-loop","/redirect-terminal"):
                body=b"x"*2048
                target="/good"
                if self.path=="/redirect-interrupted":
                    with lock:
                        redirect_attempts.append(1)
                        if len(redirect_attempts)==1:
                            target="/redirect-stall"
                elif self.path=="/redirect-loop":
                    target="/redirect-loop"
                self.send_response(301)
                if self.path!="/redirect-terminal":
                    self.send_header("Location",target)
                self.send_header("Content-Length",str(len(body)))
                self.end_headers()
                self.wfile.write(body)
                return
            if self.path=="/redirect-stall":
                # The redirected connection stalls before any final headers.
                # Local-only curl timeout is two seconds; no external network.
                time.sleep(3)
                self.close_connection=True
                return
            if self.path=="/range-ignored":
                self.send_response(200)
                self.send_header("Content-Length","1")
                self.end_headers()
                self.wfile.write(b"x")
                return
            match=re.fullmatch(r"bytes=(\d+)-(\d+)",self.headers.get("Range",""))
            if not match:
                self.send_error(400);return
            start,end=map(int,match.groups())
            if start>end or end>=len(payload):
                self.send_error(416);return
            self.send_response(206)
            self.send_header("Content-Range",f"bytes {start+1 if self.path=='/bad' else start}-{end}/{len(payload)}")
            self.send_header("Content-Length",str(end-start+1))
            self.end_headers()
            with lock:
                cut=(self.path=="/good" and start==0 and end>0 and start not in interrupted)
                if cut:
                    interrupted.add(start)
                if start==8192:
                    resumed.add(start)
            if cut:
                self.wfile.write(payload[start:start+8192])
                self.wfile.flush()
                self.connection.shutdown(socket.SHUT_WR)
            else:
                data=payload[start:end+1]
                if self.path in ("/snapshot","/snapshot-changed") and start==0 and end>0:
                    with lock:
                        recovery_attempts.append(self.path)
                        corrupt=recovery_attempts.count(self.path)==1
                    if corrupt:
                        data=bytes([data[0]^1])+data[1:]
                self.wfile.write(data)
    server=http.server.ThreadingHTTPServer(("127.0.0.1",0),Handler)
    worker=threading.Thread(target=server.serve_forever,daemon=True)
    worker.start()
    try:
        url=f"http://127.0.0.1:{server.server_port}"
        assert checksum(url+"/checksum",time.monotonic()+20,True)==hashlib.md5(payload,usedforsecurity=False).hexdigest()
        assert len(checksum_attempts)==3
        print("Publisher checksum transient HTTP failure/recovery: PASS",flush=True)
        day=datetime.date(2026,12,2)
        def index_fixture(state):
            return "".join('<a href="'+state+"-"+d+'.osm.pbf'+suffix+'">x</a>'
                           for d in ("261129","261130","261201","261202","260101") for suffix in ("",".md5"))
        candidates={}
        for state in STATES:
            html=index_fixture(state)
            if state=="massachusetts":
                html=html.replace(state+"-261201.osm.pbf.md5","absent")
            html+='<a href="https://untrusted.invalid/north-america/us/'+state+'-261201.osm.pbf.md5">x</a>'
            candidates[state]=snapshot_candidates(state,html,BASE+state+"/index.html",day)
            assert "261202" not in candidates[state] and "260101" not in candidates[state]
        version,urls=choose_snapshot(candidates)
        assert version=="261130" and all(u.endswith("-261130.osm.pbf") for u in urls.values())
        try:
            choose_snapshot({"new-hampshire":{"261130":"a"},"massachusetts":{"261129":"b"}})
        except RuntimeError:
            print("Common dated snapshot selection and missing pair rejection: PASS",flush=True)
        else:
            raise AssertionError("unpaired snapshots accepted")
        def local_discovery(state,version,deadline):
            return discover_direct(state,version,deadline,True,
                [url+"/direct/"+state+"-"+version+".osm.pbf"])
        direct_version,direct_files=common_direct_snapshot(day,time.monotonic()+10,local_discovery)
        assert direct_version=="261130" and all(v[0].endswith("-261130.osm.pbf") and
            v[1]==hashlib.md5(payload,usedforsecurity=False).hexdigest() for v in direct_files.values())
        assert dated_urls("massachusetts","261130")[0]==BASE+"massachusetts/massachusetts-261130.osm.pbf"
        print("Direct dated sidecar discovery without HTML index: PASS",flush=True)
        try:
            direct_sidecar(url+"/direct/wrong-name.osm.pbf",time.monotonic()+10,True)
        except ValueError:
            print("Direct dated sidecar wrong filename rejection: PASS",flush=True)
        else:
            raise AssertionError("unrelated dated checksum accepted")

        try:
            checksum(url+"/invalid",time.monotonic()+10,True)
        except ValueError:
            print("Publisher checksum invalid response rejection: PASS",flush=True)
        else:
            raise AssertionError("invalid publisher checksum accepted")
        with tempfile.TemporaryDirectory(dir=ROOT) as tmp:
            root=pathlib.Path(tmp)
            cache=root/"cache";cache.mkdir()
            local_map=root/"cached-source.pbf";local_map.write_bytes(payload)
            expected=hashlib.md5(payload,usedforsecurity=False).hexdigest()
            for state in STATES:
                assert publish_cache(cache,state,"261130",dated_urls(state,"261130")[0],expected,local_map,day)
            found=load_cache(cache,day)
            def no_network(*args):
                raise AssertionError("complete valid cached pair called publisher")
            cached_version,cached_pair=cached_or_direct(day,time.monotonic()+10,found,no_network)
            assert cached_version=="261130" and all(v[2] for v in cached_pair.values())
            copied=root/"copied.pbf"
            materialize_cache(cache,"new-hampshire",day,found["new-hampshire"],copied)
            assert copied.read_bytes()==payload
            print("Verified complete cached pair reused offline with both digests: PASS",flush=True)
            # A corrupt state cannot be reused, but the other verified state
            # can survive the failed run and pair with the same remote date.
            badmap=cache/"massachusetts"/"massachusetts.osm.pbf"
            badmap.write_bytes(bytes([payload[0]^1])+payload[1:])
            found=load_cache(cache,day)
            assert set(found)=={"new-hampshire"}
            calls=[]
            def matching_remote(state,version,deadline):
                calls.append((state,version))
                return dated_urls(state,version)[0],expected
            same_version,partial_pair=cached_or_direct(day,time.monotonic()+10,found,matching_remote)
            assert same_version=="261130" and partial_pair["new-hampshire"][2] and not partial_pair["massachusetts"][2]
            assert calls==[("massachusetts","261130")]
            print("Corrupt cache rejected and independently verified state retained: PASS",flush=True)
            assert not load_cache(cache,day+datetime.timedelta(days=15))
            extra=cache/"new-hampshire"/"unexpected";extra.write_text("x")
            assert not load_cache(cache,day)
            extra.unlink()
            local=cache/"new-hampshire"/"new-hampshire.osm.pbf"
            local.unlink();local.symlink_to(local_map)
            assert not load_cache(cache,day)
            print("Expired, extra-file and symlink caches rejected: PASS",flush=True)
            output=root/"fixture.pbf"
            parts=root/"parts";parts.mkdir()
            count=assemble(url+"/good",output,parts,hashlib.md5(payload,usedforsecurity=False).hexdigest(),time.monotonic()+60,32768,True)
            assert count==4 and output.read_bytes()==payload and 8192 in resumed
            print("Segmented downloader interrupted transfer and resume: PASS",flush=True)
            redirect=root/"redirect";redirect.mkdir()
            assert probe(url+"/redirect",redirect,time.monotonic()+10,True)==len(payload)
            print("Segmented downloader redirect with nonempty body: PASS",flush=True)
            frozen=root/"frozen.pbf"
            expected=hashlib.md5(payload,usedforsecurity=False).hexdigest()
            assert download_snapshot(url+"/snapshot",frozen,expected,time.monotonic()+30,True)==1
            assert frozen.read_bytes()==payload and recovery_attempts.count("/snapshot")==2
            print("Frozen snapshot mismatch clean retry and exact checksum: PASS",flush=True)
            changed=root/"changed.pbf"
            try:
                download_snapshot(url+"/snapshot-changed",changed,expected,time.monotonic()+30,True)
            except ValueError:
                assert not changed.exists() and recovery_attempts.count("/snapshot-changed")==1
                print("Frozen snapshot changed sidecar rejection: PASS",flush=True)
            else:
                raise AssertionError("changed publisher checksum accepted")

            recovery=root/"redirect-recovery";recovery.mkdir()
            abandoned=recovery/"abandoned.part"
            assert fetch_range(url+"/redirect-interrupted",0,0,abandoned,time.monotonic()+10,True)==(None,0)
            assert not abandoned.exists() and len(redirect_attempts)==1
            assert probe(url+"/redirect-interrupted",recovery,time.monotonic()+10,True)==len(payload)
            assert len(redirect_attempts)==2 and (recovery/"probe.part").read_bytes()==payload[:1]
            print("Interrupted redirect recovery discards unverified body: PASS",flush=True)
            for fixture in ("redirect-terminal","redirect-loop","range-ignored"):
                rejected=root/fixture;rejected.mkdir()
                target=rejected/"rejected.part"
                try:
                    fetch_range(url+"/"+fixture,0,0,target,time.monotonic()+10,True)
                except BadRange:
                    assert not target.exists()
                    print(f"Segmented downloader {fixture} rejection: PASS",flush=True)
                else:
                    raise AssertionError(f"invalid response accepted: {fixture}")
            bad=root/"bad";bad.mkdir()
            try:
                probe(url+"/bad",bad,time.monotonic()+10,True)
            except BadRange:
                print("Segmented downloader invalid range rejection: PASS",flush=True)
            else:
                raise AssertionError("invalid range accepted")
            corrupt=root/"corrupt";corrupt.mkdir()
            try:
                assemble(url+"/good",root/"corrupt.pbf",corrupt,"0"*32,time.monotonic()+30,32768,True)
            except ValueError:
                assert not (root/"corrupt.pbf").exists()
                print("Segmented downloader checksum mismatch rejection: PASS",flush=True)
            else:
                raise AssertionError("invalid checksum accepted")
    finally:
        server.shutdown()
        server.server_close()
        worker.join()

self_test()
# Cache is enabled only for trusted GitHub push events. Every reused file
# must match its originally verified publisher MD5 and stored SHA256.
today=datetime.datetime.now(datetime.timezone.utc).date()
cache_root=configured_cache()
cached=load_cache(cache_root,today)
version,sources=cached_or_direct(today,min(DEADLINE,time.monotonic()+6*60),cached)
print(f"Common dated Geofabrik snapshot: {version}",flush=True)
# Both states must fully verify before graph generation. Independent cache
# candidates may be saved even when the other state or a later test fails.
failures=[]
with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
    pending={pool.submit(prepare_state,state,sources[state],version,cache_root,cached,today):state for state in STATES}
    for future in concurrent.futures.as_completed(pending):
        state=pending[future]
        try:
            fresh=future.result()
            if fresh:
                flag="LR_ROUTING_CACHE_NH_READY" if state=="new-hampshire" else "LR_ROUTING_CACHE_MA_READY"
                with open(os.environ["GITHUB_ENV"],"a",encoding="utf-8") as f:
                    f.write(flag+"=1\n")
        except Exception as exc:
            failures.append(exc)
            print(f"Regional preparation failed for {state}: {type(exc).__name__}",flush=True)
if failures:
    raise failures[0]
PY
for state in new-hampshire massachusetts; do
  osmium fileinfo "$dir/$state.osm.pbf"
done
osmium merge "$dir/new-hampshire.osm.pbf" "$dir/massachusetts.osm.pbf" -o "$dir/region.osm.pbf"
sha256sum "$dir/region.osm.pbf"
# The actual regional graph, not a mocked service.
run(){ docker run --rm --network none --cap-drop ALL --security-opt no-new-privileges --user "$(id -u):$(id -g)" -v "$dir:/data" "$image" "$@"; }
run osrm-extract -t 2 -p /opt/car.lua /data/region.osm.pbf
run osrm-partition -t 2 /data/region.osrm
run osrm-customize -t 2 /data/region.osrm
# Deterministic directional test graph, processed by the same engine/profile.
cat > "$dir/fixture.osm" <<'OSM'
<osm version="0.6" generator="LiRochaSyntheticTest">
 <node id="1" lat="43.0000" lon="-71.0000" version="1"/>
 <node id="2" lat="43.0000" lon="-70.9900" version="1"/>
 <node id="3" lat="43.0100" lon="-70.9900" version="1"/>
 <node id="4" lat="43.0100" lon="-71.0000" version="1"/>
 <way id="10" version="1"><nd ref="1"/><nd ref="2"/><nd ref="3"/><nd ref="4"/><nd ref="1"/><tag k="highway" v="residential"/><tag k="oneway" v="yes"/><tag k="name" v="Synthetic loop"/></way>
</osm>
OSM
run osrm-extract -t 2 -p /opt/car.lua /data/fixture.osm
run osrm-partition -t 2 /data/fixture.osrm
run osrm-customize -t 2 /data/fixture.osrm
rm -f "$dir/"*.pbf "$dir/"*.md5 "$dir/fixture.osm"
chmod -R a+rX "$dir"
chmod a+rx "$dir"
echo 'OSRM regional and directional fixture graphs built'
