from pathlib import Path
import os, subprocess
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
def fixture(mode,sample=0):
    return inline(subprocess.check_output(["php",str(root/"tests/infrastructure-fixture.php"),mode,str(sample)],text=True))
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
                for j in range(pane.locator("details[data-infra-detail]").count()):
                    detail=pane.locator("details[data-infra-detail]").nth(j); summary=detail.locator("summary")
                    assert summary.bounding_box()["height"]>=44
                    opened=detail.evaluate("el=>el.open")
                    summary.focus();page.keyboard.press("Space")
                    assert detail.evaluate("el=>el.open")!=opened
                    no_overflow(page)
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
    # Verify live behavior against same-origin simulated HTTP responses using the real client script.
    page=browser.new_page(viewport={"width":1280,"height":1000})
    posts=[]
    first=fixture("sample",0);second=fixture("sample",1);third=fixture("sample",2)
    def handler(route):
        if route.request.url!=endpoint:route.abort();return
        if route.request.method=="POST":
            body=route.request.post_data or ""
            assert "wpi_infra_nonce" in body and "fixture-nonce" in body and "wpi_infra_action" in body
            posts.append(body);route.fulfill(status=200,content_type="text/html",body=second if len(posts)==1 else third)
        else:route.fulfill(status=200,content_type="text/html",body=first)
    page.route("**/*",handler);page.goto(endpoint)
    assert not posts
    page.locator('label[for="wpi-infra-select-system"]').click()
    summary=page.locator('[data-infra-detail="processor"] summary');summary.click()
    assert not summary.evaluate("el=>el.parentElement.open")
    page.locator("#wpi-infra-live").check()
    page.wait_for_function("document.getElementById('wpi-infra-snapshot').dataset.time.includes('12:00:01')")
    assert len(posts)==1
    assert page.locator("#wpi-infra-pane-system").is_visible() and not summary.evaluate("el=>el.parentElement.open")
    page.locator('label[for="wpi-infra-select-history"]').click()
    assert page.locator("#wpi-infra-history svg").is_visible()
    assert "2 / 12 samples" in page.locator("#wpi-infra-history-count").inner_text()
    page.locator("#wpi-infra-live").uncheck()
    assert page.locator("#wpi-infra-live-status").inner_text()=="Monitoring off"
    page.close()
    # Actual dashboard route: real PHP collection on explicit POST, no data on GET.
    for mode in ["empty","sample"]:
        html=inline(subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"infrastructure",mode],text=True))
        page=browser.new_page(viewport={"width":1440,"height":1000});page.set_content(html)
        assert page.locator('nav a[aria-current="page"]').get_by_text("Infrastructure",exact=True).count()==1
        assert page.locator("#wpi-infra-pane-overview").is_visible()
        assert bool(page.locator("#wpi-infra-snapshot").get_attribute("data-time"))==(mode=="sample")
        no_overflow(page);page.close()
    browser.close()
    print(f"PASS: {passed} infrastructure category/viewport cases, real dashboard GET/POST, explicit live snapshots, session history, restricted and missing readings.")
