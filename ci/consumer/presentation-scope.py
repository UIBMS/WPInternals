"""Fail-closed routing for narrowly scoped presentation reviews."""
import subprocess, sys, re

CSS={"wp-internals/assets/css/admin.css"}
VERSION={"wp-internals/src/Admin/Menu.php","wp-internals/wp-internals.php","tests/navigation.php","tests/review-navigation.py"}
# Initial owner-approved UI-024 bootstrap only. CI, test and deployment
# changes after this exact starting point always default to full validation.
BOOTSTRAP={
    ("3fd08646a9a3c7a9d355cc151e6c45a24358a4eb","feature/ui-024-compact-header"): {
        ".github/workflows/ci.yml","ci/consumer/presentation-scope.py",
        "wp-internals/src/Admin/Dashboard.php","wp-internals/assets/js/navigation.js",
        "tests/review-header.py","tests/review.py",
    },
    ("c29c80a5dc8780226aad0f273ffc9b03f3af883e","demo/ui-024-044"): {
        ".github/workflows/ci.yml","ci/consumer/presentation-scope.py",
        "wp-internals/src/Admin/Dashboard.php","wp-internals/assets/js/navigation.js",
        "tests/review-header.py","tests/review.py",
        ".github/workflows/ui-024-promotion.yml",".github/workflows/demo-preview.yml",
        "ci/demo/deploy.py","ci/demo/prepare-recovery-043.py","ci/demo/preview-release.json",
    },
}
# UI-025: exact approved inventory renderer and meaningful replacement of the
# former multi-column-card geometry assertion. Full shared CSS browser gate,
# not the abbreviated header gate. Other PHP, scripts and tests remain full.
INVENTORY={
    ("4d5eeda6e9d55752b400c94b33744bc41570df1b","feature/ui-025-component-disclosures"): {
        "wp-internals/src/Admin/Components.php",
        "tests/review-components-mobile.py","tests/review-components.py",
        "ci/consumer/presentation-scope.py",
    },
    ("0f358339cc75fcb99fa9649eae21bb33e6314615","demo/ui-025-045"): {
        "wp-internals/src/Admin/Components.php",
        "tests/review-components-mobile.py","tests/review-components.py",
        "ci/consumer/presentation-scope.py",
        ".github/workflows/ui-025-promotion.yml",".github/workflows/demo-preview.yml",
        "ci/demo/deploy.py","ci/demo/prepare-recovery-044.py","ci/demo/preview-release.json",
    },
}
def documentation(path):
    return path in {"README.md","AGENTS.md","CONTRIBUTING.md"} or path.endswith(".md") and path.startswith(("project/","docs/"))
def git(*args):
    return subprocess.check_output(["git",*args])
def normalize(path,data):
    if path.endswith("/Menu.php"):
        return re.sub(rb"(?m)^(    const VERSION = ')0\.0\.\d+(';\s*)$",rb"\g<1>VERSION\2",data)
    if path.endswith("/wp-internals.php"):
        return re.sub(rb"(?m)^(\s*\* Version: )0\.0\.\d+$",rb"\g<1>VERSION",data)
    return re.sub(rb"0\.0\.\d+",b"0.0.VERSION",data)
def version_only(base,path):
    try:
        old=git("show",base+":"+path); new=git("show","HEAD:"+path)
        return old!=new and normalize(path,old)==normalize(path,new)
    except subprocess.CalledProcessError:
        return False
def classify(base,branch):
    if not re.fullmatch(r"[a-f0-9]{40}",base):
        return "full"
    try:
        git("merge-base","--is-ancestor",base,"HEAD")
        changed=set(x.decode("utf-8") for x in git("diff","--name-only","--no-renames","-z",base,"HEAD").split(b"\0") if x)
        code={p for p in changed if not documentation(p)}
        bootstrap=BOOTSTRAP.get((base,branch))
        inventory=INVENTORY.get((base,branch))
        allowed=CSS|VERSION|(bootstrap or set())|(inventory or set())
        if not code or not code<=allowed or not (code&CSS):
            return "full"
        if any(not version_only(base,p) for p in code&VERSION):
            return "full"
        return "header" if bootstrap is not None else "presentation"
    except (subprocess.CalledProcessError,UnicodeError):
        return "full"
if __name__=="__main__":
    print("scope="+(classify(sys.argv[1],sys.argv[2]) if len(sys.argv)==3 else "full"))
