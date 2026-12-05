"""UI-024 native header: actual PHP markup, geometry, keyboard, history."""
from pathlib import Path
import os, subprocess, re, json
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review")); OUT.mkdir(parents=True,exist_ok=True)
ORDER=["overview","site_info","core","components","database","runtime","infrastructure","health","findings","settings"]
LABELS=["Overview","Site information","WordPress","Themes & Plugins","Database","PHP","Infrastructure","Site Health","Findings","Settings"]
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
SCRIPT=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
PHP_SCRIPT=(ROOT/"wp-internals/assets/js/php-performance.js").read_text()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals"
def render(view):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),view,"empty"],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return re.sub(r'data-wpi-nav-nonce="[^"]*"', 'data-wpi-nav-nonce="fixture"',html,count=1)
htmls={v:render(v) for v in ["overview","site_info","core","database","runtime","health","findings"]}
def routes(tab):
    def respond(r):
        q=parse_qs(urlparse(r.request.url).query)
        view=q.get("wpi_view",["overview"])[0]
        if urlparse(r.request.url).path.endswith("php-performance.js"):
            r.fulfill(content_type="application/javascript",body=PHP_SCRIPT); return
        if r.request.url.endswith("navigation.js"):
            r.fulfill(content_type="application/javascript",body=SCRIPT); return
        if r.request.headers.get("x-wpi-navigation")=="1":
            assert r.request.method=="GET"
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":htmls[view]}}));return
        r.fulfill(content_type="text/html",body=htmls.get(view,htmls["overview"])+"<script src='/navigation.js'></script>")
    tab.route("http://example.invalid/**",respond)
def assert_header(tab,narrow):
    h=tab.locator(".wpi-header"); menu=h.locator("details.wpi-header-menu"); links=h.locator(".wpi-nav a")
    assert links.count()==10
    assert [parse_qs(urlparse(a).query)["wpi_view"][0] for a in links.evaluate_all("(a)=>a.map(e=>e.href)")]==ORDER
    assert links.all_text_contents()==LABELS,links.all_text_contents()
    assert h.locator(".wpi-nav-group-label").all_text_contents()==["General","Diagnostics","Management"]
    assert h.locator('a[aria-current="page"]').count()==1
    assert h.locator(".wpi-nav-current").text_content()==h.locator('a[aria-current="page"] span').text_content()
    assert h.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    assert tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    assert menu.evaluate("(e)=>e.open")== (not narrow)
    if narrow:
        assert menu.locator("summary").is_visible()
        assert h.bounding_box()["height"]<180
        menu.locator("summary").click()
        assert menu.evaluate("(e)=>e.open")
    else:
        assert not menu.locator("summary").is_visible()
    # A native details content box may still be transitioning from its
    # closed geometry after the open attribute changes. Require every
    # actual link to reach usable geometry; do not sample a zero-size frame.
    tab.wait_for_function("""() => [...document.querySelectorAll('.wpi-header .wpi-nav a')].every(a => { const r=a.getBoundingClientRect(); return r.width>0 && r.height>=44-0.001 && parseFloat(getComputedStyle(a).minBlockSize)>=44; })""",timeout=5000)
    for a in links.all():
        box=a.bounding_box()
        # Browser geometry is fractional: 43.999969px is the 44px target.
        assert box and box["height"]>=44-0.001 and a.evaluate("(e)=>parseFloat(getComputedStyle(e).minBlockSize)>=44"),(box,a.text_content())
    assert h.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    if narrow:
        links.first.focus()
        tab.keyboard.press("Escape")
        assert not menu.evaluate("(e)=>e.open") and menu.locator("summary").evaluate("(e)=>e===document.activeElement")
with sync_playwright() as pw:
    count=0
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(pw,engine).launch()
        for width in (320,390,768,1440):
            for view in ("overview","site_info","core","database","runtime","health","findings"):
                tab=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                routes(tab);tab.goto(BASE+"&wpi_view="+view)
                tab.wait_for_function("document.querySelector('.wpi-header').hasAttribute('data-wpi-wide')")
                assert_header(tab,width<1440)
                if width in (390,1440) and view=="overview":
                    tab.locator(".wpi-header").screenshot(path=str(OUT/f"header-{engine}-{width}.png"))
                tab.close();count+=1
        tab=browser.new_page(viewport={"width":1440,"height":920});routes(tab);tab.goto(BASE)
        tab.evaluate("document.querySelector('#wpi-dashboard').style.maxWidth='410px'")
        tab.wait_for_function("document.querySelector('.wpi-header').dataset.wpiWide==='0'")
        assert_header(tab,True)
        tab.evaluate("window.originalHeader=document.querySelector('.wpi-header');window.originalDocument=document")
        tab.locator(".wpi-header-menu summary").click()
        tab.locator('.wpi-nav a').filter(has_text="Database").click()
        tab.wait_for_function("document.querySelector('#wpi-dashboard').dataset.wpiView==='database'")
        tab.wait_for_function("!document.querySelector('.wpi-header-menu').open")
        assert tab.evaluate("originalHeader===document.querySelector('.wpi-header')&&originalDocument===document")
        assert tab.locator(".wpi-nav-current").inner_text()=="Database"
        tab.go_back()
        tab.wait_for_function("document.querySelector('#wpi-dashboard').dataset.wpiView==='overview'")
        assert tab.locator(".wpi-nav-current").inner_text()=="Overview"
        tab.close()
        tab=browser.new_page(viewport={"width":390,"height":920},java_script_enabled=False)
        routes(tab);tab.goto(BASE)
        # A native details element can be opened by keyboard without any JS;
        # wait for the browser's native style/layout update before inspecting.
        tab.locator(".wpi-header-menu summary").focus()
        tab.keyboard.press("Enter")
        database=tab.locator(".wpi-nav a").filter(has_text="Database")
        database.wait_for(state="visible",timeout=5000)
        assert tab.locator(".wpi-header-menu").get_attribute("open") is not None
        database.click()
        assert "wpi_view=database" in tab.url
        tab.close();browser.close()
print(f"PASS: {count} header layouts across Chromium, Firefox and WebKit; nested narrow geometry, menu keyboard behavior, async active label/history, native no-JS links.")
