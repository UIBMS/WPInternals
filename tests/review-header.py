"""POL-04 native header: actual PHP markup, geometry, keyboard, history and usable dropdowns."""
from pathlib import Path
from datetime import datetime, timezone, timedelta
import os, subprocess, re, json
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review")); OUT.mkdir(parents=True,exist_ok=True)
ORDER=["overview","site_info","findings","core","components","infrastructure","runtime","database","health","findings","settings"]
LABELS=["Overview","Site Information","Findings","WordPress","Plugins & Themes","Infrastructure","PHP","Database","Site Health","Findings","Settings"]
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
SCRIPT=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
PHP_SCRIPT=(ROOT/"wp-internals/assets/js/php-performance.js").read_text()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals"
def render(view,mode="empty",profile=""):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),view,mode,profile],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return re.sub(r'data-wpi-nav-nonce="[^"]*"', 'data-wpi-nav-nonce="fixture"',html,count=1)
htmls={v:render(v) for v in ["overview","site_info","core","database","runtime","health","findings"]}
def routes(tab,mode="empty",profile=""):
    calls=[]
    def respond(r):
        q=parse_qs(urlparse(r.request.url).query)
        view=q.get("wpi_view",["overview"])[0]
        if r.request.method!="GET":raise AssertionError("Unexpected mutation during presentation")
        if "wpi_run" in q:page_html=render(view,mode,"notice-"+q["wpi_run"][0])
        elif view=="overview" and (mode!="empty" or profile):page_html=render(view,mode,profile)
        else:page_html=htmls.get(view,htmls["overview"])
        if urlparse(r.request.url).path.endswith("database-performance.js"):
            r.fulfill(content_type="application/javascript",body=(ROOT/"wp-internals/assets/js/database-performance.js").read_text());return
        if urlparse(r.request.url).path.endswith("php-performance.js"):
            r.fulfill(content_type="application/javascript",body=PHP_SCRIPT); return
        if urlparse(r.request.url).path.endswith("core-scan.js"):
            r.fulfill(content_type="application/javascript",body=(ROOT/"wp-internals/assets/js/core-scan.js").read_text());return
        if r.request.url.endswith("navigation.js"):
            r.fulfill(content_type="application/javascript",body=SCRIPT); return
        if r.request.headers.get("x-wpi-navigation")=="1":
            assert r.request.method=="GET";calls.append(view)
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":page_html}}));return
        r.fulfill(content_type="text/html",body=page_html+"<script src='/navigation.js'></script>")
    tab.route("http://example.invalid/**",respond)
    return calls
def assert_header(tab,narrow):
    h=tab.locator(".wpi-header");menu=h.locator("details.wpi-header-menu");outer=menu.locator(":scope > summary")
    links=h.locator(".wpi-nav a");parents=h.locator(".wpi-nav-parent")
    assert links.count()==11
    assert [parse_qs(urlparse(a).query)["wpi_view"][0] for a in links.evaluate_all("(a)=>a.map(e=>e.href)")]==ORDER
    assert links.all_text_contents()==LABELS,links.all_text_contents()
    assert parents.count()==5 and h.locator(".wpi-nav-dropdown").count()==4
    assert h.locator('a[aria-current="page"]').count()==1
    assert h.locator(".wpi-nav-current").text_content()==h.locator('a[aria-current="page"] span').text_content()
    assert menu.evaluate("(e)=>e.open")== (not narrow)
    if narrow:
        assert outer.is_visible() and h.bounding_box()["height"]<180
        outer.click()
    else:
        assert not outer.is_visible()
    def target(a):
        box=a.bounding_box()
        assert box and box["height"]>=44-0.001,(box,a.text_content())
    for p in parents.all():target(p)
    if not narrow:
        ys=[p.bounding_box()["y"] for p in parents.all()]
        assert max(ys)-min(ys)<1,ys
    for drop in h.locator(".wpi-nav-dropdown").all():
        summary=drop.locator(":scope > summary")
        target(summary);summary.click()
        for link in drop.locator("a").all():
            link.wait_for(state="visible");target(link)
            # A positive rectangle alone does not establish visibility or clickability.
            # Trial clicks detect clipping/overlays without navigating or mutating.
            link.click(trial=True,timeout=5000)
        drop.locator("a").first.focus()
        tab.keyboard.press("Escape")
        assert not drop.evaluate("(e)=>e.open") and summary.evaluate("(e)=>e===document.activeElement")
    assert h.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    assert tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    if narrow:
        parents.first.focus();tab.keyboard.press("Escape")
        assert not menu.evaluate("(e)=>e.open") and outer.evaluate("(e)=>e===document.activeElement")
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
        tab.locator(".wpi-header-menu > summary").click()
        tab.locator('[data-wpi-nav-group="infrastructure"] summary').click()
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
        outer=tab.locator(".wpi-header-menu > summary")
        outer.focus()
        assert outer.evaluate("(e)=>e===document.activeElement")
        tab.keyboard.press("Enter")
        assert tab.locator(".wpi-header-menu").get_attribute("open") is not None
        inner=tab.locator('[data-wpi-nav-group="infrastructure"] summary')
        inner.wait_for(state="visible",timeout=5000)
        inner.focus()
        assert inner.evaluate("(e)=>e===document.activeElement")
        tab.keyboard.press("Enter")
        assert inner.locator("..").get_attribute("open") is not None
        database=tab.locator(".wpi-nav a").filter(has_text="Database")
        database.wait_for(state="visible",timeout=5000)
        # Keep the native keyboard-only test independent from pointer trial
        # clicks. In WebKit a trial click scrolls/changes the focus context;
        # the same link is focusable before that simulated pointer interaction.
        # Pointer hit testing is separately required for every submenu link
        # in assert_header() across all three engines and all widths.
        database.focus()
        assert database.evaluate("(e)=>e===document.activeElement"),(engine,"native keyboard link focus",database.get_attribute("tabindex"))
        tab.keyboard.press("Enter")
        tab.wait_for_url("**wpi_view=database")
        assert "wpi_view=database" in tab.url
        tab.close();browser.close()
        print(f"PASS: {engine} native navigation and no-JS keyboard activation.",flush=True)
