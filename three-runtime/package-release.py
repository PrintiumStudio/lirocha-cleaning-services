#!/usr/bin/env python3
"""Package only the immutable public asset allowlist. No server writes."""
import hashlib, pathlib, re, zipfile
root=pathlib.Path(__file__).resolve().parent/"out/public/assets/three/r187"
files=["runtime.js","THREE-LICENSE.txt","draco/draco_decoder.js","draco/draco_decoder.wasm","draco/draco_wasm_wrapper.js","draco/APACHE-2.0.txt"]
actual=sorted(str(p.relative_to(root)) for p in root.rglob("*") if p.is_file())
chunks=[n for n in actual if re.fullmatch(r"chunks/[A-Za-z0-9_-]+-[A-Za-z0-9_-]{8}\.js",n)]
assert 2 <= len(chunks) <= 12, chunks
files+=chunks
assert actual==sorted(files),actual
assert sum((root/n).stat().st_size for n in ["runtime.js",*chunks])<=2_500_000

assert all(not p.is_symlink() for p in root.rglob("*"))
manifest="".join(f"{hashlib.sha256((root/n).read_bytes()).hexdigest()}  {n}\n" for n in sorted(files))
out=root.parents[3]
(out/"SHA256SUMS").write_text(manifest)
archive=out/"lirocha-three-r187.zip"
with zipfile.ZipFile(archive,"w",compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
    for n in sorted(files)+["SHA256SUMS"]:
        info=zipfile.ZipInfo(n,date_time=(2026,11,29,0,0,0))
        info.external_attr=0o100644<<16
        info.compress_type=zipfile.ZIP_DEFLATED
        z.writestr(info,manifest.encode() if n=="SHA256SUMS" else (root/n).read_bytes())
print(manifest,end="")
print("THREE RELEASE ZIP SHA256",hashlib.sha256(archive.read_bytes()).hexdigest())
