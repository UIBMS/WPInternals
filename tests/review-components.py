from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
cases=0
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for mode in ["empty","plugins","themes","special","requirements","dependencies","updates","partial","ownership","restricted","mismatch","maintenance","advisory"]:
        html=subprocess.check_output(["php",str(root/"tests/render-components.php"),mode],text=True)
        for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
            name="wp-internals/assets/css/"+asset
            html=html.replace('<link rel="stylesheet" href="'+name+'">','<style>'+(root/name).read_text()+'</style>')
        for width in [320,390,768,1195,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
            failures=[]
            page.on("pageerror",lambda e: failures.append(str(e)))
            page.set_content(html)
            assert page.locator("#wpi-components").is_visible()
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"), (mode,width)
            nav=page.get_by_role("navigation",name="Component diagnostic categories")
            assert nav.locator("a").count()==9 and nav.locator('[aria-current="page"]').count()==1
            assert nav.locator(".wpi-component-nav-group").count()==4
            assert nav.locator(".wpi-component-nav-icon").count()==9
            assert nav.locator(".wpi-component-nav-title").evaluate_all("(els) => els.every(e => e.getBoundingClientRect().width >= 85 && e.getBoundingClientRect().height <= parseFloat(getComputedStyle(e).lineHeight)*2 + 2)"), (mode,width,"narrow or fragmented category label")
            assert page.locator("script").count()==0
            assert page.locator("form form").count()==0
            if mode=="restricted":
                assert page.get_by_text("Component diagnostics restricted",exact=False).is_visible()
                assert page.locator('form[method="post"]').count()==0
                assert page.locator(".wpi-component-report").count()==0
            elif mode not in ("maintenance","advisory"):
                assert page.locator('form[method="post"] [name="wpi_nonce"]').count()==1
                assert page.locator('form[method="post"] [name="wpi_group"]').count()==1
            if mode=="empty":
                assert page.get_by_text("No recorded component observation").is_visible()
            elif mode=="plugins":
                assert page.locator(".wpi-component-report tbody tr").count()==20
                inventory=page.locator(".wpi-component-inventory")
                assert inventory.count()==1 and inventory.locator("tbody tr th > details").count()==20
                row=inventory.get_by_role("row").filter(has_text="Example component")
                assert row.count()==1
                disclosure=row.locator("th > details.wpi-component-record-identity")
                assert not disclosure.evaluate("(e)=>e.open")
                disclosure.locator("summary").click()
                assert disclosure.get_by_text("example/main.php",exact=True).is_visible()
                assert disclosure.get_by_text("Declared WordPress minimum",exact=True).is_visible()
                assert disclosure.locator(".wpi-component-record-declarations dd").all_inner_texts()==["6.4","7.4","7.1"]
                disclosure.locator("summary").click()
                assert not disclosure.get_by_text("example/main.php",exact=True).is_visible()
                assert page.get_by_role("link",name="Next page").is_visible()
                filter_panel=page.locator("details").filter(has=page.get_by_text("Search and filter",exact=False)).filter(has=page.locator("select[name=wpi_filter]"))
                assert filter_panel.count()==1 and not filter_panel.evaluate("(e)=>e.open")
                filter_panel.locator("summary").click()
                assert page.get_by_role("combobox",name="Activation state").is_visible()
                assert page.get_by_role("button",name="Filter recorded detail").is_visible()
                assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"), (mode,width,"expanded filters")
                filter_panel.locator("summary").click()
                assert not filter_panel.evaluate("(e)=>e.open")
            elif mode=="themes":
                assert page.locator(".wpi-component-inventory tbody tr th > details.wpi-component-record-identity").count()==2
                assert page.get_by_text("Active parent",exact=False).count()>=1
                assert page.get_by_text("Block template observed",exact=False).count()>=1
            elif mode=="special":
                assert page.get_by_text("Must-use loader present",exact=False).count()>=1
                assert page.get_by_text("Drop-in present",exact=False).count()>=1
            elif mode=="requirements":
                assert page.get_by_text("Below declared PHP minimum",exact=True).is_visible()
            elif mode=="dependencies":
                assert page.get_by_text("Declared dependency not found",exact=False).is_visible()
            elif mode=="updates":
                assert page.get_by_text("Cached metadata stale",exact=True).is_visible()
            elif mode=="partial":
                assert page.get_by_text("Last retained usable detail (not a new result)").is_visible()
                assert page.get_by_role("combobox",name="Component from retained inventory").count()==1
                assert page.get_by_text("Symbolic links not followed",exact=True).is_visible()
            elif mode=="ownership":
                assert page.get_by_text("Root ownership unverified",exact=True).is_visible()
            elif mode=="mismatch":
                assert page.get_by_text("Matching detailed report is unavailable",exact=False).is_visible()
                assert page.get_by_text("Last retained usable detail (not a new result)").is_visible()
            elif mode=="maintenance":
                assert page.get_by_role("switch",name="Stored auto-update preference for Example component").is_visible()
                assert page.get_by_role("switch",name="Stored auto-update preference for Example component").get_attribute("aria-checked")=="true"
                assert page.get_by_role("button",name="Review update for Example component").is_visible()
                assert page.get_by_role("button",name="Confirm updates").is_visible()
                assert page.get_by_text("Example component · 1.0 → 1.1",exact=True).is_visible()
            elif mode=="advisory":
                assert page.get_by_role("button",name="Scan all eligible").is_visible()
                assert page.locator('input[name="wpi_targets[]"]:disabled').count()==1
                result=page.get_by_role("row").filter(has_text="Example component").locator("td").nth(1)
                assert result.is_visible() and "1 matching recorded advisories" in result.inner_text(), (width,result.inner_text())
                result.get_by_text("Recorded advisory details",exact=True).click()
                assert result.get_by_text("Fixture advisory",exact=True).is_visible()
                assert result.get_by_role("link",name="CVE-2025-12345").is_visible()
            page.keyboard.press("Tab")
            assert page.evaluate("document.activeElement !== document.body")
            assert not failures,failures
            page.screenshot(path=str(output/f"wpi-components-{mode}-{width}.png"),full_page=True)
            page.close()
            cases+=1
    # Manual batch continuation uses only verified, eligible selections.
    page=browser.new_page(viewport={"width":1195,"height":943})
    html=subprocess.check_output(["php",str(root/"tests/render-components.php"),"advisory"],text=True)
    js=(root/"wp-internals/assets/js/component-advisory.js").read_text()
    calls=[]
    page.route("https://example.invalid/wp-admin/admin.php*",lambda route:route.fulfill(status=200,content_type="text/html",body=html))
    def reply(route):
        calls.append(route.request.post_data or "")
        route.fulfill(status=200,content_type="application/json",body='{"state":"saved","message":"Recorded"}')
    page.route("https://example.invalid/wp-admin/admin-post.php",reply)
    page.goto("https://example.invalid/wp-admin/admin.php")
    page.add_script_tag(content=js)
    assert page.locator("[data-wpi-advisory-batch]").evaluate("(form) => form.action instanceof HTMLInputElement && form.getAttribute('action').endsWith('/admin-post.php')"), "WordPress action input must exercise the native property collision"
    assert not calls
    page.locator('input[name="wpi_confirm"]').check()
    page.get_by_role("button",name="Scan all eligible").click()
    try:
        page.get_by_text("2 of 2 checked or reused.",exact=False).wait_for(timeout=10000)
    except Exception as exc:
        raise AssertionError((page.locator("[data-wpi-progress]").inner_text(), len(calls), page.url)) from exc
    assert len(calls)==2 and all("c"*64 not in call for call in calls)
    assert "a"*64 in calls[0] and "b"*64 in calls[1]
    page.close()
    browser.close()
print(f"PASS: {cases} DIA-06 component browser layouts, retained detail pagination, native forms, restricted states and responsive geometry.")
