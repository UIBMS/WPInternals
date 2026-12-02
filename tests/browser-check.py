#!/usr/bin/env python3
"""Optional local Chromium/Playwright checks of actual dashboard markup and CSS."""
import argparse
import json
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--chromium", default="/usr/bin/chromium")
args = parser.parse_args()
html = subprocess.check_output(["php", str(root / "tests/render-dashboard.php")], text=True)
for asset in ["uibms.scoped.min.css", "admin.css"]:
    path = "wp-internals/assets/css/" + asset
    html = html.replace('<link rel="stylesheet" href="' + path + '">',
                        "<style>" + (root / path).read_text(encoding="utf-8") + "</style>")

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=args.chromium, headless=True,
                                args=["--no-sandbox", "--disable-gpu"])
    for theme in ["light", "dark"]:
        for width in [320, 768, 1440]:
            page = browser.new_page(viewport={"width": width, "height": 1000},
                                    color_scheme=theme, reduced_motion="reduce")
            page.set_content(html, wait_until="load")
            result = page.evaluate("""() => {
              const root=document.querySelector('#wpi-dashboard'), summary=root.querySelector('summary'), panel=root.querySelector('.panel');
              const rgb=(c)=>{let canvas=document.createElement('canvas');canvas.width=canvas.height=1;let ctx=canvas.getContext('2d',{willReadFrequently:true});ctx.fillStyle=c;ctx.fillRect(0,0,1,1);return Array.from(ctx.getImageData(0,0,1,1).data).slice(0,3)};
              const lum=(a)=>a.map(x=>x/255).map(x=>x<=0.04045?x/12.92:((x+0.055)/1.055)**2.4).reduce((s,x,i)=>s+x*[.2126,.7152,.0722][i],0);
              const ratio=(a,b)=>{let u=lum(rgb(a)),v=lum(rgb(b));return (Math.max(u,v)+.05)/(Math.min(u,v)+.05)};
              const cs=getComputedStyle(root), ps=getComputedStyle(panel), muted=getComputedStyle(root.querySelector('.wpi-availability'));
              return {viewport:innerWidth,documentWidth:document.documentElement.scrollWidth,rootWidth:root.clientWidth,rootScroll:root.scrollWidth,summaryHeight:summary.getBoundingClientRect().height,rootRGB:rgb(cs.backgroundColor),panelRGB:rgb(ps.backgroundColor),inkRGB:rgb(cs.color),scheme:cs.colorScheme,normalContrast:ratio(cs.color,cs.backgroundColor),mutedContrast:ratio(muted.color,ps.backgroundColor),radius:ps.borderTopLeftRadius,padding:ps.paddingLeft,border:ps.borderLeftWidth,innerRadius:getComputedStyle(root.querySelector('.wpi-status')).borderTopLeftRadius,frameworkSpace:cs.getPropertyValue('--space').trim(),outsideBackground:getComputedStyle(document.querySelector('#outside')).backgroundColor,modules:root.querySelectorAll('article.panel').length};
            }""")
            assert result["documentWidth"] <= width + 1, result
            assert result["rootScroll"] <= result["rootWidth"] + 1, result
            assert result["modules"] == 9, result
            assert result["rootRGB"] == [255, 255, 255] and result["panelRGB"] == [255, 255, 255], result
            assert max(result["inkRGB"]) < 70 and "dark" not in result["scheme"], result
            assert result["summaryHeight"] >= 44, result
            assert result["normalContrast"] >= 7 and result["mutedContrast"] >= 7, result
            assert result["outsideBackground"] == "rgb(29, 35, 39)", result
            assert result["frameworkSpace"] == "0.75rem", result
            px = lambda key: float(result[key][:-2])
            assert abs(px("innerRadius") - max(0, px("radius") - px("padding") - px("border"))) < 0.1, result
            page.locator("#wpi-dashboard summary").focus()
            page.keyboard.press("Space")
            page.wait_for_function("""()=>{const d=document.querySelector('#wpi-dashboard details'),p=d.closest('.panel');return d.open && [...d.querySelectorAll('dd')].every(e=>e.getBoundingClientRect().bottom<=p.getBoundingClientRect().bottom)}""",timeout=3000)
            assert page.evaluate("document.documentElement.scrollWidth") <= width + 1, result
            print(theme, width, json.dumps(result))
            page.close()
    browser.close()
print("PASS: six Chromium OS preference/viewport combinations, explicit light dashboard, geometry, contrast and keyboard checks.")
