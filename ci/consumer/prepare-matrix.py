#!/usr/bin/env python3
"""Lock a complete, verified GHCR environment release and generate CI matrices."""
import argparse
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
REGISTRY = "ghcr.io/uibms/ci-php"
PHP = ("7.4", "8.0", "8.1", "8.2", "8.3", "8.4", "8.5")
DB = {
    "7.4": ("MariaDB 10.11", "mariadb:10.11"),
    "8.3": ("MySQL 8.4", "mysql:8.4"),
    "8.4": ("MariaDB 10.11", "mariadb:10.11"),
    "8.5": ("MySQL 8.4", "mysql:8.4"),
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def read_json(path):
    return json.loads(Path(path).read_text(encoding="utf-8"))


def validated(manifest, reports, source_revision):
    require(manifest["registry"] == REGISTRY and manifest["platform"] == "linux/amd64",
            "Unexpected registry or architecture")
    require(re.fullmatch(r"[a-f0-9]{40}", source_revision), "Invalid release source revision")
    definitions = manifest["environments"]
    require(len(definitions) == len(PHP) and {e["php"] for e in definitions} == set(PHP),
            "Environment manifest must contain all seven required versions exactly once")
    require(len(reports) == len(PHP) and {e["php_minor"] for e in reports} == set(PHP),
            "Require exactly seven distinct published reports")
    by_minor = {e["php_minor"]: e for e in reports}
    releases = set()
    hashes = set()
    refs = set()
    for definition in definitions:
        minor = definition["php"]
        report = by_minor[minor]
        require(report["schema"] == 1 and report["mode"] == "publish"
                and report["smoke"] == "passed", minor + ": not a passed publication")
        require(report["source_revision"] == source_revision, minor + ": source mismatch")
        require(re.fullmatch(re.escape(minor) + r"\.\d+(?:[-+][A-Za-z0-9.-]+)?",
                             report["php"]), minor + ": PHP runtime mismatch")
        require(report["wp_cli"] == manifest["wp_cli"], minor + ": WP-CLI mismatch")
        require(re.fullmatch(r"[a-fA-F0-9]{128}", report["wp_cli_sha512"]),
                minor + ": invalid tool checksum")
        hashes.add(report["wp_cli_sha512"].lower())
        require(report["wordpress"] == definition["wordpress"], minor + ": fixture mismatch")
        require((minor in DB) == (report["wordpress"] is not None),
                minor + ": inconsistent integration coverage")
        require(report["base_tag"] == definition["base"], minor + ": base tag mismatch")
        base_repository = definition["base"].rsplit(":", 1)[0]
        require(re.fullmatch(re.escape(base_repository) + r"@sha256:[a-f0-9]{64}",
                             report["base_reference"]), minor + ": invalid base digest")
        require(re.fullmatch(r"sha256:[a-f0-9]{64}", report["local_image_id"]),
                minor + ": invalid local image ID")
        ref = report["published_reference"]
        require(isinstance(ref, str) and
                re.fullmatch(re.escape(REGISTRY) + r"@sha256:[a-f0-9]{64}", ref),
                minor + ": missing or invalid immutable GHCR reference")
        refs.add(ref)
        tag = re.fullmatch(
            re.escape(REGISTRY + ":php-" + minor + "-" + source_revision)
            + r"-(\d+)-(\d+)", report["candidate_tag"])
        require(tag is not None, minor + ": invalid publication tag")
        releases.add(tag.groups())
    require(len(releases) == 1, "Reports must come from the same run and attempt")
    require(len(hashes) == 1, "WP-CLI checksums differ between images")
    require(len(refs) == len(PHP), "Duplicate image digest")
    run, attempt = next(iter(releases))
    return {
        "schema": 1, "source_revision": source_revision, "run_id": run,
        "run_attempt": attempt, "reports": [by_minor[p] for p in PHP],
    }


def matrices(lock):
    php = []
    integration = []
    for report in lock["reports"]:
        minor = report["php_minor"]
        row = {"php": minor, "image": report["published_reference"]}
        if minor in DB:
            row.update(wp=report["wordpress"], database=DB[minor][0], db_image=DB[minor][1])
            integration.append(row)
        else:
            php.append(row)
    require(len(php) == 3 and len(integration) == 4, "Incorrect coverage")
    return {"lint_matrix": {"include": php}, "integration_matrix": {"include": integration}}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--manifest", type=Path, default=ROOT / "ci/images/environments.json")
    parser.add_argument("--lock", type=Path, default=ROOT / "ci/consumer/images.lock.json")
    sub = parser.add_subparsers(dest="command", required=True)
    create = sub.add_parser("lock")
    create.add_argument("--source-revision", required=True)
    create.add_argument("reports", nargs="+", type=Path)
    sub.add_parser("matrix")
    args = parser.parse_args()
    manifest = read_json(args.manifest)
    if args.command == "lock":
        lock = validated(manifest, [read_json(p) for p in args.reports], args.source_revision)
        args.lock.write_text(json.dumps(lock, indent=2) + "\n", encoding="utf-8")
        print("Prepared release lock; verify the referenced successful publication run before committing.")
    else:
        lock = read_json(args.lock)
        expected = validated(manifest, lock["reports"], lock["source_revision"])
        require(lock == expected, "Lock metadata mismatch")
        for key, value in matrices(expected).items():
            print(key + "=" + json.dumps(value, separators=(",", ":")))


if __name__ == "__main__":
    main()