print(f"PASS: {count} header layouts across Chromium, Firefox and WebKit; nested narrow geometry, menu keyboard behavior, async active label/history, native no-JS links.")

# Real overview markup in three coverage states; no requests initiated by Overview.
with sync_playwright() as pw:
    count=0
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(pw,engine).launch()
        for mode,profile in (("empty",""),("sample","overview-sampled"),("restricted","")):
            for width,columns in ((320,1),(768,2),(1440,3)):
                tab=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                errors=[];tab.on("pageerror",lambda e: errors.append(str(e)))
                calls=routes(tab,mode,profile);tab.goto(BASE)
                tab.wait_for_function("document.querySelector('.wpi-header').hasAttribute('data-wpi-wide')")
                cards=tab.locator(".wpi-overview-grid > a.wpi-overview-card")
                assert cards.count()==6
                assert [parse_qs(urlparse(a).query)["wpi_view"][0] for a in cards.evaluate_all("(a)=>a.map(e=>e.href)")]==["core","components","database","runtime","infrastructure","health"]
                actual=cards.evaluate_all("(a)=>new Set(a.map(e=>Math.round(e.getBoundingClientRect().x))).size")
                assert actual==columns,(width,actual)
                assert tab.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
                assert cards.evaluate_all("(a)=>a.every(e=>e.scrollWidth<=e.clientWidth+1)")
                assert tab.locator(".wpi-overview-versions").count()==1
                assert "Explore your site" not in tab.locator("#wpi-dashboard").inner_text()
                if mode=="sample":
                    core=cards.nth(0)
                    assert core.locator(".wpi-overview-ring-number").text_content()=="3"
                    assert core.locator('.wpi-overview-legend [data-tone="healthy"] dd').text_content()=="0"
                    for tone in ("information","attention","unavailable"):
                        assert core.locator('.wpi-overview-legend [data-tone="'+tone+'"] dd').text_content()=="1"
                    assert "8.0 MiB" in cards.nth(2).inner_text() and "8 / 10" in cards.nth(2).inner_text()
                    assert "100.0 ms" in cards.nth(3).inner_text() and "24.0 MiB" in cards.nth(3).inner_text()
                    assert cards.nth(3).locator(".wpi-overview-trend rect").count()==1
                    assert cards.nth(3).locator(".wpi-overview-trend circle").count()==1
                    assert "6 observed requests" in cards.nth(3).inner_text()
                else:
                    assert cards.nth(0).locator(".wpi-overview-ring-number").text_content()=="—"
                    assert cards.nth(3).locator(".wpi-overview-trend").count()==0
                assert not calls and not errors,(calls,errors)
                if width in (320,1440) and mode=="sample":tab.screenshot(path=str(OUT/f"overview-{engine}-{width}.png"),full_page=True)
                tab.close();count+=1
        browser.close()
    print(f"PASS: {count} overview layouts, scoped real evidence, weighted PHP samples, genuine zero and missing slots.")
    browser=pw.chromium.launch()
    def freeze_clock(tab):
        # Freeze before loading so document load and automation overhead do not
        # consume part of the five-second notice lifetime.
        start=datetime(2026,12,11,19,0,tzinfo=timezone.utc)
        tab.clock.install(time=start)
        tab.clock.pause_at(start+timedelta(minutes=1))
    for outcome in ("saved","busy","restricted"):
        tab=browser.new_page(viewport={"width":1440,"height":920},reduced_motion="reduce")
        freeze_clock(tab);routes(tab)
        tab.goto(BASE+"&wpi_view=overview&wpi_run="+outcome)
        notice=tab.locator(".wpi-notice").first
        assert notice.is_visible()
        tab.clock.run_for(4900);assert notice.is_visible()
        tab.clock.run_for(200)
        assert tab.locator(".wpi-notice").count()==(0 if outcome=="saved" else 1)
        tab.close()
    tab=browser.new_page(viewport={"width":1440,"height":920},reduced_motion="reduce")
    freeze_clock(tab);routes(tab);tab.goto(BASE)
    tab.evaluate("""()=>{const a=document.createElement('a');a.href=location.href+'&wpi_run=saved';a.id='fixture-save-result';a.textContent='Saved result';document.getElementById('wpi-dashboard').append(a)}""")
    tab.locator("#fixture-save-result").click()
    tab.locator("[data-wpi-success]").wait_for()
    tab.clock.run_for(5100);assert tab.locator("[data-wpi-success]").count()==0
    tab.close();browser.close()
    print("PASS: success notices expire on native and asynchronous renders; busy and restricted remain visible.")
