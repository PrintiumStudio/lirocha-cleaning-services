#!/usr/bin/env python3
"""Verify immutable Home archives without extraction or installation."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import zipfile
from io import BytesIO

FIXED={"index.html","robots.txt","sitemap.xml","logo.jpg",
       "assets/brand/lirocha_logo_loop_transparent.webm","assets/brand/lirocha_logo_poster.webp",
       "assets/images/cleaning-01.webp","assets/images/cleaning-02.webp"}
BRAND={"assets/brand/lirocha_logo_loop_transparent.webm":"6254a3c938959a719a90eaefd87a8a93b0f69a6177fa5133f16d43a1e981fd07",
       "assets/brand/lirocha_logo_poster.webp":"b217d889d81c79fe9aebc45c74d4cff08c6f7455ec0add8769bddcc709fb7ab2"}
ARCHIVES={"static":"home-v4.0-static.zip","quote":"home-v4.0-quote.zip"}
LIMIT=10_000_000
STAMP=(2026,12,1,0,0,0)
COMMIT=re.compile(r"[0-9a-f]{40}\Z")
HEX=re.compile(r"[0-9a-f]{64}\Z")

def require(ok,message):
    if not ok:
        raise ValueError(message)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def json_bytes(data):
    return (json.dumps(data,indent=2,sort_keys=True,ensure_ascii=True)+"\n").encode()

def unique_object(pairs):
    result={}
    for key,value in pairs:
        require(key not in result,"Duplicate JSON key")
        result[key]=value
    return result

def allowed_names(kind,names):
    require(len(names)==len(set(names)),"Duplicate archive path")
    if kind=="quote":
        require(names==["send-quote.php"],"Quote must contain only send-quote.php")
        return
    require(kind=="static","Unknown kind")
    actual=set(names)
    extras=actual-FIXED
    require(FIXED<=actual and len(extras)==2 and
            sum(bool(re.fullmatch(r"assets/index-[A-Za-z0-9_-]{8}\.js",n)) for n in extras)==1 and
            sum(bool(re.fullmatch(r"assets/index-[A-Za-z0-9_-]{8}\.css",n)) for n in extras)==1,
            "Unexpected or missing Home files")

def validate_contents(kind,contents):
    allowed_names(kind,sorted(contents))
    require(all(0<len(b)<=LIMIT for b in contents.values()) and sum(map(len,contents.values()))<=LIMIT,"Invalid payload size")
    if kind=="static":
        for name,sha in BRAND.items():
            require(digest(contents[name])==sha,"Reviewed brand hash mismatch: "+name)
        html=contents["index.html"].decode("utf-8")
        require("A cleaner home." in html and 'id="root"' in html,"Missing pre-rendered Home")
        for name in set(contents)-FIXED:
            require("/"+name in html,"Unreferenced bundle: "+name)
        require(b"https://lirochacleaningservices.com/sitemap.xml" in contents["robots.txt"],"Wrong robots sitemap")
        require(b"<loc>https://lirochacleaningservices.com/</loc>" in contents["sitemap.xml"],"Wrong canonical")
    else:
        require(contents["send-quote.php"].startswith(b"<?php"),"Missing PHP source")

def verify(directory,kind,expected_commit,trusted_archive_sha256=None):
    directory=Path(directory)
    require(kind in ARCHIVES and COMMIT.fullmatch(expected_commit),"Invalid expected identity")
    filename=ARCHIVES[kind]
    outer={filename,"manifest.json","SHA256SUMS"}
    require(directory.is_dir() and not directory.is_symlink(),"Missing package directory")
    require({p.name for p in directory.iterdir()}==outer,"Unexpected outer files")
    for name in outer:
        path=directory/name
        require(path.is_file() and not path.is_symlink() and 0<path.stat().st_size<=LIMIT+65536,"Unsafe outer file")
    archive=(directory/filename).read_bytes()
    raw=(directory/"manifest.json").read_bytes()
    require(len(raw)<=16384,"Oversize manifest")
    m=json.loads(raw,object_pairs_hook=unique_object)
    require(isinstance(m,dict) and set(m)=={"schema","release","commit","kind","archive","archive_sha256","files"},"Manifest schema mismatch")
    require(type(m["schema"]) is int and m["schema"]==1 and m["release"]=="home-v4.0" and m["commit"]==expected_commit and m["kind"]==kind and m["archive"]==filename,"Manifest identity mismatch")
    sha=digest(archive)
    require(m["archive_sha256"]==sha,"Archive hash mismatch")
    if trusted_archive_sha256 is not None:
        require(HEX.fullmatch(trusted_archive_sha256) and sha==trusted_archive_sha256,"Trusted archive hash mismatch")
    require((directory/"SHA256SUMS").read_bytes()==f"{sha}  {filename}\n{digest(raw)}  manifest.json\n".encode(),"Outer checksum mismatch")
    require(isinstance(m["files"],list) and 1<=len(m["files"])<=10,"Wrong manifest count")
    entries={}
    for item in m["files"]:
        require(isinstance(item,dict) and set(item)=={"path","bytes","sha256"},"Invalid file entry")
        name,size,hash_=item["path"],item["bytes"],item["sha256"]
        require(isinstance(name,str) and name not in entries and type(size) is int and 0<size<=LIMIT and isinstance(hash_,str) and HEX.fullmatch(hash_),"Invalid or duplicate member")
        entries[name]=item
    require(list(entries)==sorted(entries),"Noncanonical order")
    allowed_names(kind,list(entries))
    require(sum(x["bytes"] for x in entries.values())<=LIMIT,"Oversize payload")
    with zipfile.ZipFile(BytesIO(archive)) as z:
        infos=z.infolist()
        require(not z.comment and [i.filename for i in infos]==list(entries),"ZIP inventory mismatch")
        contents={}
        for i in infos:
            name=i.filename
            require(i.orig_filename==name and not i.is_dir() and i.create_system==3 and i.external_attr==0o100644<<16 and i.flag_bits==0 and i.compress_type==zipfile.ZIP_STORED and i.date_time==STAMP and not i.extra and not i.comment,"Unsafe ZIP metadata: "+name)
            require(i.file_size==entries[name]["bytes"] and i.compress_size==i.file_size,"ZIP size mismatch")
            data=z.read(i)
            require(len(data)==entries[name]["bytes"] and digest(data)==entries[name]["sha256"],"Member SHA256 mismatch: "+name)
            contents[name]=data
        require(z.testzip() is None,"CRC failure")
    validate_contents(kind,contents)
    print(f"Verified {kind}: {len(entries)} files, {sum(x['bytes'] for x in entries.values())} bytes; archive SHA256 {sha}")
    return m

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory",type=Path)
    parser.add_argument("--kind",choices=ARCHIVES,required=True)
    parser.add_argument("--commit",required=True)
    parser.add_argument("--expected-archive-sha256",help="Independently trusted exact-commit archive digest")
    args=parser.parse_args()
    verify(args.directory,args.kind,args.commit,args.expected_archive_sha256)
