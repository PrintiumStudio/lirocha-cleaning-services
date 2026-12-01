#!/usr/bin/env python3
"""Real pinned packages, synthetic previous installation, never production."""
import contextlib
import fcntl
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import stat
import tempfile
import unittest
from unittest.mock import patch

HERE=Path(__file__).resolve().parents[1]
module=runpy.run_path(str(HERE/"controller.py"))
Controller=module["Controller"]
PIN=module["PIN"]

def snapshot(root):
    return {p.relative_to(root).as_posix():(p.read_bytes(),stat.S_IMODE(p.stat().st_mode))
            for p in root.rglob("*") if p.is_file() and not p.is_symlink()}

class ControllerTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.packages=Path(os.environ["H5_PINNED_PACKAGES"])

    def setUp(self):
        self.temp=tempfile.TemporaryDirectory(prefix="lirocha-home-h5-",dir=os.environ["RUNNER_TEMP"])
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        for name in ("site","state","incoming"):
            (self.root/name).mkdir(mode=0o700)
        for kind in ("static","quote"):
            shutil.copytree(self.packages/kind,self.root/"incoming"/kind)
        self.site=self.root/"site"
        self.state=self.root/"state"
        for name,data in {"index.html":b"synthetic v3 index","logo.jpg":b"synthetic previous logo","assets/index-old00001.js":b"old bundle","assets/index-old00001.css":b"old style","send-quote.php":b"<?php /* synthetic previous endpoint */","api/keep.txt":b"untouched private API fixture"}.items():
            p=self.site/name
            p.parent.mkdir(parents=True,exist_ok=True)
            p.write_bytes(data)
            p.chmod(0o640 if name=="send-quote.php" else 0o644)
        self.before=snapshot(self.site)
        self.c=Controller(self.root)

    def approved(self,kind="static"):
        p=self.c.plan(kind)
        return p,self.c.approval(p)

    def apply(self,kind="static",**kwargs):
        p,a=self.approved(kind)
        self.c.apply(kind,a,**kwargs)
        return p,a

    def journal(self):
        return json.loads((self.state/"active/journal.json").read_bytes())

    def test_pins_match_actual_archives(self):
        self.assertEqual(len(self.c.package("static")),10)
        self.assertEqual(list(self.c.package("quote")),["send-quote.php"])

    def test_dry_run_no_writes(self):
        before=snapshot(self.root)
        p,a=self.approved()
        self.assertEqual(len(p["files"]),10)
        self.assertTrue(a.startswith("LAB-STATIC-"))
        self.assertEqual(snapshot(self.root),before)
        self.assertEqual(list(self.state.iterdir()),[])

    def test_static_apply_preserves_unrelated_and_quote(self):
        p,a=self.apply()
        now=snapshot(self.site)
        for e in p["files"]:
            self.assertEqual(hashlib.sha256(now[e["path"]][0]).hexdigest(),e["after"]["sha256"])
        for name in ("send-quote.php","api/keep.txt","assets/index-old00001.js","assets/index-old00001.css"):
            self.assertEqual(now[name],self.before[name])
        self.assertEqual(self.journal()["status"],"applied")

    def test_explicit_rollback_restores_bytes_modes_inventory(self):
        p,a=self.apply()
        self.c.rollback(a)
        self.assertEqual(snapshot(self.site),self.before)
        self.assertFalse((self.site/"assets/brand").exists())
        self.assertFalse((self.site/"assets/images").exists())
        self.assertEqual(self.journal()["status"],"rolled-back")

    def test_failure_before_index_rolls_back(self):
        p,a=self.approved()
        with self.assertRaises(RuntimeError):
            self.c.apply("static",a,fail_after=3)
        self.assertEqual(snapshot(self.site),self.before)
        self.assertEqual(self.journal()["status"],"rolled-back")

    def test_failure_after_index_rolls_back(self):
        p,a=self.approved()
        with self.assertRaises(RuntimeError):
            self.c.apply("static",a,fail_after=10)
        self.assertEqual(snapshot(self.site),self.before)

    def test_quote_requires_separate_approval_and_preserves_mode(self):
        p,a=self.approved()
        with self.assertRaises(ValueError):
            self.c.apply("quote",a)
        self.assertEqual(snapshot(self.site),self.before)
        p,a=self.apply("quote")
        now=snapshot(self.site)
        self.assertEqual(now["send-quote.php"][1],0o640)
        self.assertEqual({k:x for k,x in now.items() if k!="send-quote.php"},{k:x for k,x in self.before.items() if k!="send-quote.php"})
        self.c.rollback(a)
        self.assertEqual(snapshot(self.site),self.before)

    def test_no_approval(self):
        with self.assertRaises(ValueError):
            self.c.apply("static",None)
        self.assertEqual(snapshot(self.site),self.before)

    def test_stale_plan(self):
        p,a=self.approved()
        (self.site/"index.html").write_bytes(b"changed after dry run")
        now=snapshot(self.site)
        with self.assertRaises(ValueError):
            self.c.apply("static",a)
        self.assertEqual(snapshot(self.site),now)

    def test_archive_tamper(self):
        p=self.root/"incoming/static/home-v4.0-static.zip"
        with p.open("ab") as f:
            f.write(b"tamper")
        with self.assertRaises(ValueError):
            self.c.plan("static")
        self.assertEqual(snapshot(self.site),self.before)

    def test_forged_self_consistent_archive(self):
        d=self.root/"incoming/static"
        a=d/"home-v4.0-static.zip"
        import zipfile
        with zipfile.ZipFile(a) as z:
            items=[(i,z.read(i)) for i in z.infolist()]
        name=items[0][0].filename
        data=items[0][1]+b"x"
        with zipfile.ZipFile(a,"w") as z:
            for i,b in items:
                z.writestr(i,data if i.filename==name else b)
        m=json.loads((d/"manifest.json").read_bytes())
        m["archive_sha256"]=hashlib.sha256(a.read_bytes()).hexdigest()
        for e in m["files"]:
            if e["path"]==name:
                e.update(bytes=len(data),sha256=hashlib.sha256(data).hexdigest())
        raw=module["json_bytes"](m)
        (d/"manifest.json").write_bytes(raw)
        (d/"SHA256SUMS").write_text(f"{m['archive_sha256']}  {a.name}\n{hashlib.sha256(raw).hexdigest()}  manifest.json\n")
        with self.assertRaisesRegex(ValueError,"Trusted archive hash mismatch"):
            self.c.plan("static")

    def test_symlink_target(self):
        out=self.root/"outside"
        out.write_bytes(b"canary")
        (self.site/"index.html").unlink()
        (self.site/"index.html").symlink_to(out)
        with self.assertRaises(ValueError):
            self.c.plan("static")
        self.assertEqual(out.read_bytes(),b"canary")

    def test_symlink_parent(self):
        out=self.root/"outside-dir"
        out.mkdir()
        (self.site/"assets/brand").symlink_to(out,target_is_directory=True)
        with self.assertRaises(ValueError):
            self.c.plan("static")
        self.assertEqual(list(out.iterdir()),[])

    def test_hardlink_rejected(self):
        os.link(self.site/"index.html",self.root/"hardlink")
        with self.assertRaises(ValueError):
            self.c.plan("static")

    def test_protected_quote_missing(self):
        (self.site/"send-quote.php").unlink()
        with self.assertRaises(ValueError):
            self.c.plan("quote")

    def test_wrong_rollback_approval(self):
        p,a=self.apply()
        now=snapshot(self.site)
        with self.assertRaises(ValueError):
            self.c.rollback("incorrect")
        self.assertEqual(snapshot(self.site),now)

    def test_corrupt_backup_no_partial_restore(self):
        p,a=self.apply()
        (self.state/"active/backup/index.html").write_bytes(b"corrupt backup")
        now=snapshot(self.site)
        with self.assertRaises(ValueError):
            self.c.rollback(a)
        self.assertEqual(snapshot(self.site),now)

    def test_external_modification_blocks_rollback(self):
        p,a=self.apply()
        (self.site/"index.html").write_bytes(b"external modification")
        now=snapshot(self.site)
        with self.assertRaises(ValueError):
            self.c.rollback(a)
        self.assertEqual(snapshot(self.site),now)

    def test_concurrent_lock_rejected(self):
        with self.c.lock():
            p,a=self.approved()
            with self.assertRaises(BlockingIOError):
                self.c.apply("static",a)
        self.assertEqual(snapshot(self.site),self.before)

    def test_duplicate_apply_blocked(self):
        p,a=self.apply()
        now=snapshot(self.site)
        with self.assertRaises(ValueError):
            self.c.apply("static",a)
        self.assertEqual(snapshot(self.site),now)

    def test_recovery_from_interrupted_journal(self):
        p,a=self.apply()
        j=self.journal()
        j["status"]="applying"
        self.c.write_journal(j)
        Controller(self.root).rollback(a)
        self.assertEqual(snapshot(self.site),self.before)

    def test_audit_records_no_file_contents(self):
        p,a=self.apply()
        self.c.rollback(a)
        raw=(self.state/"audit.jsonl").read_text()
        events=[json.loads(x)["event"] for x in raw.splitlines()]
        self.assertIn("backup-verified",events)
        self.assertIn("applied",events)
        self.assertIn("rolled-back",events)
        self.assertNotIn("synthetic previous",raw)

    def test_no_production_root_or_non_hosted_runner(self):
        with self.assertRaises((ValueError,FileNotFoundError)):
            Controller(Path("/var/www/lirocha"))
        with patch.dict(os.environ,{"RUNNER_ENVIRONMENT":"self-hosted"}):
            with self.assertRaises(ValueError):
                Controller(self.root)

if __name__=="__main__":
    unittest.main(verbosity=2)
