#!/usr/bin/env python3
"""Home Deployment Controller v1.3 -- GitHub-hosted disposable LAB ONLY.

No production adapter, network access, service control, privilege change or
arbitrary target directory. This prototype must not be installed on a VPS.
"""
import argparse
import fcntl
import json
import os
from pathlib import Path
import runpy
import stat
import tempfile
import zipfile
from io import BytesIO
from contextlib import contextmanager

HERE=Path(__file__).resolve().parent
v=runpy.run_path(str(HERE.parents[1]/"scripts/verify-home-release.py"))
require,digest,json_bytes=v["require"],v["digest"],v["json_bytes"]
PIN=json.loads((HERE/"release-pin.json").read_bytes(),object_pairs_hook=v["unique_object"])
VERSION="1.3-lab"

def atomic(path,data,mode,stage=None):
    # Public writes stage privately on the same filesystem; a killed process
    # cannot leave a partially written temporary file in the served tree.
    fd,name=tempfile.mkstemp(prefix=".h5-",dir=stage or path.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data)
            os.fchmod(f.fileno(),mode)
            f.flush()
            os.fsync(f.fileno())
        os.replace(name,path)
        sync_dir(path.parent)
        if stage is not None:
            sync_dir(stage)
    finally:
        if os.path.exists(name):
            os.unlink(name)

def sync_dir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)

def safe_path(root,name):
    p=root
    for part in name.split("/"):
        require(part not in ("",".","..") and "\\" not in part,"Unsafe relative path")
        p=p/part
        require(not p.is_symlink(),"Symlink: "+name)
    return p

def file_state(path):
    if not path.exists():
        return None
    s=path.lstat()
    require(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.getuid(),"Unsafe destination file")
    mode=stat.S_IMODE(s.st_mode)
    require(mode in (0o644,0o640,0o600),"Unsupported destination mode")
    require(0<s.st_size<=v["LIMIT"],"Invalid file size")
    data=path.read_bytes()
    return {"sha256":digest(data),"bytes":len(data),"mode":mode}

def lab_root(root):
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("RUNNER_ENVIRONMENT")=="github-hosted","GitHub-hosted lab only")
    require(os.geteuid()!=0,"Root execution forbidden")
    base=Path(os.environ["RUNNER_TEMP"]).resolve(strict=True)
    root=Path(root)
    require(root.is_absolute() and root.parent==base and root.name.startswith("lirocha-home-h5-") and root.resolve(strict=True)==root,"Invalid disposable lab root")
    require(root.is_dir() and root.stat().st_uid==os.getuid() and stat.S_IMODE(root.stat().st_mode)==0o700,"Unsafe lab directory")
    for name in ("site","state","incoming"):
        d=safe_path(root,name)
        require(d.is_dir() and d.stat().st_uid==os.getuid() and stat.S_IMODE(d.stat().st_mode)==0o700,"Unsafe lab child: "+name)
    return root

