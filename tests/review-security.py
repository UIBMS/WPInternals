from pathlib import Path
import subprocess, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"));output.mkdir(parents=True,exist_ok=True)
html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample","security"],text=True)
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
        report=page.locator("#wpi-core-report")
        assert report.is_visible() and "Selected stored primitive grants" in report.inner_text()
        assert "does not establish active sessions" in report.inner_text()
        assert report.locator("table").count()==4
        assert report.get_by_text("Manage options",exact=True).is_visible()
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        assert not requests,requests
        page.screenshot(path=str(output/f"wpi-security-{width}.png"),full_page=True);page.close()
    browser.close()
print("PASS: 3 advanced security report layouts, bounded responsive tables, coverage and privacy labels, inert GET.")
