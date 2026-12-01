#!/usr/bin/env python3
"""Home H7 evidence gate: technical acceptance only; never authorizes deployment."""
import argparse
import json
import math
import os
from pathlib import Path
import re
import runpy
import statistics
import subprocess

ROOT=Path(__file__).resolve().parents[2]
v=runpy.run_path(str(ROOT/"scripts/verify-home-release.py"))
require,digest=v["require"],v["digest"]
PIN=json.loads((Path(__file__).with_name("release-pin.json")).read_bytes())
REPO="PrintiumStudio/lirocha-cleaning-services"
BRANCH="release/home-v4.0"
JOBS={"frontend","infrastructure","secrets","backend","three-runtime"}
HISTORY={
 "H1":(46578964820,"052581016da2432ef4958ee7f53712b170f64599"),
 "H2":(46583007584,"60bc57e2ef9185df32ac6bf5af7c79834184db8a"),
 "H3":(46584456261,"e17ec302a31830895958312de869d26f778fbde3"),
 "H4":(46644324352,"071d7171b2089d1a67d95321c620e7a516922046"),
 "H5":(46649879484,"51cce412867895b0c5ac3eed9227f07b2de9ae6a"),
 "H6":(46652489716,"bda8e196c1825e44a939c52e4ee0e74c6d2ba3cf"),
}
BLOCKERS=[
 "Owner visual acceptance and physical-device/assistive-technology checks",
 "Privacy notice facts, legal review, owner approval and public link",
 "Production adapter design, exact file ownership/confinement and installation approval",
 "Current live baseline, independent off-site backup and actual restore evidence",
 "Live TLS/security-header and controlled quote/SMTP verification plan",
 "Separate authorization for protected PHP and any server configuration change",
 "Explicit final owner deployment approval",
]

def read_json(path):
    return json.loads(Path(path).read_bytes(),object_pairs_hook=v["unique_object"])

def check_history(records):
    require(set(records)==set(HISTORY),"Historical stages missing or unexpected")
    for stage,(run_id,sha) in HISTORY.items():
        rec=records[stage]
        run=rec["run"]
        require(run["id"]==run_id and run["head_sha"]==sha and run["head_branch"]==BRANCH and run["status"]=="completed" and run["conclusion"]=="success","Unapproved historical run: "+stage)
        jobs=rec["jobs"]
        require(len(jobs)==6 and {j["name"] for j in jobs}==JOBS|{"quality-gate"},"Historical job inventory: "+stage)
        require(all(j["status"]=="completed" and j["conclusion"]=="success" and j["run_id"]==run_id for j in jobs),"Historical job failure: "+stage)
    return {s:{"run_id":r["run"]["id"],"commit":r["run"]["head_sha"],"jobs":6} for s,r in records.items()}

def fetch_history():
    # Existing actions:read token only. No writes and no customer data.
    token=os.environ["GH_TOKEN"]
    base="https://api.github.com/repos/"+REPO+"/actions/runs/"
    def fetch(url):
        return json.loads(subprocess.check_output(["curl","--fail","--silent","--show-error","--max-time","30","--retry","2","--proto","=https","-H","Authorization: Bearer "+token,"-H","Accept: application/vnd.github+json",url]))
    records={}
    for stage,(rid,sha) in HISTORY.items():
        run=fetch(base+str(rid))
        job_response=fetch(base+str(rid)+"/jobs?per_page=100")
        require(job_response["total_count"]==6,"Unexpected historical job count")
        records[stage]={"run":run,"jobs":job_response["jobs"]}
    return check_history(records)

def counts_from_playwright(data,count,projects):
    stats=data["stats"]
    require(type(stats["expected"]) is int and stats["expected"]==count,"Unexpected Playwright count")
    require(all(type(stats[k]) is int and stats[k]==0 for k in ("unexpected","flaky","skipped")),"Playwright failure, flaky or skipped case")
    totals={}
    def visit(suites):
        for suite in suites:
            for spec in suite.get("specs",[]):
                require(spec.get("ok") is True,"Failed Playwright spec")
                for test in spec["tests"]:
                    require(test["status"]=="expected" and test["expectedStatus"]=="passed" and len(test["results"])==1 and test["results"][0]["status"]=="passed","Playwright result not a first-pass success")
                    p=test["projectName"]
                    totals[p]=totals.get(p,0)+1
            visit(suite.get("suites",[]))
    visit(data["suites"])
    require(totals==projects and sum(totals.values())==count,"Incomplete Playwright project matrix")
    return totals

def unittest_count(log,n):
    require(re.search(r"(?m)^Ran "+str(n)+r" tests? in [0-9.]+s\s*$",log) is not None,"Missing unittest count")
    require(re.search(r"(?m)^OK\s*$",log) is not None and not re.search(r"(?m)^FAILED|^OK \(",log),"Unittest failure or skipped cases")
    return n

def node_count(log):
    for key,n in {"tests":5,"pass":5,"fail":0,"cancelled":0,"skipped":0,"todo":0}.items():
        require(re.search(r"(?m)^# "+key+" "+str(n)+r"\s*$",log) is not None,"Incomplete Node unit evidence: "+key)
    return 5

