from pathlib import Path
import subprocess,os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"));output.mkdir(parents=True,exist_ok=True)
html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample","core_polish"],text=True)
for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
    path="wp-internals/assets/css/"+asset
    html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for width in [320,768,1440]:
        page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
        page.set_content(html)
        assert page.locator("#wpi-diagnostic-select-9").is_checked()
        pane=page.locator("#wpi-diagnostic-pane-9")
        assert pane.is_visible() and "Local configuration snapshot" in pane.inner_text()
        assert pane.locator('[data-evidence-key="front_page_public"] [data-tone="attention"]').is_visible()
        assert pane.locator('[data-evidence-key="posts_page_public"]').is_visible()
        assert pane.get_by_role("link",name="Related native Site Health tests").is_visible()
        assert page.locator('[data-integrity-coverage="partial"]').is_visible()
        assert "Incomplete coverage" in page.locator('[data-integrity-coverage="partial"]').inner_text()
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        page.screenshot(path=str(output/f"wpi-core-polish-{width}.png"),full_page=True)
        page.close()
    browser.close()
print("PASS: 3 core polish layouts, selected URL category, publication evidence, native Site Health and incomplete integrity coverage.")
