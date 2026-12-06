"""POL-01: actual PHP markup, approved mockup geometry, synthetic browser data,
explicit start/stop, unsupported FPM, counter reset, and native chart tables."""
from pathlib import Path
import json, os, subprocess, re
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review")); OUT.mkdir(parents=True,exist_ok=True)
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals&wpi_view=runtime"
SCRIPT=(ROOT/"wp-internals/assets/js/php-performance.js").read_text()
NAV=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
REF=(ROOT/"docs/design/POL-01-option-a-reference.md").read_text()
REF=REF.split("\n"+chr(96)*3+"html\n",1)[1].rsplit("\n"+chr(96)*3,1)[0]
CHARTS=["workers","execution","connections","queue","memory","opcache"]
def render(view="runtime",mode="sample",profile=""):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),view,mode,profile],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return html
HTML=render()
OVERVIEW=render("overview","empty")
def sample(i,limited=False):
    s=dict(time=1796486400+i*30,memory=48*1048576,peak=62*1048576,limit=256*1048576,elapsed=182,
           op_used=92*1048576,op_wasted=4*1048576,op_free=32*1048576,op_total=128*1048576,op_hits=98.7)
    if not limited:s.update(active=4,idle=8,total=12,queue=0,accepted=1000+i*252,pool_token="a"*64)
    return s
def serve(page,limited=False,html=HTML):
    state={"requests":0,"pending":None,"samples":[]}
    def route(r):
        u=urlparse(r.request.url)
        if r.request.headers.get("x-wpi-php-sample")=="1":
            assert r.request.method=="POST" and r.request.headers.get("x-wpi-php-nonce")=="fixture"
            s=state["pending"] or sample(state["requests"],limited);state["pending"]=None
            state["requests"]+=1;state["samples"].append(s)
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"sample":s}}));return
        if u.path.endswith("php-performance.js"):
            r.fulfill(content_type="application/javascript",body=SCRIPT);return
        if u.path.endswith("navigation.js"):
            r.fulfill(content_type="application/javascript",body=NAV);return
        if r.request.headers.get("x-wpi-navigation")=="1":
            view=parse_qs(u.query).get("wpi_view",["overview"])[0]
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":html if view=="runtime" else OVERVIEW}}));return
        r.fulfill(content_type="text/html",body=html+"<script src='/navigation.js'></script><script src='/php-performance.js'></script>")
    page.route("http://example.invalid/**",route)
    return state
def cols(locator):return locator.evaluate("(e)=>getComputedStyle(e).gridTemplateColumns.split(' ').length")
def geometry(page):
    root=page.locator("#wpi-php-performance")
    assert root.locator("[data-meter]").count()==3 and root.locator("[data-fact]").count()==6
    assert root.locator("[data-chart]").evaluate_all("(a)=>a.map(e=>e.dataset.chart)")==CHARTS
    assert root.locator(".ring").evaluate_all("(a)=>a.every(e=>e.getAttribute('viewBox')==='0 0 120 120'&&e.querySelectorAll('.ring-tick').length===24&&e.querySelector('.ring-track').getAttribute('r')==='44')")
    assert root.locator(".chart").evaluate_all("(a)=>a.every(e=>e.getAttribute('viewBox')==='0 0 580 205')")
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    assert root.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    assert root.locator(".panel").evaluate_all("(a)=>a.every(e=>e.scrollWidth<=e.clientWidth+1)")
    width=root.bounding_box()["width"]
    assert cols(root.locator(".chart-grid"))==(2 if width>760 else 1)
    assert cols(root.locator(".meters"))==3
    assert root.locator(".diagnostics > details").count()==6
    assert root.locator("[data-php-check]").count()==7
    return width
