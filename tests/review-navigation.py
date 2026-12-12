"""UI-023: real browser request routing; fixture responses, no production requests."""
from pathlib import Path
import json, re, subprocess
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[1]
script=(root/"wp-internals/assets/js/navigation.js").read_text()
advisory=(root/"wp-internals/assets/js/component-advisory.js").read_text()
base="https://example.invalid/wp-admin/admin.php?page=wp-internals"
post="https://example.invalid/wp-admin/admin-post.php"
def page(view="overview",nonce="fixture",category=""):
    extra=""
    if view=="components":
        extra=f'<a href="{base}&wpi_view=components&wpi_category=components.vulnerabilities">Vulnerabilities</a>'
        if category=="components.vulnerabilities":
            extra+=f'<form data-wpi-advisory-batch method="post" action="{post}"><input type="hidden" name="action" value="wpi_component_work"><input type="hidden" name="wpi_operation" value="advisory"><input type="checkbox" name="wpi_targets[]" value="one" checked><input type="checkbox" name="wpi_targets[]" value="two" checked><button name="wpi_batch" value="all" data-wpi-batch>Scan all eligible</button><p data-wpi-progress></p></form>'
    return f'''<div id="wpi-dashboard" data-wpi-view="{view}" data-wpi-version="0.0.51" data-wpi-nav-nonce="{nonce}"><header class="wpi-header"><nav class="wpi-nav">{''.join(f'<a href="{base}&wpi_view={v}"'+(' aria-current="page"' if v==view else '')+f'>{v}</a>' for v in ['overview','database','components','settings'])}</nav></header><section><h2>{view} report</h2>{extra}<form id="filters" method="get" action="{base.split('?')[0]}"><input name="page" value="wp-internals" type="hidden"><input name="wpi_view" value="{view}" type="hidden"><input name="wpi_search" value="sample"><button>Filter</button></form><form id="action-form" method="post" action="{post}"><input type="hidden" name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="fixture"><button name="wpi_group" value="database">Run check</button></form><a href="https://example.invalid/wp-admin/plugins.php">Other admin</a></section><footer class="wpi-footer"><details><summary>About</summary></details></footer></div>'''
def envelope(**data):
    return json.dumps({"success":True,"data":{"version":"0.0.51",**data}})
