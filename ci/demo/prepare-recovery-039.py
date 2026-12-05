#!/usr/bin/env python3
"""Materialize the pinned previous source ZIP, verifying its already-recorded digest.
No network, secrets, or working-tree source are used. Fails before deployment if
the archive differs, and the review also compares every packaged file to Git.
"""
import hashlib
from pathlib import Path
import subprocess
import zipfile

previous = "184da14ec1119f36dcedce92b7574a7ac1d33a37"
digest = "7975f96aa42e3a572fe89d6165ca73e0180b954b6b84b9718bfcd8fd58bc6e44"
path = Path("ci/demo/recovery/wp-internals-0.0.39.zip")
subprocess.run(["git", "archive", "--format=zip", "--output="+str(path), previous, "wp-internals"], check=True)
if hashlib.sha256(path.read_bytes()).hexdigest() != digest:
    raise SystemExit("Previous reviewed recovery archive digest mismatch; stop before promotion.")
expected = set(subprocess.check_output(["git","ls-tree","-r","--name-only",previous,"wp-internals"],text=True).splitlines())
with zipfile.ZipFile(path) as archive:
    names = [entry.filename for entry in archive.infolist() if not entry.is_dir()]
    if len(names) != len(set(names)) or set(names) != expected or any(archive.read(name) != subprocess.check_output(["git","show",previous+":"+name]) for name in names):
        raise SystemExit("Previous recovery archive differs from exact Git source.")
print("PASS: verified previous v0.0.39 recovery digest and exact source bytes.")
