#!/usr/bin/env python3
"""Review before use. Install or roll back ONLY a new, versioned Three runtime."""
import argparse, ctypes, hashlib, os, pathlib, re, shutil, stat, tempfile, zipfile

FILES = {"runtime.js", "THREE-LICENSE.txt", "draco/draco_decoder.js",
         "draco/draco_decoder.wasm", "draco/draco_wasm_wrapper.js", "draco/APACHE-2.0.txt"}
def valid_members(names):
    chunks={n for n in names if re.fullmatch(r"chunks/[A-Za-z0-9_-]+-[A-Za-z0-9_-]{8}\.js",n)}
    if not 2 <= len(chunks) <= 12 or names != FILES | chunks | {"SHA256SUMS"}:
        raise ValueError("Unexpected archive members")
    return FILES | chunks

def digest(data):
    return hashlib.sha256(data).hexdigest()

def inspect(archive, expected):
    if not re.fullmatch(r"[a-f0-9]{64}",expected):
        raise ValueError("Expected a reviewed lowercase SHA-256")
    if archive.stat().st_size > 12_000_000 or digest(archive.read_bytes()) != expected:
        raise ValueError("Archive hash or size mismatch")
    with zipfile.ZipFile(archive) as z:
        info=z.infolist()
        names={i.filename for i in info}
        if len(info)!=len(names):
            raise ValueError("Duplicate archive members")
        files=valid_members(names)
        if any(i.file_size>5_000_000 or stat.S_IFMT(i.external_attr>>16)!=stat.S_IFREG for i in info):
            raise ValueError("Unexpected member type or size")
        data={n:z.read(n) for n in files}
        if sum(len(v) for n,v in data.items() if n=="runtime.js" or n.startswith("chunks/"))>2_500_000:
            raise ValueError("Runtime JS exceeds reviewed budget")
        manifest="".join(f"{digest(data[n])}  {n}\n" for n in sorted(files)).encode()
        if z.read("SHA256SUMS")!=manifest:
            raise ValueError("Manifest mismatch")
        return data

def safe_dir(path, live):
    st=path.lstat()
    if not stat.S_ISDIR(st.st_mode) or (live and (st.st_uid!=0 or st.st_mode&0o022)):
        raise ValueError(f"Unsafe directory: {path}")

def rename_noreplace(src,dst):
    # Linux atomic rename that refuses to replace any existing path.
    libc=ctypes.CDLL(None,use_errno=True)
    fn=libc.renameat2
    fn.argtypes=[ctypes.c_int,ctypes.c_char_p,ctypes.c_int,ctypes.c_char_p,ctypes.c_uint]
    fn.restype=ctypes.c_int
    if fn(-100,os.fsencode(src),-100,os.fsencode(dst),1):
        e=ctypes.get_errno()
        raise OSError(e,os.strerror(e),str(dst))

def install(root,data,live):
    assets=root/"assets"
    safe_dir(root,live);safe_dir(assets,live);safe_dir(root.parent,live)
    versions=assets/"three"
    if versions.is_symlink(): raise ValueError("Symlink in version path")
    if not versions.exists(): versions.mkdir(mode=0o755)
    safe_dir(versions,live)
    target=versions/"r187"
    if os.path.lexists(target): raise FileExistsError(target)
    # Parent is outside document root and must be on the same filesystem.
    with tempfile.TemporaryDirectory(prefix=".lirocha-three-",dir=root.parent) as temp:
        candidate=pathlib.Path(temp)/"r187"
        candidate.mkdir(mode=0o755)
        (candidate/"draco").mkdir(mode=0o755)
        (candidate/"chunks").mkdir(mode=0o755)
        for name,data_bytes in data.items():
            p=candidate/name
            p.write_bytes(data_bytes)
            p.chmod(0o644)
        candidate.chmod(0o755)
        (candidate/"draco").chmod(0o755)
        (candidate/"chunks").chmod(0o755)
        if candidate.stat().st_dev!=versions.stat().st_dev:
            raise ValueError("No same-filesystem atomic install possible")
        rename_noreplace(candidate,target)
    print("Installed new immutable version:",target)

def rollback(root,data,live):
    versions=root/"assets/three"
    for p in (root.parent,root,root/"assets",versions,versions/"r187",versions/"r187/draco",versions/"r187/chunks"):
        safe_dir(p,live)
    target=versions/"r187"
    for p in target.rglob("*"):
        if p.is_symlink(): raise ValueError("Unexpected symlink; stop")
    names={str(p.relative_to(target)) for p in target.rglob("*") if p.is_file()}
    dirs={str(p.relative_to(target)) for p in target.rglob("*") if p.is_dir()}
    if names!=set(data) or dirs!={"draco","chunks"} or any((target/n).read_bytes()!=v for n,v in data.items()):
        raise ValueError("Version differs from reviewed archive; stop")
    # Preserve exact version for recovery outside web root; do not delete any other asset.
    quarantine=pathlib.Path(tempfile.mkdtemp(prefix=".lirocha-three-rollback-",dir=root.parent))
    rename_noreplace(target,quarantine/"r187")
    print("Rolled back only r187; preserved at:",quarantine/"r187")

def main():
    p=argparse.ArgumentParser()
    p.add_argument("action",choices=["verify","install","rollback"])
    p.add_argument("archive",type=pathlib.Path)
    p.add_argument("sha256")
    scope=p.add_mutually_exclusive_group()
    scope.add_argument("--live",action="store_true")
    scope.add_argument("--sandbox-root",type=pathlib.Path)
    a=p.parse_args()
    data=inspect(a.archive,a.sha256)
    if a.action=="verify":
        print("Verified exact archive and member hashes");return
    if a.live:
        if os.geteuid()!=0: raise PermissionError("Owner root required; no sudo grant")
        root=pathlib.Path("/var/www/lirocha")
    elif a.sandbox_root:
        root=a.sandbox_root.absolute()
        if root.resolve()!=root or not root.is_relative_to(pathlib.Path("/tmp")) or root==pathlib.Path("/tmp"):
            raise ValueError("Only a real disposable /tmp sandbox is accepted")
    else: raise ValueError("Explicit live approval or disposable sandbox required")
    (install if a.action=="install" else rollback)(root,data,a.live)

if __name__=="__main__":main()
