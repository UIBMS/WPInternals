from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
ROOT=Path.cwd()
html=subprocess.check_output(["php","tests/render-dashboard.php","overview","empty"],text=True)
for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
    path="wp-internals/assets/css/"+asset
    html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
html=html.replace("</body>",'<a id="reference" tabindex="0" href="http://example.invalid/reference">Reference link</a><button id="reference-button">Reference button</button></body>')
base="http://example.invalid/wp-admin/admin.php?page=wp-internals"
def dump(page,tag,loc):
    print(tag,loc.evaluate("""e=>({id:e.id,key:e.dataset.wpiNavKey,tabIndex:e.tabIndex,focused:e===document.activeElement,active:document.activeElement.outerHTML.slice(0,200),rect:e.getBoundingClientRect().toJSON(),visibility:getComputedStyle(e).visibility,display:getComputedStyle(e).display})"""),flush=True)
with sync_playwright() as pw:
    browser=pw.webkit.launch()
    for js in (False,True):
        page=browser.new_page(viewport={"width":390,"height":920},java_script_enabled=js)
        page.route("http://example.invalid/**",lambda r:r.fulfill(content_type="text/html",body=html))
        page.goto(base)
        ref=page.locator("#reference")
        ref.focus();dump(page,"JS="+str(js)+" reference focus",ref)
        page.locator("#reference-button").focus();dump(page,"button focus",page.locator("#reference-button"))
        outer=page.locator(".wpi-header-menu > summary");outer.focus();page.keyboard.press("Enter")
        inner=page.locator('[data-wpi-nav-group="infrastructure"] summary');inner.wait_for(state="visible");inner.focus();page.keyboard.press("Enter")
        db=page.locator('[data-wpi-nav-key="database"]');db.wait_for(state="visible")
        dump(page,"before focus",db);db.focus();dump(page,"db focus",db)
        for key in ("Tab","Tab","Tab","Alt+Tab","Alt+Tab","Alt+Tab"):
            page.keyboard.press(key);dump(page,key,db)
        inner.focus();db.click(trial=True);db.focus();dump(page,"trial then focus",db)
        db.click();print("native click route",page.url,flush=True)
        page.close()
    browser.close()
