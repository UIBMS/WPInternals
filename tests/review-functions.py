from pathlib import Path
import subprocess,os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"));output.mkdir(parents=True,exist_ok=True)
html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample","functions"],text=True)
for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
    path="wp-internals/assets/css/"+asset
    html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for width in [320,768,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
        requests=[]
        def route(r):
            if r.request.url=="http://example.invalid/fixture":r.fulfill(status=200,content_type="text/html",body=html)
            else:requests.append(r.request.url);r.abort()
        page.route("**/*",route);page.goto("http://example.invalid/fixture")
        page.add_script_tag(path=str(root/"wp-internals/assets/js/core-scan.js"))
        report=page.locator("#wpi-function-tests")
        assert report.is_visible() and "Internal function tests" in report.inner_text()
        assert report.locator("#wpi-function_latest").get_attribute("data-state")=="partial"
        assert report.locator("#wpi-function_cache").get_attribute("data-state")=="not_tested"
        assert report.locator("#wpi-function_media").get_attribute("data-state")=="not_tested"
        for label,cmd in [("Run local function tests","core_audit_function_tests"),("Test object cache","core_audit_cache_test"),("Test media processing","core_audit_media_test")]:
            button=report.get_by_role("button",name=label)
            assert button.is_visible() and button.get_attribute("value")==cmd
            assert button.evaluate("b=>b.form.method==='post'&&b.form.elements.namedItem('wpi_nonce')!==null")
        assert report.locator("#wpi-function_latest tr").count()==8
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        assert not requests,requests
        page.screenshot(path=str(output/f"wpi-functions-{width}.png"),full_page=True);page.close()
    browser.close()
print("PASS: 3 functional report layouts, independent native POST controls, available-first partial evidence and inert GET.")
