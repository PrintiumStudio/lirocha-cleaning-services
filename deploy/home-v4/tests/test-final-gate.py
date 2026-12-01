#!/usr/bin/env python3
"""Negative and positive cases for H7 evidence checks. Synthetic inputs only."""
import copy
from pathlib import Path
import runpy
import unittest

g=runpy.run_path(str(Path(__file__).resolve().parents[1]/"final-gate.py"))
HISTORY=g["HISTORY"]
PIN=g["PIN"]
JOBS=g["JOBS"]
COMMIT="a"*40
RUN=123

def history():
    return {s:{"run":{"id":rid,"head_sha":sha,"head_branch":g["BRANCH"],"status":"completed","conclusion":"success"},
               "jobs":[{"name":n,"status":"completed","conclusion":"success","run_id":rid} for n in sorted(JOBS|{"quality-gate"})]}
            for s,(rid,sha) in HISTORY.items()}

def front():
    return {"schema":1,"release":"home-v4.0","commit":COMMIT,"run_id":RUN,"scope":"isolated_technical_only",
            "production_authorized":False,"production_blockers":g["BLOCKERS"],
            "unit_tests":5,"npm_vulnerabilities":0,"package_tests":21,"controller_tests":23,
            "browser":{"total":128,"existing":dict.fromkeys(("desktop","tablet","mobile","small-mobile"),17),
                       "matrix":{f"{b}-{w}":4 for b in ("chromium","firefox","webkit") for w in (320,390,768,1024,1440)}},
            "changed_paths":sorted({"deploy/home-v4/final-gate.py","deploy/home-v4/tests/test-final-gate.py",".github/workflows/quality-gate.yml","docs/release/HOME-V4-HOMOLOGATION.md"}),
            "lighthouse":g["lighthouse"]([lh(),lh(),lh()]),
            "recovery":{"tests":11,"real_sigkills":9,"http_checks":396},
            "historical":g["check_history"](history()),
            "packages":{k:{"artifact_id":x["artifact_id"],"archive_sha256":x["archive_sha256"],"files":10 if k=="static" else 1} for k,x in PIN["packages"].items()}}

def browser():
    return {"stats":{"expected":1,"unexpected":0,"flaky":0,"skipped":0},
            "suites":[{"specs":[{"ok":True,"tests":[{"projectName":"desktop","status":"expected","expectedStatus":"passed","results":[{"status":"passed"}]}]}]}]}

def lh():
    return {"requestedUrl":"http://127.0.0.1:4173/","categories":{k:{"score":x} for k,x in {"performance":.99,"accessibility":.99,"best-practices":.96,"seo":1}.items()},
            "audits":{"largest-contentful-paint":{"numericValue":2000},"cumulative-layout-shift":{"numericValue":.04}}}

def rec():
    cases=[{"test":n,"http_checks":36,"sigkill_count":int(i<9),"phases":["baseline","restored"]} for i,n in enumerate(sorted(g["RECOVERY_TESTS"]))]
    return {"commit":PIN["commit"],"success":True,"tests_run":11,"real_sigkills":9,"http_checks":396,"scenarios":cases}

