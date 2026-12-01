#!/usr/bin/env python3
"""H6 disposable loopback HTTP replica and deterministic process-kill harness."""
import hashlib
import http.client
import json
import mimetypes
import os
from pathlib import Path
import runpy
import shutil
import signal
import stat
import subprocess
import sys
import tempfile
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HERE=Path(__file__).resolve().parent
CONTROLLER=HERE.parent/"controller.py"
m=runpy.run_path(str(CONTROLLER))
Controller=m["Controller"]
PIN=m["PIN"]
digest=m["digest"]

def require(ok,message):
    if not ok:
        raise AssertionError(message)

def snapshot(site):
    result={}
    for p in sorted(site.rglob("*")):
        name=p.relative_to(site).as_posix()
        s=p.lstat()
        require(not p.is_symlink(),"Unexpected symlink in replica")
        if p.is_dir():
            result[name]={"type":"directory","mode":stat.S_IMODE(s.st_mode)}
        else:
            require(stat.S_ISREG(s.st_mode),"Unexpected special file")
            b=p.read_bytes()
            result[name]={"type":"file","mode":stat.S_IMODE(s.st_mode),"bytes":len(b),"sha256":digest(b)}
    return result

class Lab:
    def __init__(self):
        self.tmp=tempfile.TemporaryDirectory(prefix="lirocha-home-h5-h6-",dir=os.environ["RUNNER_TEMP"])
        self.root=Path(self.tmp.name)
        self.site=self.root/"site"
        self.state=self.root/"state"
        for name in ("site","state","incoming"):
            (self.root/name).mkdir(mode=0o700)
        for kind in ("static","quote"):
            shutil.copytree(Path(os.environ["H5_PINNED_PACKAGES"])/kind,self.root/"incoming"/kind)
        self.old={
            "index.html":b'<!doctype html><html lang="en"><head><title>Synthetic previous Home</title><link rel="stylesheet" href="/assets/index-OLD00001.css"></head><body><main>Previous Home fixture</main><script src="/assets/index-OLD00001.js"></script></body></html>',
            "assets/index-OLD00001.css":b"body{color:#123}",
            "assets/index-OLD00001.js":b"document.documentElement.dataset.fixture='old';",
            "logo.jpg":b"synthetic previous logo",
            "send-quote.php":b"<?php /* synthetic previous endpoint, never served or executed */",
            "api/keep.txt":b"private canary",
            ".env":b"SYNTHETIC_PRIVATE_CANARY",
        }
        for name,data in self.old.items():
            p=self.site/name
            p.parent.mkdir(parents=True,exist_ok=True)
            p.write_bytes(data)
            p.chmod(0o640 if name=="send-quote.php" else 0o600 if name==".env" else 0o644)
        self.c=Controller(self.root)
        self.candidate=self.c.package("static")
        self.quote=self.c.package("quote")
        self.before=snapshot(self.site)
        self.checks=0
        self.kills=0
        self.timings=[]
        self.phases=[]
        self.public=(set(self.old)|set(self.candidate))-{"send-quote.php","api/keep.txt",".env"}
        lab=self
        class Handler(BaseHTTPRequestHandler):
            def log_message(self,*args):
                pass
            def do_GET(self):
                path="index.html" if self.path=="/" else self.path.removeprefix("/")
                if path=="send-quote.php":
                    self.send_response(405)
                    self.send_header("Content-Type","application/json")
                    self.end_headers()
                    self.wfile.write(b'{"success":false}')
                    return
                if path not in lab.public:
                    self.send_error(404)
                    return
                p=lab.site/path
                if not p.is_file() or p.is_symlink():
                    self.send_error(404)
                    return
                data=p.read_bytes()
                self.send_response(200)
                self.send_header("Content-Type",mimetypes.guess_type(path)[0] or "application/octet-stream")
                self.send_header("Content-Length",str(len(data)))
                self.end_headers()
                self.wfile.write(data)
        self.server=ThreadingHTTPServer(("127.0.0.1",0),Handler)
        self.thread=threading.Thread(target=self.server.serve_forever,kwargs={"poll_interval":0.05},daemon=True)
        self.thread.start()

    def close(self):
        self.server.shutdown()
        self.server.server_close()
        self.thread.join(timeout=2)
        self.tmp.cleanup()

    def request(self,path,status,data=None):
        conn=http.client.HTTPConnection("127.0.0.1",self.server.server_port,timeout=5)
        try:
            conn.request("GET",path)
            response=conn.getresponse()
            body=response.read()
            require(response.status==status,f"HTTP {path}: {response.status}, expected {status}")
            if data is not None:
                require(digest(body)==digest(data),"HTTP content hash mismatch: "+path)
            if status==404:
                require(b"SYNTHETIC_PRIVATE_CANARY" not in body and b"private canary" not in body,"Private data exposed")
            self.checks+=1
        finally:
            conn.close()

    def public_health(self,version,phase,complete=True):
        files=self.candidate if version=="new" else self.old
        self.request("/",200,files["index.html"])
        for name,data in files.items():
            if name in self.public and name!="index.html" and (complete or name.endswith((".js",".css"))):
                self.request("/"+name,200,data)
        self.request("/send-quote.php",405,b'{"success":false}')
        for path in ("/.env","/api/keep.txt","/../state/active/journal.json","/assets/.h5-canary"):
            self.request(path,404)
        self.phases.append(phase)

    def restored(self):
        require(snapshot(self.site)==self.before,"Replica bytes, modes or directory inventory differ after rollback")
        require(not list(self.site.rglob(".h5-*")),"Public staging debris")
        self.public_health("old","restored")
        for name in set(self.candidate)-set(self.old):
            self.request("/"+name,404)
        stage=self.state/"active/staging"
        require(not stage.exists() or not list(stage.iterdir()),"Private staging debris not recovered")
        require(self.journal()["status"]=="rolled-back","Journal not recovered")

    def approval(self,kind="static"):
        return self.c.approval(self.c.plan(kind))

    def journal(self):
        return json.loads((self.state/"active/journal.json").read_bytes())

    def cli(self,action,approval,kind="static",ok=True):
        start=time.monotonic()
        result=subprocess.run([sys.executable,str(CONTROLLER),"--lab",str(self.root),action,"--kind",kind,"--approval",approval],capture_output=True,text=True,timeout=20)
        require((result.returncode==0)==ok,f"Unexpected {action} result: {result.returncode}\n{result.stderr[-1200:]}")
        self.timings.append({"action":action,"success":ok,"milliseconds":round((time.monotonic()-start)*1000,2)})
        return result

    def interrupt(self,action,approval,checkpoint,kind="static"):
        marker=self.root/"checkpoint.json"
        marker.unlink(missing_ok=True)
        with (self.root/"worker.log").open("wb") as log:
            process=subprocess.Popen([sys.executable,str(Path(__file__).resolve()),"worker",str(self.root),action,kind,approval,checkpoint],stdout=log,stderr=subprocess.STDOUT)
            try:
                deadline=time.monotonic()+15
                while not marker.exists():
                    require(process.poll() is None,"Worker exited before checkpoint: "+(self.root/"worker.log").read_text()[-1200:])
                    require(time.monotonic()<deadline,"Worker checkpoint timeout")
                    time.sleep(0.02)
                detail=json.loads(marker.read_bytes())
                require(detail["checkpoint"]==checkpoint,"Wrong checkpoint")
                require(process.poll() is None,"Worker not alive at checkpoint")
                os.kill(process.pid,signal.SIGKILL)
                require(process.wait(timeout=5)==-signal.SIGKILL,"Process was not killed")
                self.kills+=1
                self.phases.append("SIGKILL:"+checkpoint)
            finally:
                if process.poll() is None:
                    process.kill()
                    process.wait(timeout=5)