class Controller:
    def __init__(self,root):
        self.root=lab_root(root)
        self.site=self.root/"site"
        self.state=self.root/"state"
        self.active=self.state/"active"
        self.audit=self.state/"audit.jsonl"
        self.stage=self.active/"staging"

    def event(self,event,**fields):
        data=json_bytes({"controller":VERSION,"event":event,**fields})
        # Append only sanitized operation metadata; never file content/customer data.
        fd=os.open(self.audit,os.O_WRONLY|os.O_CREAT|os.O_APPEND|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,"ab") as f:
            f.write(json.dumps(json.loads(data),sort_keys=True).encode()+b"\n")
            f.flush()
            os.fsync(f.fileno())

    @contextmanager
    def lock(self):
        fd=os.open(self.state/"lock",os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW,0o600)
        try:
            fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
            yield
        finally:
            os.close(fd)

    def stage_directory(self):
        path=safe_path(self.state,"active/staging")
        require(path.is_dir() and path.stat().st_uid==os.getuid() and stat.S_IMODE(path.stat().st_mode)==0o700,"Unsafe private staging")
        require(path.stat().st_dev==self.site.stat().st_dev,"Staging and site must share a filesystem")
        return path

    def clear_stage(self):
        if not self.stage.exists():
            require(not self.stage.is_symlink(),"Unsafe staging path")
            return
        path=self.stage_directory()
        for entry in path.iterdir():
            s=entry.lstat()
            require(entry.name.startswith(".h5-") and stat.S_ISREG(s.st_mode) and s.st_nlink==1 and s.st_uid==os.getuid(),"Unexpected staging entry")
        for entry in path.iterdir():
            entry.unlink()
        sync_dir(path)

    def package(self,kind):
        require(kind in PIN["packages"],"Invalid kind")
        pkg=safe_path(self.root,"incoming/"+kind)
        expected=PIN["packages"][kind]["archive_sha256"]
        manifest=v["verify"](pkg,kind,PIN["commit"],expected)
        # Read and recheck exact pinned archive bytes before parsing (no extractall).
        archive=safe_path(pkg,manifest["archive"]).read_bytes()
        require(digest(archive)==expected,"Archive changed after verification")
        with zipfile.ZipFile(BytesIO(archive)) as z:
            files={i.filename:z.read(i) for i in z.infolist()}
        for entry in manifest["files"]:
            require(digest(files[entry["path"]])==entry["sha256"],"Member changed")
        return files

    def plan(self,kind):
        files=self.package(kind)
        entries=[]
        missing=set()
        for name,data in sorted(files.items()):
            target=safe_path(self.site,name)
            for parent in target.parents:
                if parent==self.site:
                    break
                if parent.exists():
                    require(parent.is_dir() and parent.stat().st_uid==os.getuid(),"Unsafe destination parent")
                else:
                    missing.add(parent.relative_to(self.site).as_posix())
            before=file_state(target)
            if kind=="quote":
                require(before is not None,"Protected quote must already exist")
            mode=before["mode"] if before else 0o644
            entries.append({"path":name,"before":before,"after":{"sha256":digest(data),"bytes":len(data),"mode":mode}})
        require(any(e["before"] is not None for e in entries if e["path"] in ("index.html","send-quote.php")),"Existing site required")
        return {"schema":1,"controller":VERSION,"kind":kind,"commit":PIN["commit"],"archive_sha256":PIN["packages"][kind]["archive_sha256"],"files":entries,"missing_dirs":sorted(missing,key=lambda x:(x.count("/"),x))}

    def approval(self,plan):
        return "LAB-"+plan["kind"].upper()+"-"+digest(json_bytes(plan))

    def write_journal(self,journal):
        atomic(self.active/"journal.json",json_bytes(journal),0o600)

    def load_journal(self,approval):
        path=safe_path(self.state,"active/journal.json")
        require(path.is_file() and path.stat().st_size<=65536,"Missing or invalid journal")
        j=json.loads(path.read_bytes(),object_pairs_hook=v["unique_object"])
        require(set(j)=={"plan","approval","status"} and j["approval"]==approval==self.approval(j["plan"]),"Rollback approval mismatch")
        p=j["plan"]
        require(p["commit"]==PIN["commit"] and p["archive_sha256"]==PIN["packages"][p["kind"]]["archive_sha256"],"Journal release mismatch")
        v["allowed_names"](p["kind"],[e["path"] for e in p["files"]])
        require(j["status"] in ("preparing","prepared","applying","applied","rolling-back","rollback-failed","rolled-back"),"Invalid journal status")
        return j

    def check_backup(self,plan):
        saved={}
        for e in plan["files"]:
            name=e["path"]
            if e["before"] is not None:
                path=safe_path(self.active,"backup/"+name)
                require(path.is_file() and not path.is_symlink() and path.stat().st_size==e["before"]["bytes"],"Missing backup: "+name)
                b=path.read_bytes()
                require(digest(b)==e["before"]["sha256"],"Backup hash mismatch: "+name)
                saved[name]=b
        return saved

    def apply(self,kind,approval,*,fail_after=None):
        # Failure injection is a Python-only lab test hook, not a CLI option.
        with self.lock():
            require(not self.active.exists() and not self.active.is_symlink(),"Existing transaction: use authorized rollback")
            plan=self.plan(kind)
            require(approval==self.approval(plan),"Exact lab plan approval required")
            files=self.package(kind)
            require(all(digest(files[e["path"]])==e["after"]["sha256"] for e in plan["files"]),"Package changed")
            self.active.mkdir(mode=0o700)
            sync_dir(self.state)
            (self.active/"backup").mkdir(mode=0o700)
            self.stage.mkdir(mode=0o700)
            sync_dir(self.active)
            stage=self.stage_directory()
            j={"plan":plan,"approval":approval,"status":"preparing"}
            self.write_journal(j)
            self.event("preparing",kind=kind,approval=approval)
            # No site change until every old file is captured and verified.
            for e in plan["files"]:
                name=e["path"]
                target=safe_path(self.site,name)
                require(file_state(target)==e["before"],"Destination changed since plan")
                if e["before"] is not None:
                    saved=safe_path(self.active,"backup/"+name)
                    saved.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
                    atomic(saved,target.read_bytes(),0o600)
                    for parent in saved.parents:
                        sync_dir(parent)
                        if parent==self.active:
                            break
            self.check_backup(plan)
            j["status"]="prepared"
            self.write_journal(j)
            self.event("backup-verified",kind=kind,approval=approval)
            try:
                j["status"]="applying"
                self.write_journal(j)
                for name in plan["missing_dirs"]:
                    directory=safe_path(self.site,name)
                    directory.mkdir(mode=0o755)
                    sync_dir(directory.parent)
                # New hashed bundles/media before index. Old bundles are never pruned.
                order=sorted(plan["files"],key=lambda e:(e["path"]=="index.html",e["path"]))
                for i,e in enumerate(order,1):
                    target=safe_path(self.site,e["path"])
                    require(file_state(target)==e["before"],"Destination changed during apply")
                    if e["before"]!=e["after"]:
                        atomic(target,files[e["path"]],e["after"]["mode"],stage=stage)
                    require(file_state(target)==e["after"],"Post-write verification failed")
                    self.event("file-verified",kind=kind,path=e["path"],sha256=e["after"]["sha256"])
                    if fail_after==i:
                        raise RuntimeError("Injected lab failure")
                require(all(file_state(safe_path(self.site,e["path"]))==e["after"] for e in plan["files"]),"Final verification failed")
                self.clear_stage()
                j["status"]="applied"
                self.write_journal(j)
                self.event("applied",kind=kind,approval=approval)
                return plan
            except BaseException:
                self.event("apply-failed",kind=kind)
                self.restore(j)
                raise

    def restore(self,j):
        p=j["plan"]
        if j["status"]=="preparing":
            # No site mutation is permitted before verified backups + prepared journal.
            require(all(file_state(safe_path(self.site,e["path"]))==e["before"] for e in p["files"]),"Destination changed during preparation")
            require(all(not safe_path(self.site,n).exists() for n in p["missing_dirs"]),"Unexpected directory during preparation")
            self.clear_stage()
            j["status"]="rolled-back"
            self.write_journal(j)
            self.event("preparation-aborted",kind=p["kind"],approval=j["approval"])
            return
        if j["status"]=="rolled-back":
            require(all(file_state(safe_path(self.site,e["path"]))==e["before"] for e in p["files"]),"Destination changed after rollback")
            self.clear_stage()
            return
        saved=self.check_backup(p)
        # Refuse to overwrite third-party changes or corrupted backups.
        for e in p["files"]:
            now=file_state(safe_path(self.site,e["path"]))
            require(now==e["before"] or now==e["after"],"Unexpected destination change: "+e["path"])
        stage=self.stage_directory()
        self.clear_stage()
        j["status"]="rolling-back"
        self.write_journal(j)
        try:
            # Restore prior assets, then prior index, then remove only new files.
            for e in sorted(p["files"],key=lambda e:(e["path"]=="index.html",e["path"])):
                name=e["path"]
                target=safe_path(self.site,name)
                if e["before"] is not None and file_state(target)!=e["before"]:
                    atomic(target,saved[name],e["before"]["mode"],stage=stage)
                    self.event("restored-file",kind=p["kind"],path=name,sha256=e["before"]["sha256"])
            for e in p["files"]:
                target=safe_path(self.site,e["path"])
                if e["before"] is None and target.exists():
                    target.unlink()
                    sync_dir(target.parent)
            for name in reversed(p["missing_dirs"]):
                require(name in ("assets","assets/brand","assets/images"),"Unexpected journal directory")
                path=safe_path(self.site,name)
                if path.exists() and not any(path.iterdir()):
                    path.rmdir()
                    sync_dir(path.parent)
            require(all(file_state(safe_path(self.site,e["path"]))==e["before"] for e in p["files"]),"Rollback verification failed")
            self.clear_stage()
            j["status"]="rolled-back"
            self.write_journal(j)
            self.event("rolled-back",kind=p["kind"],approval=j["approval"])
        except BaseException:
            j["status"]="rollback-failed"
            self.write_journal(j)
            self.event("rollback-failed",kind=p["kind"])
            raise

    def rollback(self,approval):
        with self.lock():
            j=self.load_journal(approval)
            self.restore(j)

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--lab",type=Path,required=True)
    parser.add_argument("action",choices=("dry-run","apply","rollback"))
    parser.add_argument("--kind",choices=("static","quote"),default="static")
    parser.add_argument("--approval")
    args=parser.parse_args()
    c=Controller(args.lab)
    if args.action=="dry-run":
        p=c.plan(args.kind)
        print(json.dumps({"plan":p,"lab_approval":c.approval(p)},indent=2,sort_keys=True))
    elif args.action=="apply":
        c.apply(args.kind,args.approval)
    else:
        c.rollback(args.approval)
