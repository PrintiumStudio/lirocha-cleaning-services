#!/usr/bin/env python3
"""Package the tested build and separately reviewed quote source; never deploy."""
import argparse
from pathlib import Path
import runpy
import subprocess
import sys
import zipfile

ROOT=Path(__file__).resolve().parents[1]
v=runpy.run_path(str(ROOT/"scripts/verify-home-release.py"))
require,digest,json_bytes=v["require"],v["digest"],v["json_bytes"]

def git(*args):
    return subprocess.check_output(["git","-C",str(ROOT),*args])

def collect(dist,commit):
    require(v["COMMIT"].fullmatch(commit) and git("rev-parse","HEAD").decode().strip()==commit,"Checkout commit mismatch")
    require(dist.is_dir() and not dist.is_symlink(),"Missing dist")
    subprocess.run([sys.executable,str(ROOT/"scripts/check-release.py"),str(dist)],check=True)
    public={}
    for path in sorted(dist.rglob("*")):
        require(not path.is_symlink(),"Symlink in dist")
        name=path.relative_to(dist).as_posix()
        if path.is_dir():
            require(name in {"assets","assets/brand","assets/images"},"Unexpected directory")
            continue
        require(path.is_file() and 0<path.stat().st_size<=v["LIMIT"],"Unsafe build file")
        public[name]=path.read_bytes()
    v["validate_contents"]("static",public)
    for name in v["FIXED"]-{"index.html"}:
        require(public[name]==git("show",commit+":frontend-v3/public/"+name),"Public asset differs from Git: "+name)
    php=ROOT/"backend/public/send-quote.php"
    require(php.is_file() and not php.is_symlink() and 0<php.stat().st_size<=v["LIMIT"],"Unsafe quote source")
    quote={"send-quote.php":php.read_bytes()}
    require(quote["send-quote.php"]==git("show",commit+":backend/public/send-quote.php"),"Quote differs from Git")
    v["validate_contents"]("quote",quote)
    return {"static":public,"quote":quote}

def write_package(directory,kind,commit,contents):
    require(v["COMMIT"].fullmatch(commit),"Invalid commit")
    v["validate_contents"](kind,contents)
    directory.mkdir(parents=True,exist_ok=False)
    filename=v["ARCHIVES"][kind]
    archive=directory/filename
    with zipfile.ZipFile(archive,"w",compression=zipfile.ZIP_STORED) as z:
        for name,data in sorted(contents.items()):
            info=zipfile.ZipInfo(name,date_time=v["STAMP"])
            info.create_system=3
            info.external_attr=0o100644<<16
            info.compress_type=zipfile.ZIP_STORED
            z.writestr(info,data)
    sha=digest(archive.read_bytes())
    m={"schema":1,"release":"home-v4.0","commit":commit,"kind":kind,"archive":filename,"archive_sha256":sha,
       "files":[{"path":n,"bytes":len(b),"sha256":digest(b)} for n,b in sorted(contents.items())]}
    raw=json_bytes(m)
    (directory/"manifest.json").write_bytes(raw)
    (directory/"SHA256SUMS").write_text(f"{sha}  {filename}\n{digest(raw)}  manifest.json\n",encoding="ascii")
    v["verify"](directory,kind,commit,sha)
    print(f"HOME V4 {kind.upper()} ARCHIVE SHA256 {sha}")

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dist",required=True,type=Path)
    parser.add_argument("--out",required=True,type=Path)
    parser.add_argument("--commit",required=True)
    args=parser.parse_args()
    require(not args.out.exists() and not args.out.is_symlink(),"Output must be fresh")
    for kind,contents in collect(args.dist,args.commit).items():
        write_package(args.out/kind,kind,args.commit,contents)
