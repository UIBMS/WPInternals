"""POL-03 actual native-rendered Task Manager, simulated read-only responses."""
from pathlib import Path
import json, os, subprocess
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review")); OUT.mkdir(parents=True,exist_ok=True)
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals&wpi_view=runtime"
SCRIPT=(ROOT/"wp-internals/assets/js/php-performance.js").read_text()
NAV=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
def render(view="runtime",mode="sample",profile=""):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),view,mode,profile],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return html
HTML=render(); OVERVIEW=render("overview","empty")
def fixture(i,scenario,step=30):
    now=1796486400+i*step
    bucket=now//300
    rows=[]
    for b in (bucket-3,bucket-1,bucket):
        for lane,n,d in (("frontend",3,120000),("admin",1,240000)):
            def stat(v):return dict(sum=v*n,min=v,max=v,last=v)
            rows.append(dict(lane=lane,bucket=b,n=n,last_at=b*300,limit=256*1048576,duration=stat(d),memory=stat(24*1048576),peak=stat(32*1048576)))
    records=[dict(lane="frontend",bucket=0,n=1,last_at=0,limit=-2,duration=dict(min=20000,max=620000),memory=dict(min=8*1048576,max=42*1048576),peak=dict(min=12*1048576,max=64*1048576))]
    report=dict(state="ready",rate=1,now=now,last_at=bucket*300,recent=rows,records=records)
    if scenario=="empty":report.update(last_at=None,recent=[],records=[])
    if scenario=="disabled":report.update(state="disabled",rate=0,last_at=None,recent=[],records=[])
    r=dict(time=now,fpm_supported=scenario not in ("no-fpm","requests-only"),opcache_supported=scenario not in ("no-opcache","requests-only"))
    if r["fpm_supported"]:r.update(active=4,idle=8,total=12,queue=0,accepted=1000+i*(252 if step==30 else 8),pool_token="a"*64)
    if r["opcache_supported"]:r.update(op_used=92*1048576,op_wasted=4*1048576,op_free=32*1048576,op_total=128*1048576,op_hits=98.7)
    return dict(report=report,runtime=r,version=VERSION)
def serve(page,scenario="full",html=HTML,step=30):
    state={"requests":0,"scenario":scenario,"pending":None}
    def route(r):
        u=urlparse(r.request.url)
        if r.request.headers.get("x-wpi-php-report")=="1":
            assert r.request.method=="GET" and r.request.headers.get("x-wpi-php-nonce")=="fixture"
            s=state["pending"] or fixture(state["requests"],state["scenario"],step);state["pending"]=None
            state["requests"]+=1;r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":s}));return
        if r.request.headers.get("x-wpi-php-sample")=="1":raise AssertionError("Unexpected artificial request measurement")
        if u.path.endswith("php-performance.js"):r.fulfill(content_type="application/javascript",body=SCRIPT);return
        if u.path.endswith("navigation.js"):r.fulfill(content_type="application/javascript",body=NAV);return
        if r.request.headers.get("x-wpi-navigation")=="1":
            view=parse_qs(u.query).get("wpi_view",["overview"])[0]
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":html if view=="runtime" else OVERVIEW}}));return
        r.fulfill(content_type="text/html",body=html+"<script src='/navigation.js'></script><script src='/php-performance.js'></script>")
    page.route("http://example.invalid/**",route)
    return state
def geometry(page):
    root=page.locator("#wpi-php-performance")
    assert root.locator(".design-a").count()==0
    assert root.locator("[data-select-metric]").count()==7 and root.locator("#wpi-php-start").count()==0
    assert root.locator("#wpi-php-chart").get_attribute("viewBox")=="0 0 720 264"
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    assert root.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    assert root.locator(".panel:visible").evaluate_all("(a)=>a.every(e=>e.scrollWidth<=e.clientWidth+1)")
    assert root.locator(".diagnostics > details").count()==6 and root.locator("[data-php-check]").count()==7
    assert root.locator("#wpi-php-runtime").count()==1 and root.locator("#wpi-php-native-runtime").count()==1
    assert root.locator("#wpi-php-runtime").evaluate("(e)=>e.tagName==='DETAILS'")