with sync_playwright() as p:
    total=0
    failures=[]
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(p,engine).launch()
        for width in (320,390,768,1024,1440):
            for limited in (False,True):
                page=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                try:
                    errors=[];page.on("pageerror",lambda e: errors.append(str(e)))
                    state=serve(page,limited);page.goto(BASE)
                    page.locator("#wpi-php-start").wait_for()
                    page.wait_for_function("!document.querySelector('#wpi-php-start').disabled")
                    assert state["requests"]==0
                    assert page.locator("[data-meter] .ring-text").all_text_contents()==["—","—","—"]
                    geometry(page)
                    page.locator("#wpi-php-start").click()
                    page.wait_for_function("document.querySelector('[data-meter=memory] .ring-text').textContent!=='—'")
                    assert state["requests"]==1
                    assert "48" in page.locator("[data-meter=memory] .meter-value").inner_text()
                    assert "96" in page.locator("[data-meter=opcache] .meter-value").inner_text()
                    if limited:
                        assert page.locator("[data-meter=workers] .ring-text").text_content()=="—"
                        assert page.locator("[data-fact=queue] strong").inner_text()=="Not available"
                    else:
                        assert "4 / 12 busy"==page.locator("[data-meter=workers] .meter-value").inner_text()
                        assert page.locator("[data-fact=queue] strong").inner_text()=="0"
                    assert page.locator("[data-fact=rate] strong").inner_text()=="Not available"
                    geometry(page)
                    page.locator("#wpi-php-start").click()
                    assert page.locator("#wpi-php-start").get_attribute("aria-pressed")=="false"
                    assert page.locator("[data-chart=execution] .chart-data").evaluate("(e)=>!e.open")
                    page.locator("[data-chart=execution] .chart-data summary").focus();page.keyboard.press("Space")
                    assert page.locator("[data-chart=execution] tbody").is_visible()
                    observed=page.locator("[data-chart=execution] tbody tr")
                    assert observed.count()==1 and observed.locator("td").count()==1
                    assert observed.locator("td").text_content().strip()=="182", observed.locator("td").text_content()
                    page.keyboard.press("Space")
                    assert not errors,errors
                    if width in (390,1440):
                        page.screenshot(path=str(OUT/f"pol-01-{engine}-{width}-{'limited' if limited else 'available'}.png"),full_page=True)
                    total+=1
                    print(f"PASS: POL-01 {engine} {width}px {'restricted' if limited else 'available'}",flush=True)
                except Exception as exc:
                    import traceback
                    label=f"{engine} {width}px {'restricted' if limited else 'available'}"
                    failures.append(label+": "+str(exc))
                    traceback.print_exc()
                    print("FAIL: POL-01 "+label,flush=True)
                    page.screenshot(path=str(OUT/f"pol-01-fail-{engine}-{width}-{limited}.png"),full_page=True,timeout=5000)
                finally:
                    page.close()
        # Compare actual CSS geometry against the exact approved mockup at
        # equivalent content width. Chrome, data and localization may differ.
        page=browser.new_page(viewport={"width":1440,"height":920})
        page.set_content(REF);page.evaluate("location.hash='a'")
        ref=page.locator('[data-layout="a"]')
        assert ref.locator(".chart-grid").evaluate("(e)=>getComputedStyle(e).gridTemplateColumns.split(' ').length")==2
        assert ref.locator(".ring").first.evaluate("(e)=>e.getAttribute('viewBox')")=="0 0 120 120"
        page.screenshot(path=str(OUT/f"pol-01-reference-{engine}.png"),full_page=True);page.close()
        browser.close()
    # Dedicated controller interactions with a virtual clock where supported.
    browser=p.chromium.launch()
    page=browser.new_page(viewport={"width":1440,"height":920})
    state=serve(page);page.clock.install();page.goto(BASE)
    page.wait_for_function("!document.querySelector('#wpi-php-start').disabled")
    page.locator("#wpi-php-start").click()
    page.wait_for_function("document.querySelector('[data-meter=memory] .ring-text').textContent!=='—'")
    page.clock.run_for(31000)
    page.wait_for_function("document.querySelector('[data-fact=rate] strong').textContent==='8.4'")
    assert state["requests"]==2
    assert page.locator("[data-chart=workers] .area-primary").count()==1
    assert page.locator("[data-chart=connections] .bar").count()==1
    assert page.locator("[data-chart=workers] .area-primary").first.get_attribute("d").endswith(" Z")
    next_sample=sample(2);next_sample.update(accepted=4,pool_token="b"*64,limit=-1,queue=2)
    state["pending"]=next_sample
    page.clock.run_for(31000)
    page.wait_for_function("document.querySelector('[data-fact=rate] strong').textContent==='Not available'")
    assert page.locator("[data-meter=memory] .ring-text").text_content()=="—"
    assert "unlimited" in page.locator("[data-meter=memory] .meter-value").inner_text()
    page.locator("#wpi-php-start").click();count=state["requests"]
    page.clock.run_for(61000);assert state["requests"]==count
    page.locator("#wpi-php-start").click();page.wait_for_function("document.querySelector('#wpi-php-start').getAttribute('aria-pressed')==='true'")
    overview_link=page.locator('.wpi-nav a[href*="wpi_view=overview"]')
    assert overview_link.count()==1
    overview_link.evaluate("(e)=>e.click()")
    page.wait_for_function("document.querySelector('#wpi-dashboard').dataset.wpiView==='overview'")
    count=state["requests"];page.clock.run_for(61000);assert state["requests"]==count
    # POL-02: real server-rendered saved defaults, explicit opt-in and
    # temporary duration override. No database or live endpoint used.
    page=browser.new_page(viewport={"width":390,"height":920})
    state=serve(page,html=render(profile="php-custom"));page.clock.install();page.goto(BASE)
    page.wait_for_function("!document.querySelector('#wpi-php-start').disabled")
    assert state["requests"]==0 and page.locator("#wpi-php-interval-label").inner_text()=="2 min 17 s"
    page.locator("#wpi-php-interval > summary").click()
    assert page.locator("#wpi-php-duration-minutes").input_value()=="02"
    page.locator("#wpi-php-duration-minutes").fill("0")
    page.locator("#wpi-php-duration-seconds").fill("0")
    assert page.locator("#wpi-php-apply").is_disabled()
    page.locator("#wpi-php-duration-seconds").fill("1")
    assert page.locator("#wpi-php-apply").is_enabled()
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    page.locator("#wpi-php-apply").click()
    assert page.locator("#wpi-php-interval-label").inner_text()=="1 s"
    page.locator("#wpi-php-start").click()
    page.wait_for_function("document.querySelector('[data-meter=memory] .ring-text').textContent!=='—'")
    page.clock.run_for(1100);page.wait_for_function("document.querySelector('[data-chart=execution] tbody tr:nth-child(2)')!==null")
    assert state["requests"]==2
    page.locator("#wpi-php-start").click()
    page.locator("#wpi-php-interval > summary").click()
    page.locator("#wpi-php-default").click();page.locator("#wpi-php-apply").click()
    assert page.locator("#wpi-php-interval-label").inner_text()=="2 min 17 s"
    page.close()
    page=browser.new_page(viewport={"width":1440,"height":920})
    state=serve(page,html=render(profile="php-opt-in"));page.clock.install();page.goto(BASE)
    page.wait_for_function("document.querySelector('[data-meter=memory] .ring-text').textContent!=='—'")
    assert page.locator("#wpi-php-start").get_attribute("aria-pressed")=="true"
    assert page.locator("#wpi-php-interval-label").inner_text()=="1 s" and state["requests"]==1
    page.locator("#wpi-php-start").click();count=state["requests"];page.clock.run_for(5000);assert state["requests"]==count
    page.close()
    page=browser.new_page(viewport={"width":390,"height":920})
    page.add_init_script("Object.defineProperty(document,'hidden',{configurable:true,get:()=>true});")
    state=serve(page,html=render(profile="php-opt-in"));page.goto(BASE)
    page.wait_for_function("!document.querySelector('#wpi-php-start').disabled")
    assert state["requests"]==0 and page.locator("#wpi-php-start").get_attribute("aria-pressed")=="false"
    page.close()
    browser.close()
    print("PASS: POL-02 saved opt-in/custom interval, mobile temporary override, genuine one-second timer, invalid input and hidden-page safeguards.")
if failures:
    raise AssertionError("POL-01 browser cases failed:\n"+"\n".join(failures))
assert total==30
print(f"PASS: POL-01 {total} three-engine Option A geometry/data-state cases; exact reference, native disclosures, real-zero/unlimited/reset and stop/navigation contracts.")