class GateTest(unittest.TestCase):
    def final(self,f=None,jobs=None):
        return g["finalize"](front() if f is None else f,COMMIT,RUN,dict.fromkeys(JOBS,"success") if jobs is None else jobs)
    def test_success_keeps_production_blocked(self):
        x=self.final()
        self.assertEqual(x["technical_gate"],"PASS")
        self.assertEqual(x["production_gate"],"BLOCKED")
        self.assertIs(x["production_authorized"],False)
    def test_job_failed_or_skipped(self):
        for outcome in ("failure","skipped","cancelled"):
            jobs=dict.fromkeys(JOBS,"success");jobs["backend"]=outcome
            with self.assertRaises(ValueError):self.final(jobs=jobs)
    def test_missing_job(self):
        with self.assertRaises(ValueError):self.final(jobs={"frontend":"success"})
    def test_wrong_current_commit(self):
        f=front();f["commit"]="b"*40
        with self.assertRaises(ValueError):self.final(f)
    def test_wrong_current_run(self):
        f=front();f["run_id"]=124
        with self.assertRaises(ValueError):self.final(f)
    def test_production_flag_rejected(self):
        f=front();f["production_authorized"]=True
        with self.assertRaises(ValueError):self.final(f)
    def test_missing_blockers_rejected(self):
        f=front();f["production_blockers"]=[]
        with self.assertRaises(ValueError):self.final(f)
    def test_missing_final_browser_matrix(self):
        f=front();f["browser"]["matrix"]={}
        with self.assertRaises(ValueError):self.final(f)
    def test_missing_final_lighthouse_metric(self):
        f=front();del f["lighthouse"]["seo"]
        with self.assertRaises(ValueError):self.final(f)
    def test_final_lighthouse_median_mismatch(self):
        f=front();f["lighthouse"]["seo"]["values"]=[.99,.99,1]
        with self.assertRaises(ValueError):self.final(f)
    def test_wrong_package_digest(self):
        f=front();f["packages"]["static"]["archive_sha256"]="0"*64
        with self.assertRaises(ValueError):self.final(f)
    def test_wrong_history(self):
        r=history();r["H3"]["run"]["head_sha"]="0"*40
        with self.assertRaises(ValueError):g["check_history"](r)
    def test_missing_history_job(self):
        r=history();r["H5"]["jobs"].pop()
        with self.assertRaises(ValueError):g["check_history"](r)
    def test_failed_history_job(self):
        r=history();r["H6"]["jobs"][0]["conclusion"]="failure"
        with self.assertRaises(ValueError):g["check_history"](r)
    def test_browser_success(self):
        self.assertEqual(g["counts_from_playwright"](browser(),1,{"desktop":1}),{"desktop":1})
    def test_browser_skipped(self):
        d=browser();d["stats"]["skipped"]=1
        with self.assertRaises(ValueError):g["counts_from_playwright"](d,1,{"desktop":1})
    def test_browser_retry_rejected(self):
        d=browser();d["suites"][0]["specs"][0]["tests"][0]["results"]*=2
        with self.assertRaises(ValueError):g["counts_from_playwright"](d,1,{"desktop":1})
    def test_wrong_browser_matrix(self):
        with self.assertRaises(ValueError):g["counts_from_playwright"](browser(),1,{"mobile":1})
    def test_lighthouse_success(self):
        self.assertEqual(g["lighthouse"]([lh(),lh(),lh()])["seo"]["median"],1)
    def test_lighthouse_seo_below_target(self):
        raw=[lh(),lh(),lh()]
        for r in raw[:2]:r["categories"]["seo"]["score"]=.99
        with self.assertRaises(ValueError):g["lighthouse"](raw)
    def test_lighthouse_invalid_measurement(self):
        raw=[lh(),lh(),lh()];raw[0]["categories"]["performance"]["score"]=float("nan")
        with self.assertRaises(ValueError):g["lighthouse"](raw)
    def test_lighthouse_missing_report(self):
        with self.assertRaises(ValueError):g["lighthouse"]([lh(),lh()])
    def test_recovery_success(self):
        self.assertEqual(g["recovery"](rec())["http_checks"],396)
    def test_recovery_missing_kill(self):
        r=rec();r["real_sigkills"]=8
        with self.assertRaises(ValueError):g["recovery"](r)
    def test_recovery_missing_case(self):
        r=rec();r["scenarios"].pop()
        with self.assertRaises(ValueError):g["recovery"](r)
    def test_recovery_inconsistent_counts(self):
        r=rec();r["http_checks"]=397
        with self.assertRaises(ValueError):g["recovery"](r)
    def test_unittest_skips_not_accepted(self):
        with self.assertRaises(ValueError):g["unittest_count"]("Ran 21 tests in 0.1s\nOK (skipped=1)\n",21)
    def test_audit_nonzero(self):
        with self.assertRaises(ValueError):g["audit_count"]({"metadata":{"vulnerabilities":{"info":0,"low":1,"moderate":0,"high":0,"critical":0,"total":1}}})
    def test_unit_failure(self):
        with self.assertRaises(ValueError):g["node_count"]("# tests 5\n# pass 4\n# fail 1\n")

if __name__=="__main__":
    unittest.main(verbosity=2)
