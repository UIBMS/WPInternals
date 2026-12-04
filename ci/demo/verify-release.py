#!/usr/bin/env python3
"""Check all pinned recovery and release archives locally, without credentials or network."""
from pathlib import Path
import sys
from deploy import RELEASE, RECOVERY, TARGET, checked_zip

target = RELEASE["target"]
checked_zip(Path(sys.argv[1]), TARGET, target["sha256"])
for version, digest in RECOVERY.items():
    checked_zip(Path("ci/demo/recovery") / ("wp-internals-" + version + ".zip"), version, digest)
print("PASS: pinned target and all recovery archives match their version, SHA-256 and ZIP integrity.")
