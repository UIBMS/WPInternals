from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
cases=0
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for mode in ["empty","one","changed","gap","partial","context","restricted","legacy"]:
        html=subprocess.check_output(["php",str(root/"tests/render-history.php"),mode],text=True)
        for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
            name="wp-internals/assets/css/"+asset
            html=html.replace('<link rel="stylesheet" href="'+name+'">','<style>'+(root/name).read_text()+'</style>')
        for width in [320,768,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
            failures=[]
            page.on("pageerror",lambda e: failures.append(str(e)))
            page.set_content(html)
            assert page.locator("#wpi-history").is_visible()
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"), (mode,width)
            assert page.locator('form[method="post"]').count()==0
            assert page.locator("script").count()==0
            assert page.get_by_role("combobox",name="Execution context").count()==1
            if mode in ["empty","restricted"]:
                assert page.get_by_text("No retained observations in this selection").is_visible()
                assert page.locator(".wpi-history-trend").count()==0
            elif mode=="one":
                assert page.get_by_text("No preceding comparable observation").is_visible()
                assert page.locator(".wpi-history-trend").count()==0
            elif mode=="context":
                assert page.get_by_text("Context, method or provenance is incompatible").is_visible()
                assert page.locator(".wpi-history-trend").count()==0
            elif mode=="changed":
                assert page.get_by_text("+1.250 ms",exact=True).is_visible()
                assert page.locator(".wpi-history-trend polyline").count()==1
            elif mode=="partial":
                assert page.get_by_text("Comparable evidence unavailable or incomplete").is_visible()
                assert page.get_by_text("Last retained usable observation (not a new result)").is_visible()
            elif mode=="gap":
                assert page.locator(".wpi-history-trend polyline").count()==1
                assert page.locator(".wpi-history-trend circle").count()==3
            elif mode=="legacy":
                assert page.get_by_text("Method provenance not recorded").count()>=1
                assert page.locator(".wpi-history-trend").count()==0
            page.keyboard.press("Tab")
            assert page.evaluate("document.activeElement !== document.body")
            assert not failures,failures
            page.screenshot(path=str(output/f"wpi-history-{mode}-{width}.png"),full_page=True)
            page.close()
            cases+=1
    browser.close()
print(f"PASS: {cases} WPDI-08 history layouts, keyboard controls, responsive geometry, context/partial/legacy states and trend gaps.")
