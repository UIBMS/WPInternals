"""UI-023: real browser request routing; fixture responses, no production requests."""
from pathlib import Path
import json
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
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
    return f'''<div id="wpi-dashboard" data-wpi-view="{view}" data-wpi-version="0.0.44" data-wpi-nav-nonce="{nonce}"><header class="wpi-header"><nav class="wpi-nav">{''.join(f'<a href="{base}&wpi_view={v}"'+(' aria-current="page"' if v==view else '')+f'>{v}</a>' for v in ['overview','database','components','settings'])}</nav></header><section><h2>{view} report</h2>{extra}<form id="filters" method="get" action="{base.split('?')[0]}"><input name="page" value="wp-internals" type="hidden"><input name="wpi_view" value="{view}" type="hidden"><input name="wpi_search" value="sample"><button>Filter</button></form><form id="action-form" method="post" action="{post}"><input type="hidden" name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="fixture"><button name="wpi_group" value="database">Run check</button></form><a href="https://example.invalid/wp-admin/plugins.php">Other admin</a></section><footer class="wpi-footer"><details><summary>About</summary></details></footer></div>'''
def envelope(**data):
    return json.dumps({"success":True,"data":{"version":"0.0.44",**data}})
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
        r.fulfill(status=200,content_type="text/html",body=page()+"<script src='/wp-content/plugins/wp-internals/assets/js/navigation.js?ver=0.0.44'></script>")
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
    browser.close()
print("PASS: persistent document/chrome, native GET filters, exact submitter POST, single mutation, history without POST replay, failure fallback.")
