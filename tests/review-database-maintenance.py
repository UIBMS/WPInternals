"""POL-06 actual native PHP markup, no real database requests in browser fixtures."""
from pathlib import Path
import json, os, subprocess
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review"));OUT.mkdir(parents=True,exist_ok=True)
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals&wpi_view=database"
NAV=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
DB=(ROOT/"wp-internals/assets/js/database-performance.js").read_text()
def markup(case=""):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),"database","sample",case],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return html
CASES={k:markup(k) for k in ("","maintenance-preview","maintenance-table","maintenance-empty","maintenance-result","maintenance-restricted")}
def geometry(page):
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    root=page.locator("#wpi-db-maintenance")
    assert root.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
def section(page):
    return page.locator("#wpi-db-maintenance")
with sync_playwright() as pw:
    n=0
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(pw,engine).launch()
        for width in (320,768,1440):
            for case in CASES:
                page=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                page.set_content(CASES[case])
                root=section(page);geometry(page)
                if case=="maintenance-restricted":
                    assert root.locator("form").count()==0
                    assert "restricted" in root.inner_text()
                elif case=="":
                    assert root.locator("form").count()==2
                    root.get_by_text("Cleanup manager",exact=True).click()
                    assert root.locator("input[name=operation]").count()==15
                    root.locator('input[value="revisions"]').check()
                    expect(root.locator('input[name=keep]')).to_have_value("5")
                    geometry(page)
                    root.get_by_text("Table maintenance",exact=True).click()
                    assert root.locator("select[name=table] option").count()==10
                    assert root.locator("[data-db-maint-execute]").count()==0
                elif case in ("maintenance-preview","maintenance-table"):
                    assert root.locator("[data-db-maint-preview]").count()==1
                    expect(root.locator("[name=wpi_db_confirm]")).not_to_be_checked()
                    expect(root.locator("[name=wpi_db_backup]")).not_to_be_checked()
                    assert root.locator("form").filter(has=root.locator("[data-db-maint-execute]")).count()==1
                    assert root.locator("[data-db-maint-execute]").evaluate("(e)=>!e.form.checkValidity()")
                    root.locator("[name=wpi_db_backup]").check()
                    root.locator("[name=wpi_db_confirm]").check()
                    assert root.locator("[data-db-maint-execute]").evaluate("(e)=>e.form.checkValidity()")
                elif case=="maintenance-empty":
                    assert root.locator("[data-db-maint-execute]").count()==0
                    assert "No eligible target" in root.inner_text()
                elif case=="maintenance-result":
                    assert root.locator("progress").get_attribute("value")=="2"
                    assert root.get_by_text("Preview next window",exact=True).is_visible()
                    assert root.locator("[data-db-maint-execute]").count()==0
                geometry(page)
                if width in (320,1440) and case in ("maintenance-preview","maintenance-result"):page.screenshot(path=str(OUT/f"pol06-{engine}-{width}-{case}.png"),full_page=True)
                page.close();n+=1
        browser.close()
    print(f"PASS: POL-06 {n} actual layouts, native selection, required confirmations, empty/restricted states and retained progress across three engines.")
    browser=pw.chromium.launch()
    page=browser.new_page(viewport={"width":1440,"height":920},reduced_motion="reduce")
    posts=[]
    # Only the existing navigation controller sends explicit user submissions.
    def route(r):
        req=r.request;u=urlparse(req.url)
        if u.path.endswith("navigation.js"):r.fulfill(content_type="application/javascript",body=NAV);return
        if u.path.endswith("database-performance.js"):r.fulfill(content_type="application/javascript",body=DB);return
        if req.method=="POST":
            assert u.path.endswith("/admin-post.php")
            fields=req.post_data or ""
            posts.append(fields)
            assert "wpi_database_maintenance" in fields and "wpi_nonce" in fields
            assert req.headers.get("x-wpi-navigation")=="1"
            target="maintenance-preview" if "preview" in fields else "maintenance-result"
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"location":BASE+"&wpi_case="+target}}));return
        case=parse_qs(u.query).get("wpi_case",[""])[0];html=CASES[case]
        if req.headers.get("x-wpi-navigation")=="1":
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":html}}));return
        r.fulfill(content_type="text/html",body=html+"<script src='/navigation.js'></script>")
    page.route("http://example.invalid/**",route);page.goto(BASE)
    root=section(page);root.get_by_text("Cleanup manager",exact=True).click()
    root.locator('input[value="revisions"]').check()
    root.get_by_text("Preview cleanup",exact=True).click()
    expect(root.locator("[data-db-maint-preview]")).to_be_visible()
    assert len(posts)==1
    root.locator("[data-db-maint-execute]").click();assert len(posts)==1
    root.locator("[name=wpi_db_backup]").check();root.locator("[name=wpi_db_confirm]").check()
    root.locator("[data-db-maint-execute]").click()
    expect(root.locator("progress")).to_be_visible()
    assert len(posts)==2
    page.go_back();expect(root.locator("[data-db-maint-preview]")).to_be_visible()
    assert len(posts)==2
    page.close();browser.close()
    print("PASS: POL-06 one explicit preview POST, required consent, one execute POST, history does not replay mutation.")
