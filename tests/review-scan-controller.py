"""WPDI-02 browser request-flow regression; synthetic server responses, no live website."""
from pathlib import Path
import json, os, re, subprocess
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
script=(root/"wp-internals/assets/js/core-scan.js").read_text()
def fixture(mode):
    html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample",mode],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
    return html.replace("</body>","<script>"+script+"</script></body>")
idle=fixture("ready")
paused=fixture("fourth")
origin="https://example.invalid"
# Fixture's admin_url is intentionally HTTP, so rewrite its same-origin URLs for
# the HTTPS secure-context test (crypto and sessionStorage).
idle=idle.replace("http://example.invalid",origin)
paused=paused.replace("http://example.invalid",origin)
sid="a"*32
base=origin+"/wp-admin/admin.php?page=wp-internals&wpi_view=core"
def response(i):
    # Stage four completes, then multiple filesystem requests keep the same
    # completed-stage count. Every successful POST still advances saved_steps.
    phase="file_survey" if i<6 else "file_finalize"
    s=dict(scan_id=sid,phase=phase,completed_stages=4,saved_steps=40+i,
           expected=3200,processed=3200,inventory_entries=3400,
           file_entries=max(0,(i-1)*100),file_bytes=max(0,(i-1)*2000000),
           file_dirs_done=max(0,i-1),unavailable_stages=0,
           updated_at="2026-12-04 10:00:00")
    return {"success":True,"data":{"session":s,"phase_label":"Core file and permission survey","active":True,"wait_seconds":0}}
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for width in (320,768,1440):
        page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
        posts=[];reads=[];errors=[]
        page.on("pageerror",lambda e:errors.append(str(e)))
        def route(r):
            if r.request.method=="POST":
                posts.append(r.request.post_data or "")
                assert 'name="wpi_group"' in posts[-1] and "core_audit_continue" in posts[-1]
                if len(posts)==7:
                    r.fulfill(status=409,json={"success":False,"data":{"outcome":"restricted","reason":"no_progress"}})
                else:r.fulfill(status=200,json=response(len(posts)))
            else:
                reads.append(r.request.url)
                r.fulfill(status=200,content_type="text/html",body=paused)
        page.route("**/*",route);page.goto(base)
        panel=page.locator("#wpi-core-session")
        nxt=panel.locator('button[value="core_audit_continue"]')
        expect(nxt).to_be_visible()
        expect(page.locator("#wpi-core-quick-result")).to_contain_text("11 / 11 recorded")
        assert not posts
        for i in range(1,7):
            nxt.click()
            expect(panel.locator('[data-core-field="saved_steps"]')).to_have_text(str(40+i))
            expect(panel.locator('[data-progress-phase="file"]')).to_be_visible()
            expect(panel.locator('[data-progress-phase="hash"]')).to_be_hidden()
            expect(panel.locator('[data-progress-phase="file"] [data-core-field="file_entries"]')).to_have_text(str((i-1)*100))
            expect(nxt).to_be_enabled()
            assert len(posts)==i
        page.screenshot(path=str(output/f"wpi-fourth-stage-progress-{width}.png"),full_page=True)
        nxt.click()
        expect(panel.locator("#wpi-core-auto-status")).to_contain_text("made no progress")
        expect(nxt).to_be_enabled()
        assert len(posts)==7 and not errors
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        page.close()
    # Full explicit form-start -> one-use redirect -> automatic continuation.
    for automatic in (True,False):
        page=browser.new_page(viewport={"width":1440,"height":1000})
        posts=[];errors=[];started=[False]
        page.on("pageerror",lambda e:errors.append(str(e)))
        def route(r):
            if r.request.method!="POST":
                r.fulfill(status=200,content_type="text/html",body=paused if started[0] else idle)
                return
            body=r.request.post_data or "";posts.append(body)
            if not started[0]:
                assert "core_audit_deep" in body
                token=re.search(r"wpi_auto_token=([a-f0-9]{32})",body)
                assert bool(token)==automatic
                started[0]=True
                suffix="&wpi_autostart="+token[1]+"&wpi_auto_scan="+sid if token else ""
                r.fulfill(status=303,headers={"Location":base+"&wpi_run=saved"+suffix})
            else:
                assert "core_audit_continue" in body
                r.fulfill(status=409,json={"success":False,"data":{"outcome":"busy"}})
        page.route("**/*",route);page.goto(base)
        page.locator("#wpi-core-mode").select_option("core_audit_deep")
        expect(page.locator("#wpi-core-auto-choice")).to_be_visible()
        if not automatic:page.locator("#wpi-core-autocontinue").uncheck()
        page.locator("#wpi-core-start").click()
        expect(page.locator("#wpi-core-session")).to_be_visible()
        if automatic:
            expect(page.locator("#wpi-core-auto-status")).to_contain_text("Another request is running")
            assert len(posts)==2
            page.reload()
            expect(page.locator("#wpi-core-auto")).to_be_visible()
            assert len(posts)==2,"Reload must not rearm the completed start token"
        else:
            expect(page.locator("#wpi-core-auto")).to_be_visible()
            assert len(posts)==1
        assert not errors,errors
        page.close()
    browser.close()
print("PASS: 3 fourth-stage manual layouts and 2 explicit automatic/manual start cases; no-progress, busy, one-use token and ordinary reload verified.")
