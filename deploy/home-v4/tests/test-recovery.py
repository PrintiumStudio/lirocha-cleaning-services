#!/usr/bin/env python3
"""Actual SIGKILL/restart recovery against pinned H4 archives and loopback HTTP."""
import json
import os
from pathlib import Path
import runpy
import sys
import time
import unittest

m=runpy.run_path(str(Path(__file__).resolve().with_name("rehearsal.py")))
Lab=m["Lab"]
results=[]

class RecoveryTest(unittest.TestCase):
    def setUp(self):
        self.start=time.monotonic()
        self.lab=Lab()
        self.addCleanup(self.lab.close)
        self.addCleanup(self.record)
        self.lab.public_health("old","baseline")

    def record(self):
        lab=self.lab
        results.append({"test":self._testMethodName,"http_checks":lab.checks,"sigkill_count":lab.kills,
                        "phases":lab.phases,"operations":lab.timings,
                        "elapsed_ms":round((time.monotonic()-self.start)*1000,2)})

    def test_successful_apply_and_rollback_http(self):
        lab=self.lab
        a=lab.approval()
        lab.cli("apply",a)
        lab.public_health("new","published")
        self.assertEqual(lab.journal()["status"],"applied")
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_after_preparing_journal(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"preparing")
        self.assertEqual(lab.journal()["status"],"preparing")
        self.assertEqual(m["snapshot"](lab.site),lab.before)
        lab.cli("rollback",a)
        lab.restored()
        # Repeated recovery must be safe, even with an incomplete backup.
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_after_verified_backup(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"backup-verified")
        self.assertEqual(lab.journal()["status"],"prepared")
        self.assertEqual(m["snapshot"](lab.site),lab.before)
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_during_private_staging(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"staged-before-replace")
        self.assertEqual(lab.journal()["status"],"applying")
        self.assertTrue(list(lab.c.stage.iterdir()))
        self.assertFalse(list(lab.site.rglob(".h5-*")))
        lab.public_health("old","interrupted-before-replace",complete=False)
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_after_asset_before_index(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"before-index")
        self.assertEqual(lab.journal()["status"],"applying")
        self.assertNotEqual(m["snapshot"](lab.site),lab.before)
        lab.public_health("old","interrupted-before-index",complete=False)
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_after_index_written(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"after-index")
        self.assertEqual(lab.journal()["status"],"applying")
        lab.public_health("new","interrupted-after-index")
        lab.cli("rollback",a)
        lab.restored()

    def test_kill_during_rollback_and_retry(self):
        lab=self.lab
        a=lab.approval()
        lab.cli("apply",a)
        lab.public_health("new","published")
        lab.interrupt("rollback",a,"rollback-index")
        self.assertEqual(lab.journal()["status"],"rolling-back")
        lab.public_health("old","rollback-interrupted",complete=False)
        lab.cli("rollback",a)
        lab.restored()

    def test_corrupt_backup_after_real_kill_blocks_recovery(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"after-index")
        p=lab.state/"active/backup/index.html"
        original=p.read_bytes()
        p.write_bytes(b"x"*len(original))
        before=m["snapshot"](lab.site)
        lab.cli("rollback",a,ok=False)
        self.assertEqual(m["snapshot"](lab.site),before)
        lab.public_health("new","corruption-blocked")
        # Repair only this synthetic fixture from its known original bytes.
        p.write_bytes(original)
        lab.cli("rollback",a)
        lab.restored()

    def test_quote_separate_kill_and_restore(self):
        lab=self.lab
        a=lab.approval("quote")
        lab.interrupt("apply",a,"quote-written",kind="quote")
        self.assertEqual((lab.site/"send-quote.php").read_bytes(),lab.quote["send-quote.php"])
        self.assertEqual((lab.site/"send-quote.php").stat().st_mode&0o777,0o640)
        now=m["snapshot"](lab.site)
        self.assertEqual({k:v for k,v in now.items() if k!="send-quote.php"},{k:v for k,v in lab.before.items() if k!="send-quote.php"})
        lab.public_health("old","quote-interrupted")
        lab.cli("rollback",a,kind="quote")
        lab.restored()

    def test_recovery_without_incoming_archives(self):
        lab=self.lab
        a=lab.approval()
        lab.interrupt("apply",a,"after-index")
        # Removal only from this disposable lab. Recovery must use backups,
        # not require downloads or read candidate files from incoming.
        import shutil
        shutil.rmtree(lab.root/"incoming/static")
        lab.cli("rollback",a)
        lab.restored()

    def test_caught_failure_then_http(self):
        lab=self.lab
        a=lab.approval()
        with self.assertRaises(RuntimeError):
            lab.c.apply("static",a,fail_after=10)
        lab.restored()

if __name__=="__main__":
    suite=unittest.defaultTestLoader.loadTestsFromTestCase(RecoveryTest)
    result=unittest.TextTestRunner(verbosity=2).run(suite)
    report={"scope":"GitHub-hosted disposable synthetic replica, actual pinned H4 archives",
            "commit":m["PIN"]["commit"],"tests_run":result.testsRun,
            "success":result.wasSuccessful(),"real_sigkills":sum(x["sigkill_count"] for x in results),
            "http_checks":sum(x["http_checks"] for x in results),"scenarios":results,
            "limitations":"Loopback static HTTP harness, synthetic 405 response, not live Nginx/PHP/SMTP or off-site/power-loss certification. Existing infrastructure/backend CI tests run separately."}
    out=Path(os.environ["RUNNER_TEMP"])/"home-h6-recovery"
    out.mkdir(mode=0o700,exist_ok=True)
    (out/"summary.json").write_text(json.dumps(report,indent=2,sort_keys=True)+"\n")
    print("H6 rehearsal",json.dumps({k:report[k] for k in ("tests_run","success","real_sigkills","http_checks")}))
    if not result.wasSuccessful() or report["real_sigkills"]!=9 or report["http_checks"]<150 or result.testsRun!=11:
        sys.exit(1)