def worker(root,action,kind,approval,checkpoint):
    c=Controller(Path(root))
    marker=c.root/"checkpoint.json"
    def pause():
        # Publish marker atomically so the parent can read complete JSON.
        temp=marker.with_suffix(".tmp")
        temp.write_text(json.dumps({"checkpoint":checkpoint,"pid":os.getpid()}))
        os.replace(temp,marker)
        while True:
            time.sleep(1)
    original_event=c.event
    def event(name,**fields):
        original_event(name,**fields)
        path=fields.get("path")
        if (checkpoint=="preparing" and name=="preparing"
            or checkpoint=="backup-verified" and name=="backup-verified"
            or checkpoint=="before-index" and name=="file-verified" and path!="index.html"
            or checkpoint=="after-index" and name=="file-verified" and path=="index.html"
            or checkpoint=="quote-written" and name=="file-verified" and path=="send-quote.php"
            or checkpoint=="rollback-index" and name=="restored-file" and path=="index.html"):
            pause()
    c.event=event
    if checkpoint=="staged-before-replace":
        original_replace=os.replace
        def replace(src,dst,*args,**kwargs):
            if Path(dst).is_relative_to(c.site):
                require(Path(src).parent==c.stage,"Temporary file not confined to private staging")
                pause()
            return original_replace(src,dst,*args,**kwargs)
        os.replace=replace
    if action=="apply":
        c.apply(kind,approval)
    elif action=="rollback":
        c.rollback(approval)
    else:
        raise ValueError("Invalid worker action")
    raise RuntimeError("Expected checkpoint was not reached")

if __name__=="__main__":
    require(len(sys.argv)==7 and sys.argv[1]=="worker","Worker only; run test-recovery.py for the rehearsal")
    worker(*sys.argv[2:])
