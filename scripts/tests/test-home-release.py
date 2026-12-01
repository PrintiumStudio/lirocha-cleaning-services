#!/usr/bin/env python3
"""Exercise actual built files and synthetic negative cases in disposable directories."""
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile
import unittest
import zipfile

ROOT=Path(__file__).resolve().parents[2]
v=runpy.run_path(str(ROOT/"scripts/verify-home-release.py"))
p=runpy.run_path(str(ROOT/"scripts/package-home-release.py"))

class ReleaseTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.commit=subprocess.check_output(["git","rev-parse","HEAD"],cwd=ROOT).decode().strip()
        cls.dist=ROOT/"frontend-v3/dist"
        cls.contents=p["collect"](cls.dist,cls.commit)

    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        self.static=self.root/"static"
        self.quote=self.root/"quote"
        for kind in ("static","quote"):
            p["write_package"](self.root/kind,kind,self.commit,self.contents[kind])

    def verify(self,directory=None,kind="static",commit=None,sha=None):
        return v["verify"](directory or self.static,kind,commit or self.commit,sha)

    def manifest(self):
        return json.loads((self.static/"manifest.json").read_bytes())

    def rewrite_manifest(self,m):
        a=self.static/m["archive"]
        m["archive_sha256"]=v["digest"](a.read_bytes())
        raw=v["json_bytes"](m)
        (self.static/"manifest.json").write_bytes(raw)
        (self.static/"SHA256SUMS").write_text(f"{m['archive_sha256']}  {a.name}\n{v['digest'](raw)}  manifest.json\n")

    def rewrite_zip(self,change):
        m=self.manifest()
        a=self.static/m["archive"]
        with zipfile.ZipFile(a) as z:
            items=[(i,z.read(i)) for i in z.infolist()]
        with zipfile.ZipFile(a,"w") as z:
            for i,b in change(items):
                z.writestr(i,b)
        self.rewrite_manifest(m)

    def test_actual_packages(self):
        self.assertEqual(len(self.verify()["files"]),10)
        self.assertEqual([x["path"] for x in self.verify(self.quote,"quote")["files"]],["send-quote.php"])

    def test_deterministic_bytes(self):
        for kind in ("static","quote"):
            second=self.root/("repeat-"+kind)
            p["write_package"](second,kind,self.commit,self.contents[kind])
            for f in (self.root/kind).iterdir():
                self.assertEqual(f.read_bytes(),(second/f.name).read_bytes())

    def test_wrong_commit(self):
        with self.assertRaises(ValueError):
            self.verify(commit="0"*40)

    def test_wrong_trusted_sha(self):
        with self.assertRaises(ValueError):
            self.verify(sha="0"*64)

    def test_wrong_kind(self):
        with self.assertRaises(ValueError):
            self.verify(self.static,"quote")

    def test_archive_corruption(self):
        a=self.static/v["ARCHIVES"]["static"]
        a.write_bytes(a.read_bytes()+b"bad")
        with self.assertRaises(ValueError):
            self.verify()

    def test_wrong_outer_checksum(self):
        (self.static/"SHA256SUMS").write_text("bad")
        with self.assertRaises(ValueError):
            self.verify()

    def test_extra_outer_file(self):
        (self.static/"extra.txt").write_text("bad")
        with self.assertRaises(ValueError):
            self.verify()

    def test_duplicate_manifest_path(self):
        m=self.manifest()
        m["files"][1]=m["files"][0]
        self.rewrite_manifest(m)
        with self.assertRaises(ValueError):
            self.verify()

    def test_missing_member(self):
        self.rewrite_zip(lambda items:items[:-1])
        with self.assertRaises(ValueError):
            self.verify()

    def test_changed_member_rehashed_archive(self):
        def change(items):
            i,b=items[0]
            return [(i,bytes([b[0]^1])+b[1:]),*items[1:]]
        self.rewrite_zip(change)
        with self.assertRaises(ValueError):
            self.verify()

    def test_symlink_member(self):
        def change(items):
            i,b=items[0]
            i.external_attr=0o120777<<16
            return [(i,b),*items[1:]]
        self.rewrite_zip(change)
        with self.assertRaises(ValueError):
            self.verify()

    def test_executable_member(self):
        def change(items):
            i,b=items[0]
            i.external_attr=0o100755<<16
            return [(i,b),*items[1:]]
        self.rewrite_zip(change)
        with self.assertRaises(ValueError):
            self.verify()

    def test_forbidden_paths(self):
        for name in ["../index.html","/index.html","assets\\index.js",".env","api/private.js","admin/index.html","send-quote.php","android-app/build.apk","config/smtp.php","assets/three/r187/runtime.js","docs/PRIVACY-POLICY-DRAFT.md"]:
            with self.subTest(name=name):
                fake={**self.contents["static"],name:b"synthetic"}
                with self.assertRaises(ValueError):
                    p["write_package"](self.root/"bad","static",self.commit,fake)
                self.assertFalse((self.root/"bad").exists())

    def test_forbidden_path_in_manifest_and_zip(self):
        m=self.manifest()
        a=self.static/m["archive"]
        name="../outside.txt"
        data=b"synthetic"
        info=zipfile.ZipInfo(name,date_time=v["STAMP"])
        info.create_system=3
        info.external_attr=0o100644<<16
        with zipfile.ZipFile(a,"a") as z:
            z.writestr(info,data)
        m["files"].append({"path":name,"bytes":len(data),"sha256":v["digest"](data)})
        m["files"].sort(key=lambda x:x["path"])
        self.rewrite_manifest(m)
        with self.assertRaises(ValueError):
            self.verify()

    def test_quote_no_config(self):
        with self.assertRaises(ValueError):
            p["write_package"](self.root/"bad","quote",self.commit,{**self.contents["quote"],"smtp.php":b"synthetic"})

    def test_brand_hash(self):
        fake=dict(self.contents["static"])
        fake[next(iter(v["BRAND"]))]=b"changed"
        with self.assertRaises(ValueError):
            p["write_package"](self.root/"bad","static",self.commit,fake)

    def test_dist_extra_file(self):
        dst=self.root/"dist"
        shutil.copytree(self.dist,dst)
        (dst/"extra.txt").write_text("synthetic")
        with self.assertRaises(ValueError):
            p["collect"](dst,self.commit)

    def test_dist_symlink(self):
        dst=self.root/"dist"
        shutil.copytree(self.dist,dst)
        (dst/"link.txt").symlink_to(dst/"index.html")
        with self.assertRaises((ValueError,subprocess.CalledProcessError)):
            p["collect"](dst,self.commit)

    def test_dist_source_mismatch(self):
        dst=self.root/"dist"
        shutil.copytree(self.dist,dst)
        with (dst/"logo.jpg").open("ab") as f:
            f.write(b"synthetic")
        with self.assertRaises(ValueError):
            p["collect"](dst,self.commit)

    def test_extra_manifest_field(self):
        m=self.manifest()
        m["deploy"]=True
        self.rewrite_manifest(m)
        with self.assertRaises(ValueError):
            self.verify()

if __name__=="__main__":
    unittest.main(verbosity=2)