def audit_count(audit):
    counts=audit["metadata"]["vulnerabilities"]
    require(set(counts)=={"info","low","moderate","high","critical","total"} and all(type(x) is int and x==0 for x in counts.values()),"npm audit is not zero")
    return 0

def lighthouse(raw):
    targets={"performance":(.95,True),"accessibility":(.98,True),"best-practices":(.95,True),"seo":(1,True),"largest-contentful-paint":(2500,False),"cumulative-layout-shift":(.1,False)}
    require(len(raw)==3,"Three Lighthouse reports required")
    result={}
    for key,(target,minimum) in targets.items():
        values=[]
        for report in raw:
            require(report["requestedUrl"]=="http://127.0.0.1:4173/" and not report.get("runtimeError"),"Wrong or failed Lighthouse navigation")
            x=report["categories"][key]["score"] if minimum else report["audits"][key]["numericValue"]
            require(type(x) in (int,float) and math.isfinite(x) and x>=0 and (not minimum or x<=1),"Invalid Lighthouse measurement")
            values.append(x)
        med=statistics.median(values)
        require(med>=target if minimum else med<=target,"Lighthouse threshold: "+key)
        result[key]={"median":med,"values":values,"target":target}
    return result

RECOVERY_TESTS={"test_successful_apply_and_rollback_http","test_kill_after_preparing_journal","test_kill_after_verified_backup","test_kill_during_private_staging","test_kill_after_asset_before_index","test_kill_after_index_written","test_kill_during_rollback_and_retry","test_corrupt_backup_after_real_kill_blocks_recovery","test_quote_separate_kill_and_restore","test_recovery_without_incoming_archives","test_caught_failure_then_http"}
def recovery(report):
    require(report["commit"]==PIN["commit"] and report["success"] is True and report["tests_run"]==11 and report["real_sigkills"]==9 and type(report["http_checks"]) is int and report["http_checks"]>=150,"Recovery evidence failed")
    cases=report["scenarios"]
    require(len(cases)==11 and {c["test"] for c in cases}==RECOVERY_TESTS,"Incomplete recovery matrix")
    require(all(type(c["http_checks"]) is int and c["http_checks"]>0 and c["sigkill_count"] in (0,1) and "baseline" in c["phases"] and "restored" in c["phases"] for c in cases),"Missing recovery scenario evidence")
    require(sum(c["http_checks"] for c in cases)==report["http_checks"] and sum(c["sigkill_count"] for c in cases)==9,"Inconsistent recovery totals")
    return {"tests":11,"real_sigkills":9,"http_checks":report["http_checks"]}

def scope_check(commit):
    require(v["COMMIT"].fullmatch(commit),"Invalid H7 commit")
    actual=subprocess.check_output(["git","-C",str(ROOT),"rev-parse","HEAD"],text=True).strip()
    require(actual==commit,"Wrong H7 checkout")
    changed=subprocess.check_output(["git","-C",str(ROOT),"diff","--name-only",HISTORY["H6"][1],commit],text=True).splitlines()
    require(set(changed)=={"deploy/home-v4/final-gate.py","deploy/home-v4/tests/test-final-gate.py",".github/workflows/quality-gate.yml","docs/release/HOME-V4-HOMOLOGATION.md"},"H7 scope differs from four approved paths")
    return sorted(changed)

def frontend_report(commit,run_id,temp,frontend,history):
    changes=scope_check(commit)
    packages={}
    for kind,p in PIN["packages"].items():
        original=temp/"home-h5-pinned"/kind
        candidate=temp/"home-v4-candidate"/kind
        outer=temp/"home-h5-pinned"/(kind+".artifact.zip")
        require(digest(outer.read_bytes())==p["artifact_sha256"],"Original artifact mismatch")
        old=v["verify"](original,kind,PIN["commit"],p["archive_sha256"])
        current=v["verify"](candidate,kind,commit,p["archive_sha256"])
        require(old["files"]==current["files"],"Current payload differs from approved H4")
        packages[kind]={"artifact_id":p["artifact_id"],"archive_sha256":p["archive_sha256"],"files":len(old["files"]),"bytes":sum(x["bytes"] for x in old["files"])}
    metrics=lighthouse([read_json(p) for p in sorted((frontend/"home-h3-lighthouse").glob("lhr-*.json"))])
    previous=counts_from_playwright(read_json(temp/"home-h7-browser.json"),68,dict.fromkeys(("desktop","tablet","mobile","small-mobile"),17))
    matrix_raw=temp/"home-h7-matrix.json"
    require(matrix_raw.read_bytes()==(frontend/"home-release-evidence/results.json").read_bytes(),"Archived matrix JSON differs from raw report")
    require((frontend/"home-release-evidence/report/index.html").is_file(),"Missing matrix HTML report")
    matrix=counts_from_playwright(read_json(matrix_raw),60,{f"{browser}-{width}":4 for browser in ("chromium","firefox","webkit") for width in (320,390,768,1024,1440)})
    return {"schema":1,"release":"home-v4.0","commit":commit,"run_id":run_id,"scope":"isolated_technical_only",
            "historical":history,"changed_paths":changes,"packages":packages,"lighthouse":metrics,
            "browser":{"existing":previous,"matrix":matrix,"total":128},
            "unit_tests":node_count((temp/"home-h7-unit.txt").read_text()),
            "npm_vulnerabilities":audit_count(read_json(temp/"home-h7-audit.json")),
            "package_tests":unittest_count((temp/"home-h7-package.txt").read_text(),21),
            "controller_tests":unittest_count((temp/"home-h5-controller-tests.txt").read_text(),23),
            "recovery":recovery(read_json(temp/"home-h6-recovery/summary.json")),
            "production_authorized":False,"production_blockers":BLOCKERS}