with sync_playwright() as p:
    total=0
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(p,engine).launch()
        for width in (320,390,768,1024,1440):
            for scenario in ("full","no-fpm","no-opcache","requests-only","empty","disabled"):
                page=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                errors=[];page.on("pageerror",lambda e: errors.append(str(e)))
                state=serve(page,scenario);page.goto(BASE)
                page.wait_for_function("document.querySelector('#wpi-php-coverage').textContent!=='—'")
                geometry(page)
                assert state["requests"]>=1
                assert page.locator("[data-select-metric=workers]").is_visible()==(scenario not in ("no-fpm","requests-only"))
                assert page.locator("[data-select-metric=opcache]").is_visible()==(scenario not in ("no-opcache","requests-only"))
                if scenario not in ("empty","disabled"):
                    assert "150" in page.locator("#wpi-php-chart-value").inner_text()
                    page.locator("#wpi-php-workload").select_option("frontend")
                    assert "120" in page.locator("#wpi-php-chart-value").inner_text()
                    page.locator("[data-select-metric=memory]").click()
                    assert "24" in page.locator("#wpi-php-chart-value").inner_text()
                    assert "32" in page.locator("#wpi-php-selected").inner_text()
                    page.locator("#wpi-php-period").select_option("3")
                    assert "15 minutes" in page.locator("#wpi-php-window").inner_text()
                    page.locator("[data-select-metric=volume]").click()
                    assert page.locator("#wpi-php-chart .bar").count()==2
                else:
                    assert "Awaiting observations" in page.locator("#wpi-php-chart").text_content()
                    assert "—" in page.locator("#wpi-php-chart-value").inner_text()
                if scenario not in ("no-fpm","requests-only"):
                    assert page.locator("[data-native-fact=queue] strong").inner_text()=="0"
                    page.locator("[data-select-metric=connections]").click()
                    assert "Awaiting" in page.locator("#wpi-php-chart-value").inner_text()
                if scenario not in ("no-opcache","requests-only"):
                    page.locator("[data-select-metric=opcache]").click()
                    assert page.locator("#wpi-php-chart .donut-used").count()==1
                page.locator(".php-focus-chart details summary").click()
                assert page.locator("#wpi-php-chart-body").is_visible()
                geometry(page);assert not errors,errors
                if width in (320,1440) and scenario in ("full","requests-only"):
                    page.screenshot(path=str(OUT/f"pol03-{engine}-{width}-{scenario}.png"),full_page=True)
                page.close();total+=1
        browser.close()
    assert total==90
    print("PASS: POL-03 90 actual rendered Task Manager cases across three engines, adaptive metrics, native zero, filters, selected charts and recorded diagnostics.")
    browser=p.chromium.launch()
    page=browser.new_page(viewport={"width":1280,"height":960});page.clock.install()
    state=serve(page,html=render(profile="php-opt-in"),step=1);page.goto(BASE)
    page.wait_for_function("document.querySelector('#wpi-php-coverage').textContent==='1% sampling'")
    page.locator("[data-select-metric=connections]").click()
    page.clock.run_for(2000)
    page.wait_for_function("document.querySelector('#wpi-php-chart-value').textContent!=='Awaiting sample'")
    assert page.locator("#wpi-php-chart-value").inner_text()=="8"
    next_data=fixture(state["requests"],"full",1);next_data["runtime"]["pool_token"]="b"*64
    state["pending"]=next_data;page.clock.run_for(1000)
    page.wait_for_function("document.querySelector('#wpi-php-chart-value').textContent==='Awaiting sample'")
    assert "Awaiting comparable readings" in page.locator("#wpi-php-selected").inner_text()
    # Hidden display stops requests, not server-side collection. Resume on visibility.
    page.evaluate("Object.defineProperty(document,'hidden',{configurable:true,get:()=>true});document.dispatchEvent(new Event('visibilitychange'));")
    count=state["requests"];page.clock.run_for(5000);assert state["requests"]==count
    page.evaluate("Object.defineProperty(document,'hidden',{configurable:true,get:()=>false});document.dispatchEvent(new Event('visibilitychange'));")
    page.clock.run_for(2000);assert state["requests"]>count
    page.locator('.wpi-nav a[href*="wpi_view=overview"]').first.click()
    page.wait_for_function("document.querySelector('#wpi-dashboard').dataset.wpiView==='overview'")
    assert page.locator("[data-overview-opcache]").inner_text()=="98.7%"
    count=state["requests"];page.clock.run_for(5000);assert state["requests"]==count
    page.close();browser.close()
    print("PASS: automatic display timer, counter identity reset, hidden-tab resume and navigation disposal; no start/stop controls or artificial sampling.")
