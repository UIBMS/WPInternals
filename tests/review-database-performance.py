"""POL-05 actual PHP-rendered database workspace with simulated observations."""
from pathlib import Path
import json, os, subprocess
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect
ROOT=Path(__file__).resolve().parents[1]
OUT=Path(os.environ.get("WPI_REVIEW_OUTPUT","/tmp/wpi-review")); OUT.mkdir(parents=True,exist_ok=True)
VERSION=subprocess.check_output(["bash",str(ROOT/"scripts/version.sh")],text=True).strip()
BASE="http://example.invalid/wp-admin/admin.php?page=wp-internals"
SCRIPT=(ROOT/"wp-internals/assets/js/database-performance.js").read_text()
NAV=(ROOT/"wp-internals/assets/js/navigation.js").read_text()
def markup(view,mode="sample"):
    html=subprocess.check_output(["php",str(ROOT/"tests/render-dashboard.php"),view,mode],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(ROOT/path).read_text()+'</style>')
    return html
HTML=markup("database");OVERVIEW=markup("overview","empty")
def sample(i,scenario):
    out=dict(state="observed",time=1797040800+i*10,latency_ms=.82,status=dict(questions=1000+i*200,slow_queries=0,
        threads_connected=12,threads_running=2,innodb_buffer_pool_pages_total=100,innodb_buffer_pool_pages_free=15,
        innodb_buffer_pool_read_requests=2000+i*100,innodb_buffer_pool_reads=100+i*2,
        innodb_row_lock_current_waits=0,innodb_row_lock_waits=0,created_tmp_tables=10+i*2,created_tmp_disk_tables=0,
        aborted_connects=0,innodb_data_read=10000+i*1024,innodb_data_written=10000+i*2048,uptime=1000+i*10,
        uptime_since_flush_status=500+i*10),limits=dict(max_connections=151,long_query_time=2,innodb_buffer_pool_size=134217728),
        server_token="a"*64)
    if scenario=="partial":out.update(state="partial",status={},limits={});out.pop("server_token")
    if scenario=="unsupported":out=dict(state="unsupported",time=out["time"],status={},limits={})
    if scenario=="reset" and i==2:out["status"].update(uptime=5,uptime_since_flush_status=5,questions=20)
    if scenario=="new_server" and i>=2:out["server_token"]="b"*64
    return out
def serve(page,scenario="full"):
    state={"requests":0,"scenario":scenario}
    def route(r):
        req=r.request;u=urlparse(req.url)
        if req.headers.get("x-wpi-database-observation")=="1":
            assert req.method=="POST" and req.headers.get("x-wpi-database-nonce")=="fixture" and not req.post_data
            assert parse_qs(u.query)=={"page":["wp-internals"],"wpi_view":["database"]}
            value=sample(state["requests"],state["scenario"]);state["requests"]+=1
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"sample":value}}));return
        if u.path.endswith("navigation.js"):r.fulfill(content_type="application/javascript",body=NAV);return
        if u.path.endswith("database-performance.js"):r.fulfill(content_type="application/javascript",body=SCRIPT);return
        assert req.method=="GET","Unexpected operation"
        view=parse_qs(u.query).get("wpi_view",["overview"])[0];html=HTML if view=="database" else OVERVIEW
        if req.headers.get("x-wpi-navigation")=="1":
            r.fulfill(content_type="application/json",body=json.dumps({"success":True,"data":{"version":VERSION,"html":html}}));return
        r.fulfill(content_type="text/html",body=html+"<script src='/navigation.js'></script>")
    page.route("http://example.invalid/**",route)
    return state
def geometry(page):
    root=page.locator("#wpi-db-monitor")
    assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    assert root.evaluate("(e)=>e.scrollWidth<=e.clientWidth+1")
    assert root.locator("[data-db-metric]").count()==14
    assert page.locator('#wpi-diagnostic-workspace').count()==1
def value(page,key):
    return page.locator('[data-db-metric="'+key+'"] [data-db-value]')
with sync_playwright() as pw:
    count=0
    for engine in ("chromium","firefox","webkit"):
        browser=getattr(pw,engine).launch()
        for width in (320,768,1440):
            for scenario in ("full","partial","unsupported"):
                page=browser.new_page(viewport={"width":width,"height":920},reduced_motion="reduce")
                errors=[];page.on("pageerror",lambda e:errors.append(str(e)))
                state=serve(page,scenario);page.goto(BASE+"&wpi_view=database")
                start=page.locator("[data-db-start]");start.wait_for()
                assert state["requests"]==0
                geometry(page);start.click()
                if scenario=="unsupported":
                    expect(page.locator("[data-db-state]")).to_contain_text("not supported")
                    expect(start).to_be_enabled()
                else:
                    expect(value(page,"latency")).to_have_text("0.82 ms")
                    expect(value(page,"activity")).to_have_text("—")
                    expect(value(page,"locks")).to_have_text("0" if scenario=="full" else "—")
                    expect(value(page,"buffer")).to_have_text("85 %" if scenario=="full" else "—")
                    page.locator('[data-db-metric="latency"]').click()
                    assert page.locator("[data-db-chart] circle").count()==1
                    page.locator("[data-db-stop]").click()
                    expect(page.locator("[data-db-state]")).to_contain_text("Monitoring stopped")
                assert state["requests"]==1 and not errors,errors
                geometry(page)
                if width in (320,1440) and scenario=="full":page.screenshot(path=str(OUT/f"pol05-{engine}-{width}.png"),full_page=True)
                page.close();count+=1
        browser.close()
    print(f"PASS: POL-05 {count} layouts across three engines, genuine zero, partial and unsupported data, explicit start/stop.")
    browser=pw.chromium.launch()
    for scenario in ("full","reset","new_server"):
        page=browser.new_page(viewport={"width":1440,"height":920},reduced_motion="reduce")
        page.clock.install();state=serve(page,scenario);page.goto(BASE+"&wpi_view=database")
        page.locator("[data-db-start]").wait_for()
        page.clock.run_for(20000);assert state["requests"]==0
        page.locator("[data-db-start]").click();page.clock.run_for(100)
        expect(value(page,"latency")).to_have_text("0.82 ms")
        page.clock.run_for(10000);expect(value(page,"activity")).to_have_text("20 /s")
        expect(value(page,"hits")).to_have_text("98 %")
        expect(value(page,"slow")).to_have_text("0 /min")
        page.clock.run_for(10000)
        expect(page.locator("[data-db-count]")).to_have_text("3")
        expect(value(page,"activity")).to_have_text("20 /s" if scenario=="full" else "—")
        page.locator('[data-db-metric="activity"]').click()
        assert page.locator("[data-db-chart] circle").count()==(2 if scenario=="full" else 1)
        page.locator("[data-db-stop]").click();before=state["requests"]
        page.clock.run_for(30000);assert state["requests"]==before
        page.locator("[data-db-start]").click();page.clock.run_for(100)
        expect(value(page,"latency")).to_have_text("0.82 ms")
        page.locator('[data-wpi-nav-key="overview"]').click()
        page.wait_for_function("document.querySelector('#wpi-dashboard').dataset.wpiView==='overview'")
        before=state["requests"];page.clock.run_for(30000);assert state["requests"]==before
        page.go_back()
        page.locator("[data-db-start]").wait_for()
        page.clock.run_for(30000);assert state["requests"]==before
        page.close()
    browser.close()
    print("PASS: POL-05 comparable rate deltas, restart/identity gaps, native zero, no polling after stop/navigation, no auto-start on history return.")
