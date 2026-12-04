#!/usr/bin/env python3
"""Verify package contents against exact checked-out plugin source."""
import subprocess
from pathlib import Path
import sys
import zipfile
expected = set(subprocess.check_output(["git","ls-files","wp-internals"],text=True).splitlines())
with zipfile.ZipFile(sys.argv[1]) as z:
    names=[i.filename for i in z.infolist() if not i.is_dir()]
    if len(names)!=len(set(names)) or set(names)!=expected or any(z.read(n)!=Path(n).read_bytes() for n in names):
        raise SystemExit("Package differs from reviewed source")
print("PASS: exact plugin tree bytes.")
