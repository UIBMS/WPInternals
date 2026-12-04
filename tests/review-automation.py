from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
cases=0
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for mode,tab in [("empty","schedules"),("sample","schedules"),("sample","notifications"),("restricted","schedules")]:
        html=subprocess.check_output(["php",str(root/"tests/render-automation.php"),mode,tab],text=True)
        for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
            name="wp-internals/assets/css/"+asset
            html=html.replace('<link rel="stylesheet" href="'+name+'">','<style>'+(root/name).read_text()+'</style>')
        for width in [320,768,1440]:
            page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
            page.set_content(html)
            assert page.locator("#wpi-automation").is_visible()
            assert page.get_by_role("heading",name="Settings",exact=True).is_visible()
            categories=page.get_by_role("navigation",name="Settings categories")
            assert categories.locator('[aria-current="page"]').count()==1
            assert "wpi_settings_category=automation" in categories.locator('[aria-current="page"]').get_attribute("href")
            assert categories.locator("a").count()==(1 if mode=="restricted" else 5)
            assert page.locator("form form").count()==0
            for link in page.get_by_role("navigation",name="Automation sections").locator("a").all():
                assert "wpi_view=settings&wpi_settings_category=automation" in link.get_attribute("href")
            assert page.get_by_role("navigation",name="Automation sections").locator('[aria-current="page"]').count()==1
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"), (mode,tab,width)
            ids=page.locator("[id]").evaluate_all("(nodes)=>nodes.map(n=>n.id)")
            assert len(ids)==len(set(ids)),ids
            for form in page.locator("form").all():
                assert form.get_attribute("method")=="post"
                assert form.locator('input[name="wpi_nonce"]').count()==1
            if mode=="restricted":
                assert page.get_by_text("Automation storage unavailable").is_visible()
                assert page.locator("form").count()==0
            elif tab=="schedules":
                assert page.locator("[data-profile]").count()==3
                assert page.get_by_role("spinbutton").count()==3
                assert page.locator('input[type="datetime-local"]').count()==3
                if mode=="empty":
                    assert page.locator('input[name="wpi_enabled"]:checked').count()==0
                else:
                    assert page.get_by_text("Overdue",exact=True).is_visible()
                    page.get_by_text("Latest retained scheduled evidence").click()
                    assert page.get_by_text("WP-Cron context",exact=False).is_visible()
                    assert page.get_by_text("This is scheduled runtime evidence",exact=False).is_visible()
            else:
                assert page.get_by_role("radio",name="Warnings and critical findings").is_checked()
                assert not page.locator('input[name="wpi_consent"]').is_checked()
                assert page.get_by_role("button",name="Mark read").is_visible()
                assert page.get_by_role("button",name="Dismiss").is_visible()
                assert page.get_by_text("Some alerts could not be recorded",exact=False).is_visible()
            page.keyboard.press("Tab")
            assert page.evaluate("document.activeElement !== document.body")
            page.screenshot(path=str(output/f"wpi-automation-{mode}-{tab}-{width}.png"),full_page=True)
            page.close()
            cases+=1
    browser.close()
print(f"PASS: {cases} Automation browser layouts; inert defaults, recorded evidence, accessible controls, restricted states and responsive geometry.")
