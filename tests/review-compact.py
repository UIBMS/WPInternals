from pathlib import Path
import subprocess, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample","paused"],text=True)
for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
    path="wp-internals/assets/css/"+asset
    html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for width in [320,768,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000},color_scheme="dark",reduced_motion="reduce")
        requests=[]
        def route(r):
            if r.request.url=="http://example.invalid/fixture":
                r.fulfill(status=200,content_type="text/html",body=html)
            else:
                requests.append(r.request.url)
                r.abort()
        page.route("**/*",route)
        page.goto("http://example.invalid/fixture")
        page.add_script_tag(path=str(root/"wp-internals/assets/js/core-scan.js"))
        session=page.locator("#wpi-core-session")
        assert session.get_attribute("data-active")=="1"
        assert page.locator("#wpi-core-mode").count()==0
        assert session.locator("#wpi-core-auto").is_visible()
        assert session.locator("#wpi-core-auto").bounding_box()["height"]>=44
        assert not session.locator("#wpi-core-pause").is_visible()
        assert session.locator("button.primary:visible").count()==1
        assert session.locator('button[value="core_audit_continue"]').is_visible()
        assert page.locator("#wpi-core-quick-paused").is_visible()
        if width==1440:
            s=session.bounding_box(); summary=page.locator("#wpi-diagnostic-summary").bounding_box()
            assert abs(s["y"]-summary["y"])<=1 and abs(s["height"]-summary["height"])<=1,(s,summary)
        page.locator('label[for="wpi-diagnostic-select-2"]').click()
        pane=page.locator("#wpi-diagnostic-pane-2")
        assert pane.locator(".wpi-evidence-groups.panel").count()==1
        assert pane.locator(".wpi-evidence-card").count()==3
        assert pane.locator(".wpi-diagnostic-fact").count()==0
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        page.screenshot(path=str(output/f"wpi-compact-paused-{width}.png"),full_page=True)
        page.locator(".wpi-core-mode-help summary").click()
        assert page.locator(".wpi-core-help-grid p").first.evaluate("(el)=>parseFloat(getComputedStyle(el).fontSize)<=13.1")
        session.locator(".wpi-core-session-detail summary").click()
        assert session.locator('button[value="core_audit_continue"]').is_visible()
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        assert not requests,requests
        page.close()
    browser.close()
print("PASS: 3 compact paused-session layouts, equal-height desktop panels, one resume command, accessible disclosure, no automatic requests.")