def finalize(front,commit,run_id,jobs):
    require(set(jobs)==JOBS and all(x=="success" for x in jobs.values()),"Current Quality Gate failed")
    require(front["schema"]==1 and front["release"]=="home-v4.0" and front["commit"]==commit and front["run_id"]==run_id and front["scope"]=="isolated_technical_only","Current evidence identity mismatch")
    require(front["production_authorized"] is False and front["production_blockers"]==BLOCKERS,"Production boundary mismatch")
    require(front["unit_tests"]==5 and front["npm_vulnerabilities"]==0 and front["package_tests"]==21 and front["controller_tests"]==23 and front["browser"]["total"]==128,"Missing technical evidence")
    require(front["browser"]["existing"]==dict.fromkeys(("desktop","tablet","mobile","small-mobile"),17) and front["browser"]["matrix"]=={f"{b}-{w}":4 for b in ("chromium","firefox","webkit") for w in (320,390,768,1024,1440)},"Incomplete browser evidence")
    require(front["changed_paths"]==sorted({"deploy/home-v4/final-gate.py","deploy/home-v4/tests/test-final-gate.py",".github/workflows/quality-gate.yml","docs/release/HOME-V4-HOMOLOGATION.md"}),"Final scope mismatch")
    targets={"performance":(.95,True),"accessibility":(.98,True),"best-practices":(.95,True),"seo":(1,True),"largest-contentful-paint":(2500,False),"cumulative-layout-shift":(.1,False)}
    require(set(front["lighthouse"])==set(targets),"Missing Lighthouse evidence")
    for key,(target,minimum) in targets.items():
        metric=front["lighthouse"][key]
        values=metric["values"]
        require(len(values)==3 and all(type(x) in (int,float) and math.isfinite(x) and x>=0 and (not minimum or x<=1) for x in values),"Invalid final metric")
        med=statistics.median(values)
        require(metric["target"]==target and metric["median"]==med and (med>=target if minimum else med<=target),"Final Lighthouse threshold: "+key)
    require(front["recovery"]["tests"]==11 and front["recovery"]["real_sigkills"]==9 and front["recovery"]["http_checks"]>=150,"Recovery totals failed")
    require(set(front["historical"])==set(HISTORY),"Missing stage history")
    for stage,(rid,sha) in HISTORY.items():
        require(front["historical"][stage]=={"run_id":rid,"commit":sha,"jobs":6},"History identity mismatch")
    require(set(front["packages"])==set(PIN["packages"]),"Missing package")
    for kind,p in PIN["packages"].items():
        x=front["packages"][kind]
        require(x["artifact_id"]==p["artifact_id"] and x["archive_sha256"]==p["archive_sha256"] and x["files"]==(10 if kind=="static" else 1),"Package identity mismatch")
    return {**front,"jobs":jobs,"technical_gate":"PASS","technical_stages":"H1-H7",
            "production_gate":"BLOCKED","production_authorized":False,
            "note":"Aggregate job still must complete successfully; no deployment action exists."}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("mode",choices=("frontend","finalize"))
    parser.add_argument("--out",type=Path,required=True)
    args=parser.parse_args()
    require(os.environ.get("GITHUB_ACTIONS")=="true" and os.environ.get("RUNNER_ENVIRONMENT")=="github-hosted","GitHub-hosted CI only")
    require(os.environ.get("GITHUB_REPOSITORY")==REPO and os.environ.get("GITHUB_REF")=="refs/heads/"+BRANCH,"Wrong repository or release branch")
    commit=os.environ["GITHUB_SHA"]
    run_id=int(os.environ["GITHUB_RUN_ID"])
    if args.mode=="frontend":
        temp=Path(os.environ["RUNNER_TEMP"])
        report=frontend_report(commit,run_id,temp,ROOT/"frontend-v3",fetch_history())
        compact=json.dumps(report,separators=(",",":"),sort_keys=True)
        with open(os.environ["GITHUB_OUTPUT"],"a",encoding="utf-8") as f:
            f.write("report="+compact+"\n")
    else:
        report=finalize(json.loads(os.environ["H7_FRONTEND_REPORT"]),commit,run_id,json.loads(os.environ["H7_JOB_RESULTS"]))
    args.out.parent.mkdir(parents=True,exist_ok=True)
    args.out.write_bytes(v["json_bytes"](report))
    print("H7",args.mode,"PASS; production remains BLOCKED")

if __name__=="__main__":
    main()
