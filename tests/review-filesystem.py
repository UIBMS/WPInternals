from pathlib import Path
import subprocess, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for mode in ("file_permissions","file_changes"):
        html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample",mode],text=True)
        for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
            path="wp-internals/assets/css/"+asset
            html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
        for width in [320,768,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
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
            report=page.locator("#wpi-core-report")
            assert report.is_visible() and "3 changed paths" in report.inner_text()
            assert report.locator("table tbody tr").count()==(3 if mode=="file_changes" else 1)
            assert ("Content fingerprint changed" if mode=="file_changes" else "Other-write mode") in report.inner_text()
            assert report.locator('a[aria-current="true"]').count()==1
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
            assert not requests,requests
            page.screenshot(path=str(output/f"wpi-{mode}-{width}.png"),full_page=True)
            page.close()
    browser.close()
print("PASS: 6 recursive permission/change-report layouts, filter labels, bounded responsive tables and no automatic requests.")