with sync_playwright() as p:
    browser=p.chromium.launch(args=["--no-sandbox"])
    tab=browser.new_page(viewport={"width":390,"height":844})
    calls=[]
    def handler(r):
        req=r.request; u=urlparse(req.url); q=parse_qs(u.query)
        if u.path.endswith("navigation.js"):
            r.fulfill(status=200,content_type="application/javascript",body=script);return
        if u.path.endswith("component-advisory.js"):
            r.fulfill(status=200,content_type="application/javascript",body=advisory);return
        if req.method=="POST" and u.path.endswith("admin-post.php") and req.headers.get("x-wpi-navigation")!="1":
            calls.append(("batch",req.url,req.post_data or ""))
            r.fulfill(status=200,content_type="application/json",body='{"state":"saved","message":"Recorded"}');return
        if req.headers.get("x-wpi-navigation")=="1":
            calls.append((req.method,req.url,req.post_data or ""))
            assert req.headers.get("x-wpi-nav-nonce")=="fixture"
            if req.method=="POST":
                assert "wpi_group" in req.post_data and "database" in req.post_data and "wpi_nonce" in req.post_data
                r.fulfill(status=200,content_type="application/json",body=envelope(location=base+"&wpi_view=database&wpi_run=saved"));return
            view=q.get("wpi_view",["overview"])[0]
            if q.get("wpi_search")==["failure"]:
                r.fulfill(status=503,content_type="text/plain",body="unavailable");return
            r.fulfill(status=200,content_type="application/json",body=envelope(html=page(view,category=q.get("wpi_category",[""])[0])));return
        r.fulfill(status=200,content_type="text/html",body=page()+"<script src='/wp-content/plugins/wp-internals/assets/js/navigation.js?ver=0.0.51'></script>")
    tab.route("https://example.invalid/**",handler)
    tab.goto(base)
    tab.evaluate("window.documentMarker=42; window.oldHeader=document.querySelector('.wpi-header'); window.oldFooter=document.querySelector('.wpi-footer')")
    tab.get_by_role("link",name="components",exact=True).click()
    tab.get_by_role("heading",name="components report").wait_for()
    assert tab.evaluate("window.documentMarker===42 && oldHeader===document.querySelector('.wpi-header') && oldFooter===document.querySelector('.wpi-footer')")
    assert "wpi_view=components" in tab.url
    tab.get_by_role("button",name="Filter").click()
    tab.wait_for_url("**wpi_search=sample")
    tab.get_by_role("button",name="Run check").click()
    tab.get_by_role("heading",name="database report").wait_for()
    assert "wpi_run=saved" in tab.url and len([c for c in calls if c[0]=="POST"])==1
    tab.go_back();tab.get_by_role("heading",name="components report").wait_for()
    tab.go_forward();tab.get_by_role("heading",name="database report").wait_for()
    assert len([c for c in calls if c[0]=="POST"])==1
    tab.locator("[name=wpi_search]").fill("failure")
    tab.get_by_role("button",name="Filter").click()
    tab.get_by_text("Could not load this section.",exact=False).wait_for()
    assert tab.get_by_role("heading",name="database report").is_visible()
    assert tab.get_by_role("link",name="Open page normally").is_visible()
    assert tab.evaluate("window.documentMarker===42")
    tab.get_by_role("link",name="components",exact=True).click()
    tab.get_by_role("link",name="Vulnerabilities").click()
    tab.wait_for_url("**wpi_category=components.vulnerabilities")
    tab.wait_for_function("typeof wpiInitComponentAdvisory==='function'")
    tab.get_by_role("button",name="Scan all eligible").click()
    tab.wait_for_function("document.querySelector('[data-wpi-progress]').textContent.includes('Checking')")
    tab.get_by_role("link",name="overview",exact=True).click()
    tab.get_by_role("heading",name="overview report").wait_for()
    tab.wait_for_timeout(1000)
    assert len([c for c in calls if c[0]=="batch"])==1,"Detached advisory batch continued"
    assert tab.evaluate("window.documentMarker===42")

    # A real PHP-rendered active Core scan intentionally has no start selector.
    # Exercise the actual scanner module through AJAX navigation, not a standalone
    # script fixture. Both explicit auto-start and manual continuation must work.
    core_script=(root/"wp-internals/assets/js/core-scan.js").read_text()
    def core_fixture(state):
        return subprocess.check_output(
            ["php",str(root/"tests/render-dashboard.php"),"core","sample",state],
            text=True
        ).replace("http://example.invalid","https://example.invalid")
    core_idle=core_fixture("ready")
    core_active=core_fixture("fourth")
    assert 'id="wpi-core-mode"' in core_idle and 'id="wpi-core-mode"' not in core_active
    assert 'data-active="1"' in core_active
    core_url=base+"&wpi_view=core"
    nav_asset="/wp-content/plugins/wp-internals/assets/js/navigation.js?ver=0.0.51"
    scan_id="a"*32
    for automatic in (True,False):
        scan=browser.new_page(viewport={"width":1440,"height":1000})
        started=[False]
        posts=[]
        errors=[]
        scan.on("pageerror",lambda e:errors.append(str(e)))
        def scan_handler(r):
            req=r.request; u=urlparse(req.url)
            if u.path.endswith("navigation.js"):
                r.fulfill(status=200,content_type="application/javascript",body=script);return
            if u.path.endswith("core-scan.js"):
                r.fulfill(status=200,content_type="application/javascript",body=core_script);return
            if u.path.endswith(".css"):
                r.fulfill(status=200,content_type="text/css",body="");return
            if req.method=="POST":
                assert u.path=="/wp-admin/admin-post.php"
                body=req.post_data or ""
                if req.headers.get("x-wpi-navigation")=="1":
                    assert not started[0] and "core_audit_deep" in body
                    token=re.search(r'name="wpi_auto_token"\r?\n\r?\n([a-f0-9]{32})',body)
                    assert bool(token)==automatic
                    posts.append("start")
                    started[0]=True
                    suffix="&wpi_autostart="+token.group(1)+"&wpi_auto_scan="+scan_id if token else ""
                    r.fulfill(status=200,content_type="application/json",body=envelope(location=core_url+"&wpi_run=saved"+suffix));return
                assert started[0] and "core_audit_continue" in body and "wpi_async" in body
                posts.append("continue")
                step=posts.count("continue")
                if step<=3:
                    session=dict(scan_id=scan_id,phase="file_survey" if step<=2 else "file_finalize",completed_stages=5,saved_steps=40+step,expected=3200,processed=3200,inventory_entries=3400,file_entries=100*step,file_bytes=2000000*step,file_dirs_done=step,unavailable_stages=0,updated_at="2026-12-11 10:00:00")
                    r.fulfill(status=200,json={"success":True,"data":{"session":session,"phase_label":"Core file and permission survey","active":True,"wait_seconds":0}});return
                r.fulfill(status=409,json={"success":False,"data":{"outcome":"busy"}});return
            html=core_active if started[0] else core_idle
            if req.headers.get("x-wpi-navigation")=="1":
                r.fulfill(status=200,content_type="application/json",body=envelope(html=html));return
            r.fulfill(status=200,content_type="text/html",body=html.replace("</body>",f'<script src="{nav_asset}"></script></body>'))
        scan.route("https://example.invalid/**",scan_handler)
        scan.goto(core_url)
        scan.locator("#wpi-core-mode").select_option("core_audit_deep")
        expect(scan.locator("#wpi-core-auto-choice")).to_be_visible()
        if not automatic:
            scan.locator("#wpi-core-autocontinue").uncheck()
        scan.locator("#wpi-core-start").click()
        panel=scan.locator("#wpi-core-session")
        expect(panel).to_be_visible()
        expect(scan.locator("#wpi-core-mode")).to_have_count(0)
        if automatic:
            expect(panel.locator("#wpi-core-auto-status")).to_contain_text("Another request is running")
            assert posts==["start","continue","continue","continue","continue"]
        else:
            expect(panel.locator("#wpi-core-auto")).to_be_visible()
            assert posts==["start"]
            panel.locator('button[value="core_audit_continue"]').click()
            expect(panel.locator("#wpi-core-auto-status")).to_contain_text("One step saved")
            assert posts==["start","continue"]
        expect(panel.locator('[data-core-field="saved_steps"]')).to_have_text("43" if automatic else "41")
        expect(panel.locator('[data-progress-phase="file"] [data-core-field="file_entries"]')).to_have_text("300" if automatic else "100")
        assert "wpi_autostart" not in scan.url
        before_reload=list(posts)
        scan.reload()
        expect(scan.locator("#wpi-core-auto")).to_be_visible()
        assert posts==before_reload,"An ordinary reload must not automatically resume a saved scan"
        assert not errors,errors
        scan.close()
    browser.close()
print("PASS: persistent document/chrome, native GET filters, exact submitter POST, single mutation, history without POST replay, failure fallback, real active Core scanner mount and explicit continuation.")
