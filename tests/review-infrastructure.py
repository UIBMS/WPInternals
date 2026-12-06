from pathlib import Path
import os, subprocess, json, urllib.parse
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
endpoint="https://example.invalid/wp-admin/admin.php?page=wp-internals&wpi_view=infrastructure"
ids=["overview","system","storage","limits","cache","network","history"]
def inline(html):
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
    path="wp-internals/assets/js/infrastructure.js"
    return html.replace('<script src="'+path+'"></script>','<script>'+(root/path).read_text()+'</script>')
def fixture(mode,sample=0,format="page"):
    return inline(subprocess.check_output(["php",str(root/"tests/infrastructure-fixture.php"),mode,str(sample),format],text=True))
def response(mode,sample,format):
    return subprocess.check_output(["php",str(root/"tests/infrastructure-fixture.php"),mode,str(sample),format],text=True)
def no_overflow(page):
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
    assert page.evaluate("()=>{const r=document.querySelector('#wpi-dashboard');return r.scrollWidth<=r.clientWidth+1}")
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    passed=0
    for mode in ["empty","sample","vps","limited","denied"]:
        html=fixture(mode)
        for width in [320,768,1280,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},color_scheme="dark",reduced_motion="reduce")
            page.route("**/*",lambda route:route.fulfill(status=200,content_type="text/html",body=html) if route.request.url==endpoint else route.abort())
            page.goto(endpoint)
            no_overflow(page)
            scheme=page.locator("#wpi-dashboard").evaluate("el=>getComputedStyle(el).colorScheme")
            assert "light" in scheme.split() and "dark" not in scheme.split(),scheme
            if mode=="denied":
                assert page.get_by_text("Infrastructure information is restricted",exact=True).is_visible()
                assert page.locator("#wpi-infra-refresh").count()==0
                page.close();passed+=1;continue
            assert not page.locator("#wpi-infra-live").is_checked()
            assert page.locator("#wpi-infra-live").is_visible()
            assert page.locator("#wpi-infra-refresh input[name=wpi_infra_nonce]").count()==1
            choices=page.locator(".wpi-infra-choice")
            assert choices.count()==7
            choices.first.focus()
            for i,sec in enumerate(ids):
                if i: page.keyboard.press("ArrowDown")
                assert choices.nth(i).evaluate("el=>el.checked"),(mode,width,sec)
                pane=page.locator("#wpi-infra-pane-"+sec)
                assert pane.is_visible() and page.locator(".wpi-infra-pane:visible").count()==1
                assert pane.locator("header.panel").is_visible()
                no_overflow(page)
                for j in range(pane.locator("details.wpi-infra-detail:visible").count()):
                    detail=pane.locator("details.wpi-infra-detail:visible").nth(j); summary=detail.locator(":scope > summary")
                    assert summary.bounding_box()["height"]>=44
                    opened=detail.evaluate("el=>el.open")
                    summary.focus();page.keyboard.press("Space")
                    assert detail.evaluate("el=>el.open")!=opened
                    no_overflow(page)
                    if detail.evaluate("el=>el.open"):
                        table=detail.locator(":scope > .wpi-infra-detail-body > .wpi-infra-tech-table")
                        assert table.count()<=1
                        if table.count():
                            assert table.locator("thead th").all_text_contents()==["Measurement","Value","Scope","Explanation"]
                            assert all(v not in ["Not available","Not measured","Not verified","Restricted"] for v in table.locator("tbody td:nth-child(2)").all_text_contents())
                        missing=detail.locator(".wpi-infra-missing")
                        if missing.count():
                            assert not missing.evaluate("el=>el.open")
                            missing.locator(":scope > summary").focus();page.keyboard.press("Space");assert missing.evaluate("el=>el.open")
                            no_overflow(page);page.keyboard.press("Space");assert not missing.evaluate("el=>el.open")
                        summary.focus()
                    page.keyboard.press("Space");assert detail.evaluate("el=>el.open")==opened
                if width in [320,1280] and mode=="sample":
                    choices.nth(i).evaluate("el=>el.blur()")
                    page.screenshot(path=str(output/f"wpi-infrastructure-{sec}-{width}.png"),full_page=True)
                choices.nth(i).focus();passed+=1
            page.locator('label[for="wpi-infra-select-overview"]').click()
            gauges=page.locator("#wpi-infra-pane-overview .wpi-infra-metric")
            assert gauges.count()==4
            assert gauges.nth(3).locator(".wpi-infra-ring-value").count()==0
            assert gauges.nth(3).locator(".wpi-infra-ring-text").text_content()=="—"
            if mode in ["empty","limited"]:
                assert gauges.locator(".wpi-infra-ring-value").count()==0
            if mode=="sample":
                assert gauges.first.get_by_text("Current cgroup",exact=True).is_visible()
                assert gauges.nth(2).get_by_text("WordPress filesystem",exact=True).is_visible()
            page.close()
    # INF-005: equal outer edges, intrinsic mobile flow, and honest high-usage scope.
    for mode in ["sample","scope-high","scope-cgroup-high","empty","limited"]:
        for width in [320,768,1280,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
            page.set_content(fixture(mode))
            overview=page.locator("#wpi-infra-pane-overview")
            pair=overview.locator("#wpi-infra-overview-context")
            cards=pair.locator(":scope > .wpi-infra-list")
            assert cards.count()==2
            left,right=[cards.nth(i).bounding_box() for i in [0,1]]
            if width>=1280:
                assert right["x"]>left["x"] and abs(left["y"]-right["y"])<=1,(mode,width,left,right)
                assert abs(left["y"]+left["height"]-right["y"]-right["height"])<=1,(mode,width,left,right)
            elif abs(left["y"]-right["y"])<=1:
                assert abs(left["height"]-right["height"])<=1
            else:
                assert right["y"]>=left["y"]+left["height"]-1
            assert overview.locator(".wpi-infra-heading-fact").inner_text()=="Hosting account quotas\nNot collected"
            disk=overview.locator('[data-infra-gauge="filesystem-capacity"]')
            inode=overview.locator('[data-infra-gauge="account-inodes"]')
            assert disk.get_by_text("WordPress filesystem",exact=True).is_visible()
            assert disk.get_by_text("Unavailable / total bytes · not account quota",exact=True).is_visible()
            assert inode.locator(".wpi-infra-ring-value").count()==0
            assert inode.get_by_text("Not collected · provider source required",exact=True).is_visible()
            warning=overview.locator("#wpi-infra-resource-scope")
            if mode.startswith("scope-"):
                assert "is-warning" in warning.get_attribute("class").split()
                assert "Filesystem capacity unavailable (WordPress filesystem)" in warning.inner_text()
                scope="Current cgroup" if mode=="scope-cgroup-high" else "Visible OS"
                assert "CPU sample ("+scope+")" in warning.inner_text()
                assert "Memory ("+scope+")" in warning.inner_text()
                assert "not verified hosting-account quotas" in warning.inner_text()
                assert disk.locator(".wpi-infra-ring-value").count()==1
            else:
                assert "is-warning" not in warning.get_attribute("class").split()
            no_overflow(page)
            if mode=="scope-high" and width in [320,1440]:
                page.screenshot(path=str(output/f"wpi-infrastructure-scope-{width}.png"),full_page=True)
            page.locator('label[for="wpi-infra-select-storage"]').click()
            storage=page.locator("#wpi-infra-pane-storage")
            assert storage.locator(".wpi-infra-heading-fact").inner_text()=="Account storage quotas\nNot collected"
            inventory=storage.locator('[data-infra-detail="inode"]')
            inventory.locator(":scope > summary").click()
            missing=inventory.locator(".wpi-infra-missing")
            missing.locator(":scope > summary").click()
            assert missing.get_by_text("Account inode utilization",exact=True).is_visible()
            assert missing.get_by_text("Filesystem inode utilization",exact=True).is_visible()
            no_overflow(page)
            page.locator('label[for="wpi-infra-select-limits"]').click()
            limits=page.locator("#wpi-infra-pane-limits")
            assert limits.locator(".wpi-infra-heading-fact").inner_text()=="Account resource limits\nNot collected"
            no_overflow(page);page.close();passed+=1
    # Settings navigation and exact approved initial preferences at each viewport.
    for width in [320,768,1280,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000},color_scheme="dark",reduced_motion="reduce")
        page.set_content(fixture("settings"))
        assert page.locator('.wpi-infra-categories a[href*="wpi_settings_category=automation"]').count()==1
        assert page.locator('[name="wpi_default_live"]').is_checked()
        assert page.locator("#wpi-settings-duration-seconds").input_value()=="30"
        assert page.locator('[name="wpi_php_default_live"]').input_value()=="0"
        assert page.locator('#wpi-php-passive-rate').input_value()=="0"
        assert page.locator("#wpi-settings-php-duration-seconds").input_value()=="30"
        assert page.locator("#wpi-monitoring-infrastructure").is_visible() and page.locator("#wpi-monitoring-php").is_visible()
        assert page.locator('[name="wpi_missing_open"][value="0"]').is_checked()
        for sec in ["monitoring","display","privacy","integrations"]:
            page.locator('label[for="wpi-settings-select-'+sec+'"]').click()
            assert page.locator("#wpi-settings-pane-"+sec).is_visible()
            assert page.locator(".wpi-infra-settings-pane:visible").count()==1
            if sec=="integrations":
                assert page.locator("#wpi-cache-redis").is_visible() and page.locator("#wpi-cache-memcached").is_visible()
                assert page.locator('[name="wpi_cache_redis_mode"][value="auto"]').is_checked()
                assert not page.locator('[name="wpi_cache_redis_monitor"]').is_checked()
                assert page.locator("#wpi-cache-save").is_visible()
            no_overflow(page);passed+=1
        page.locator('label[for="wpi-settings-select-monitoring"]').click()
        if width in [320,1440]:page.screenshot(path=str(output/f"wpi-infrastructure-settings-{width}.png"),full_page=True)
        page.close()
    # Immediate connection-test results: same technical table, available first.
    for width in [320,768,1280,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000},color_scheme="dark",reduced_motion="reduce")
        page.set_content(fixture("settings-test"))
        result=page.locator("#wpi-cache-redis .wpi-cache-test-details")
        assert result.is_visible()
        assert result.get_by_text("90.0%",exact=True).is_visible()
        assert result.get_by_text("Command not authorized by the service",exact=True).is_visible()
        assert result.get_by_text("Collection deadline or read timeout reached",exact=True).is_visible()
        assert not result.locator(".wpi-infra-missing").evaluate("el=>el.open")
        no_overflow(page)
        if width in [320,1440]:page.screenshot(path=str(output/f"wpi-cache-test-results-{width}.png"),full_page=True)
        page.close();passed+=1
    # Option B: all three service workspaces, observed/unlimited/zero/absent cases.
    for mode in ["sample","cache-unlimited","cache-zero","empty","limited"]:
        for width in [320,768,1280,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},color_scheme="dark",reduced_motion="reduce")
            page.set_content(fixture(mode))
            page.locator('label[for="wpi-infra-select-cache"]').click()
            choices=page.locator(".wpi-cache-choice");assert choices.count()==3
            choices.first.focus()
            for i,service in enumerate(["redis","memcached","opcache"]):
                if i:page.keyboard.press("ArrowRight")
                pane=page.locator("#wpi-cache-pane-"+service)
                assert choices.nth(i).evaluate("el=>el.checked") and pane.is_visible()
                assert page.locator(".wpi-cache-pane:visible").count()==1
                rings=pane.locator(".wpi-cache-ring")
                expected=0 if mode in ["empty","limited"] else (2 if service=="memcached" else 3)
                if service=="redis" and mode=="cache-unlimited":expected=2
                if service=="redis" and mode=="cache-zero":expected=1
                if service=="opcache" and mode=="cache-zero":expected=2
                assert rings.count()==expected,(mode,service,width,rings.count(),expected)
                if service=="redis" and mode=="cache-unlimited":assert pane.get_by_text("No configured limit",exact=True).count()>=1
                if expected==0:assert pane.locator(".wpi-cache-no-ratios").is_visible()
                for detail in pane.locator("details.wpi-infra-detail").all():
                    summary=detail.locator(":scope > summary")
                    assert summary.bounding_box()["height"]>=44
                    opened=detail.evaluate("el=>el.open")
                    if not opened:summary.click()
                    table=detail.locator(":scope > .wpi-infra-detail-body > .wpi-infra-tech-table")
                    assert all(v not in ["Not available","Not measured","Not verified","Restricted"] for v in table.locator("tbody td:nth-child(2)").all_text_contents())
                    no_overflow(page)
                    if not opened:summary.click()
                if mode=="sample" and width in [320,1440]:
                    page.screenshot(path=str(output/f"wpi-cache-dashboard-{service}-{width}.png"),full_page=True)
                choices.nth(i).focus();passed+=1
            page.close()
    # Actual compact controls and native disclosure using same-origin fixture fragments.
    api="https://example.invalid/wp-admin/admin-post.php"
    page=browser.new_page(viewport={"width":1280,"height":1000})
    posts=[]
    first=fixture("empty",0,"live")
    def handler(route):
        if route.request.url==endpoint and route.request.method=="GET":
            route.fulfill(status=200,content_type="text/html",body=first);return
        if route.request.url==api and route.request.method=="POST":
            fields=urllib.parse.parse_qs(route.request.post_data or "")
            assert fields["action"]==["wpi_infra_sample"] and fields["wpi_infra_nonce"]==["fixture-nonce"]
            mode=fields["wpi_infra_sample"][0];assert mode in ["full","fast","storage"]
            posts.append(mode);route.fulfill(status=200,content_type="application/json",body=response("sample",len(posts),mode));return
        route.abort()
    page.route("**/*",handler)
    page.clock.install()
    page.goto(endpoint)
    assert page.locator("#wpi-infra-live").is_checked()
    assert page.locator("#wpi-infra-interval-label").inner_text()=="30 s"
    page.wait_for_function("document.getElementById('wpi-infra-snapshot').dataset.time.includes('12:00:01')")
    assert posts==["full"],posts
    page.locator('label[for="wpi-infra-select-cache"]').click()
    redis=page.locator('[data-infra-detail="redis-memory"]')
    assert redis.evaluate("el=>el.open")
    assert page.locator('#wpi-cache-pane-redis [data-cache-indicator="Cache hit ratio"]').get_by_text("97.2%",exact=True).count()>=1
    assert redis.get_by_text("18.0 MiB",exact=True).count()>=1
    redis.locator(":scope > summary").click()
    assert not redis.evaluate("el=>el.open")
    page.locator('label[for="wpi-cache-select-memcached"]').click()
    assert page.locator("#wpi-cache-pane-memcached").is_visible()
    page.locator('label[for="wpi-infra-select-limits"]').click()
    summary=page.locator('[data-infra-detail="limits-cpu"] > summary')
    missing=page.locator('[data-infra-detail="limits-cpu-unavailable"]')
    if missing.count():missing.locator(":scope > summary").click()
    page.locator("#wpi-infra-interval > summary").click()
    page.locator("#wpi-infra-duration-seconds").wait_for(state="visible",timeout=5000)
    page.locator("#wpi-infra-duration-seconds").fill("0")
    assert page.locator("#wpi-infra-apply").is_disabled()
    page.locator("#wpi-infra-duration-seconds").fill("1")
    page.locator("#wpi-infra-apply").click()
    assert page.locator("#wpi-infra-interval-label").inner_text()=="1 s"
    assert not page.locator("#wpi-infra-interval").evaluate("el=>el.open")
    page.clock.run_for(1250)
    page.wait_for_function("document.getElementById('wpi-infra-fast-time').textContent.includes('12:00:02')")
    assert posts==["full","fast"],posts
    assert page.locator("#wpi-infra-snapshot").get_attribute("data-time").endswith("12:00:01 UTC")
    assert page.locator("#wpi-infra-pane-limits").is_visible()
    assert page.locator('#wpi-infra-pane-overview [data-infra-gauge="cpu"] small').inner_text()=="Current cgroup"
    assert page.locator('#wpi-infra-pane-overview [data-infra-gauge="filesystem-capacity"] .wpi-infra-gauge-context').inner_text()=="Unavailable / total bytes · not account quota"
    page.locator("#wpi-infra-live").uncheck()
    page.clock.run_for(3000);assert len(posts)==2
    # Manual survey works with live disabled, survives manual full refresh.
    page.locator('label[for="wpi-infra-select-storage"]').click()
    page.locator('button[value="storage"]').click()
    page.wait_for_function("document.getElementById('wpi-infra-storage-survey').dataset.surveyTime.includes('12:00:03')")
    assert posts[-1]=="storage"
    page.locator('button[value="refresh"]').click()
    page.wait_for_function("document.getElementById('wpi-infra-snapshot').dataset.time.includes('12:00:04')")
    assert page.locator("#wpi-infra-storage-survey").get_attribute("data-survey-time").endswith("12:00:03 UTC")
    assert not page.locator('[data-infra-detail="redis-memory"]').evaluate("el=>el.open")
    assert page.locator("#wpi-cache-select-memcached").is_checked()
    page.locator('label[for="wpi-infra-select-history"]').click()
    assert page.locator("#wpi-infra-history svg").is_visible()
    assert "4 / 12 samples" in page.locator("#wpi-infra-history-count").inner_text()
    page.locator("#wpi-infra-interval > summary").click()
    page.locator("#wpi-infra-default").click()
    page.locator("#wpi-infra-apply").click()
    assert page.locator("#wpi-infra-interval-label").inner_text()=="30 s"
    page.close()
    # Open compact picker at the narrowest viewport with saved live off; no overflow.
    for width in [320,768,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000})
        html=fixture("vps")
        page.route("**/*",lambda route:route.fulfill(status=200,content_type="text/html",body=html) if route.request.url==endpoint else route.abort())
        page.goto(endpoint);page.locator('label[for="wpi-infra-select-limits"]').click()
        page.locator("#wpi-infra-interval > summary").click()
        page.locator("#wpi-infra-duration-seconds").wait_for(state="visible",timeout=5000)
        no_overflow(page)
        if width in [320,1440]:page.screenshot(path=str(output/f"wpi-infrastructure-picker-{width}.png"),full_page=True)
        page.close();passed+=1
    # Actual dashboard route: real PHP collection on explicit POST, no data on GET.
    for mode in ["empty","sample"]:
        html=inline(subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"infrastructure",mode],text=True))
        page=browser.new_page(viewport={"width":1440,"height":1000});page.set_content(html)
        assert page.locator('nav a[aria-current="page"]').get_by_text("Infrastructure",exact=True).count()==1
        assert page.locator("#wpi-infra-pane-overview").is_visible()
        assert bool(page.locator("#wpi-infra-snapshot").get_attribute("data-time"))==(mode=="sample")
        no_overflow(page);page.close()
    browser.close()
    print(f"PASS: {passed} infrastructure category/viewport cases, settings, real dashboard GET/POST, default live, one-second fast snapshots, manual survey preservation, and session history.")
