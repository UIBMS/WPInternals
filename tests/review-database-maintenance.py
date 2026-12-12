"""POL-06 actual native PHP markup, no real database requests in browser fixtures."""
from pathlib import Path
import json, os, subprocess
from urllib.parse import urlparse, parse_qs
from email.parser import BytesParser
from email.policy import default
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
CASES={k:markup(k) for k in ("","maintenance-preview","maintenance-table","maintenance-empty","maintenance-result","maintenance-partial","maintenance-started","maintenance-restricted")}
OPS=("transients","spam","trash_comments","auto_drafts","trash_posts","revisions","autosaves","orphan_postmeta","orphan_commentmeta","orphan_termmeta","orphan_relationships")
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
                    assert root.locator("form").count()==12
                    manager=root.locator("#wpi-db-cleanup-manager")
                    assert manager.locator("input[type=radio]").count()==0
                    assert manager.locator("[data-db-cleanup-button]").count()==len(OPS)
                    assert manager.locator("[data-db-cleanup-status='unknown']").count()==len(OPS)
                    assert manager.locator("[name=keep]").count()==1
                    for op in OPS:
                        row=manager.locator(f'[data-db-cleanup="{op}"]')
                        button=row.locator(f'[data-db-cleanup-button="{op}"]')
                        assert button.is_visible() and button.bounding_box()["height"]>=44
                        assert button.evaluate("(b)=>{let f=new FormData(b.form);return [f.get('operation'),f.get('action'),f.get('wpi_db_intent'),!!f.get('wpi_nonce'),f.has('keep')]}")==[op,"wpi_database_maintenance","preview",True,op=="revisions"]
                    expect(manager.locator('input[name=keep]')).to_have_value("5")
                    geometry(page)
                    root.get_by_text("Table maintenance",exact=True).click()
                    assert root.locator("select[name=table] option").count()==10
                    assert root.locator("[data-db-maint-execute]").count()==0
                elif case in ("maintenance-preview","maintenance-table"):
                    assert root.locator("[data-db-maint-preview]").count()==1
                    if case=="maintenance-preview":
                        expect(root.locator('[data-db-cleanup="revisions"] [data-db-cleanup-status]')).to_contain_text("2 eligible in this window")
                        assert root.locator('[data-db-cleanup="revisions"] [data-db-maint-preview]').count()==1
                    else:
                        assert root.locator("[data-db-cleanup] [data-db-maint-preview]").count()==0
                    expect(root.locator("[name=wpi_db_confirm]")).not_to_be_checked()
                    expect(root.locator("[name=wpi_db_backup]")).not_to_be_checked()
                    assert root.locator("form").filter(has=page.locator("[data-db-maint-execute]")).count()==1
                    assert root.locator("[data-db-maint-execute]").evaluate("(e)=>!e.form.checkValidity()")
                    root.locator("[name=wpi_db_backup]").check()
                    root.locator("[name=wpi_db_confirm]").check()
                    assert root.locator("[data-db-maint-execute]").evaluate("(e)=>e.form.checkValidity()")
                elif case=="maintenance-empty":
                    assert root.locator("[data-db-maint-execute]").count()==0
                    assert "No eligible target" in root.inner_text()
                    expect(root.locator('[data-db-cleanup="revisions"] [data-db-cleanup-status]')).to_contain_text("0 eligible in this window")
                elif case in ("maintenance-result","maintenance-partial","maintenance-started"):
                    row=root.locator('[data-db-cleanup="revisions"]')
                    state={"maintenance-result":"completed","maintenance-partial":"partial","maintenance-started":"started"}[case]
                    value={"completed":"2","partial":"1","started":"0"}[state]
                    expect(row.locator("[data-db-cleanup-status]")).to_have_attribute("data-db-cleanup-status",state)
                    expect(row.locator("[data-db-cleanup-status]")).to_contain_text("2 removed in last operation" if state=="completed" else value+" of 2 confirmed removed")
                    assert root.locator("progress").get_attribute("value")==value
                    assert row.get_by_text("Preview next window",exact=True).count()==(1 if state=="completed" else 0)
                    assert root.locator("[data-db-maint-execute]").count()==0
                    assert root.locator('[data-db-cleanup="spam"] [data-db-cleanup-status="unknown"]').count()==1
                geometry(page)
                if width in (320,1440) and case in ("maintenance-preview","maintenance-result"):page.screenshot(path=str(OUT/f"pol06-{engine}-{width}-{case}.png"),full_page=True)
                page.close();n+=1
        browser.close()
    print(f"PASS: POL-06 {n} actual layouts, independent cleanup buttons, inline previews, verified/partial/unknown results, native confirmation and responsive geometry across three engines.")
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
            message=BytesParser(policy=default).parsebytes(("Content-Type: "+req.headers["content-type"]+"\r\n\r\n").encode()+req.post_data_buffer)
            fields={part.get_param("name",header="content-disposition"):part.get_content() for part in message.iter_parts()}
            posts.append(fields)
            assert fields["action"]=="wpi_database_maintenance" and fields["wpi_nonce"]
            assert req.headers.get("x-wpi-navigation")=="1"
            if fields["wpi_db_intent"]=="preview":
                assert fields["operation"]=="revisions" and fields["keep"]=="3"
                target="maintenance-preview"
            else:
                assert fields["wpi_db_intent"]=="execute" and fields["wpi_db_confirm"]=="1" and fields["wpi_db_backup"]=="1"
                target="maintenance-result"
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"location":BASE+"&wpi_case="+target+"&wpi_db_result="+("preview" if target=="maintenance-preview" else "completed")}}));return
        case=parse_qs(u.query).get("wpi_case",[""])[0];html=CASES[case]
        if req.headers.get("x-wpi-navigation")=="1":
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":html}}));return
        r.fulfill(content_type="text/html",body=html+"<script src='/navigation.js'></script>")
    page.route("http://example.invalid/**",route);page.goto(BASE)
    root=section(page);row=root.locator('[data-db-cleanup="revisions"]')
    row.locator("input[name=keep]").fill("3")
    row.locator("[data-db-cleanup-button]").click()
    expect(row.locator("[data-db-maint-preview]")).to_be_visible()
    expect(row.locator("[data-db-cleanup-status]")).to_contain_text("2 eligible in this window")
    expect(row.locator("input[type=number][name=keep]")).to_have_value("3")
    expect(row.locator("[data-db-maint-review-heading]")).to_be_focused()
    assert len(posts)==1
    root.locator("[data-db-maint-execute]").click();assert len(posts)==1
    root.locator("[name=wpi_db_backup]").check();root.locator("[name=wpi_db_confirm]").check()
    root.locator("[data-db-maint-execute]").click()
    expect(root.locator("progress")).to_be_visible()
    expect(row.locator("[data-db-cleanup-status]")).to_contain_text("2 removed in last operation")
    expect(row.locator("[data-db-cleanup-status]")).to_be_focused()
    next_button=row.get_by_text("Preview next window",exact=True)
    expect(next_button).to_be_visible()
    assert next_button.evaluate("(b)=>{let f=new FormData(b.form);return [f.get('operation'),f.get('keep'),f.get('cursor')]}")==["revisions","3","24:0"]
    assert row.locator("[data-db-maint-execute]").count()==0
    assert len(posts)==2
    page.go_back();expect(root.locator("[data-db-maint-preview]")).to_be_visible()
    assert len(posts)==2
    page.close();browser.close()
    print("PASS: POL-06 individual button posts exact operation/retention; inline preview and result automatically update without replay, with restored focus.")
