"""Verify immutable Helena evidence and the authorized closure diff."""
import argparse
import json
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parents[2]
REPOSITORY = "PrintiumStudio/lirocha-cleaning-services"
BASE = "463e84acaf18b831abe426891f78f82dd0d36523"
STAGES = (
    "HAI-01", "HAI-02", "HAI-02A", "HAI-03", "HAI-04", "HAI-05",
    "HAI-06", "HAI-07", "HAI-08", "HAI-09", "HAI-10", "HAI-11",
)
PATHS = {
    ".github/workflows/helena-closure-quality-gate.yml",
    "docs/helena/HAI-12-CLOSURE.md",
    "helena/closure/acceptance.json",
    "helena/closure/verify.py",
}


def require(condition, description):
    if not condition:
        raise ValueError(description)


def command(*arguments):
    return subprocess.check_output(arguments, cwd=ROOT, text=True, timeout=45)


def verify_run(run_id, stage, dedicated):
    run = json.loads(command("gh", "api", f"repos/{REPOSITORY}/actions/runs/{run_id}"))
    require(run.get("id") == run_id, f"Run ID mismatch: {run_id}")
    require(run.get("head_sha") == stage["commit"], f"Commit mismatch: {run_id}")
    require(run.get("status") == "completed" and run.get("conclusion") == "success",
            f"Run did not pass: {run_id}")
    name = run.get("name", "")
    expected = re.fullmatch(r"Helena " + re.escape(stage["id"]) + r" .*Quality Gate", name)
    require(bool(expected) if dedicated else name == "Quality Gate", f"Wrong workflow: {run_id}")


def validate(manifest, online):
    require(manifest["schema"] == 1 and manifest["repository"] == REPOSITORY
            and manifest["base"] == BASE and manifest["mode"] == "synthetic_lab",
            "Unexpected closure base or mode")
    require(manifest["closure"] == {
        "id": "HAI-12", "required_gates": ["Helena HAI-12 Closure Quality Gate", "Quality Gate"],
    }, "Unexpected closure gates")
    stages = manifest["previous_stages"]
    require(tuple(stage["id"] for stage in stages) == STAGES, "Stage sequence mismatch")
    previous = None
    seen_runs = set()
    for stage in stages:
        sha = stage["commit"]
        require(isinstance(sha, str) and re.fullmatch(r"[0-9a-f]{40}", sha),
                f"Invalid commit for {stage['id']}")
        require(isinstance(stage["criterion"], str) and stage["criterion"].strip(),
                f"Missing criterion for {stage['id']}")
        if previous is not None:
            require(previous != sha, f"Repeated commit for {stage['id']}")
            command("git", "merge-base", "--is-ancestor", previous, sha)
        previous = sha
        for key in ("dedicated_run", "general_run"):
            run_id = stage[key]
            require(type(run_id) is int and run_id > 0 and run_id not in seen_runs,
                    f"Invalid or repeated run ID for {stage['id']}")
            seen_runs.add(run_id)
            if online:
                verify_run(run_id, stage, dedicated=key == "dedicated_run")
    require(previous == BASE, "HAI-11 evidence must be the closure base")
    command("git", "merge-base", "--is-ancestor", BASE, "HEAD")
    actual = command("git", "diff", "--name-status", "--no-renames", BASE, "HEAD").splitlines()
    require(len(actual) == len(PATHS) and set(actual) == {f"A\t{path}" for path in PATHS},
            "Commit must contain only the four authorized additions")
    print(f"Helena closure: 12 ancestor stages, four additive paths"
          f"{', 24 successful same-stage runs' if online else ''}: PASS")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--verify-runs", action="store_true", help="Verify historical runs with GitHub Actions")
    arguments = parser.parse_args()
    try:
        with (ROOT / "helena/closure/acceptance.json").open(encoding="utf-8") as source:
            validate(json.load(source), arguments.verify_runs)
    except (KeyError, TypeError, ValueError, OSError, subprocess.SubprocessError) as error:
        parser.exit(1, f"Closure verification failed: {error}\n")
