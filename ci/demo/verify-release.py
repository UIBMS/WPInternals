#!/usr/bin/env python3
"""Validate pinned CI provenance and exact plugin tree without accessing site secrets."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import zipfile
ROOT = Path(__file__).resolve().parents[2]
REPO = "UIBMS/WPInternals"
def fail(message):
    raise SystemExit(message)
def require(ok, message):
    if not ok:
        fail(message)
def api(path):
    return json.loads(subprocess.check_output(["gh", "api", "/repos/" + REPO + "/" + path], text=True))
def provenance(r):
    run = api("actions/runs/" + str(r["run"]))
    require(run["head_sha"] == r["head"] and run["conclusion"] == "success" and run["status"] == "completed"
            and run["event"] == "pull_request" and run["name"] == "Foundation CI",
            "Expected successful CI run not found.")
    jobs = api("actions/runs/" + str(r["run"]) + "/jobs?per_page=100")
    require(jobs["total_count"] == 8 and len(jobs["jobs"]) == 8
            and all(j["conclusion"] == "success" and j["status"] == "completed" for j in jobs["jobs"]),
            "Mandatory eight-job validation not confirmed.")
    pr = api("pulls/" + str(r["pr"]))
    require(pr["merged"] and pr["base"]["ref"] == "main" and pr["head"]["sha"] == r["head"],
            "Validated PR was not merged.")
def files(r, directory, compare):
    p = ROOT / directory / ("wp-internals-" + r["version"] + ".zip")
    require(hashlib.sha256(p.read_bytes()).hexdigest() == r["sha256"], "Pinned ZIP digest mismatch.")
    if compare:
        expected = set(subprocess.check_output(["git", "ls-files", "wp-internals"], text=True).splitlines())
        with zipfile.ZipFile(p) as z:
            names = [i.filename for i in z.infolist() if not i.is_dir()]
            require(len(names) == len(set(names)) and set(names) == expected, "ZIP file set differs from merged plugin tree.")
            require(all(z.read(n) == (ROOT / n).read_bytes() for n in names), "ZIP file bytes differ from merged plugin tree.")
def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--files", action="store_true")
    args = parser.parse_args()
    release = json.loads((ROOT / "ci/demo/release.json").read_text())
    target, previous = release["target"], release["previous"]
    require(target["version"] == "0.0.7" and previous["version"] == "0.0.6", "Unexpected deployment versions.")
    if args.files:
        files(target, "candidate", True)
        files(previous, "previous", False)
        print("PASS: pinned ZIPs and exact merged plugin source bytes.")
    else:
        provenance(target)
        provenance(previous)
        print("run=" + str(target["run"]))
        print("previous_run=" + str(previous["run"]))
if __name__ == "__main__":
    main()
