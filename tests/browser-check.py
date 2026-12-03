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
for asset in ["uibms.scoped.min.css", "uibms-custom.css", "admin.css"]:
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
              const primary=getComputedStyle(root.querySelector('button.primary')), secondary=getComputedStyle(root.querySelector('button:not(.primary)')), link=getComputedStyle(root.querySelector('a')||root);
              const profile={background:rgb('oklch(92.3767% 0.00943 99.992)'),surface:rgb('oklch(100% 0 0)'),accent:rgb('oklch(83.7718% 0.171198 88.6684)'),ink:rgb('oklch(20.4627% 0 0)')};
              return {viewport:innerWidth,documentWidth:document.documentElement.scrollWidth,rootWidth:root.clientWidth,rootScroll:root.scrollWidth,summaryHeight:summary.getBoundingClientRect().height,rootRGB:rgb(cs.backgroundColor),panelRGB:rgb(ps.backgroundColor),inkRGB:rgb(cs.color),scheme:cs.colorScheme,normalContrast:ratio(cs.color,cs.backgroundColor),mutedContrast:ratio(muted.color,ps.backgroundColor),radius:ps.borderTopLeftRadius,padding:ps.paddingLeft,border:ps.borderLeftWidth,innerRadius:getComputedStyle(root.querySelector('.wpi-status')).borderTopLeftRadius,frameworkSpace:cs.getPropertyValue('--space').trim(),outsideBackground:getComputedStyle(document.querySelector('#outside')).backgroundColor,modules:root.querySelectorAll('article.panel').length,profile,primaryRGB:rgb(primary.backgroundColor),primaryInk:rgb(primary.color),secondaryRGB:rgb(secondary.backgroundColor),primaryContrast:ratio(primary.color,primary.backgroundColor),buttonRadius:primary.borderTopLeftRadius,shadow:ps.boxShadow,shadowScale:cs.getPropertyValue('--_uibms-shadow-scale').trim(),borderIntensity:cs.getPropertyValue('--border-intensity').trim(),subtleIntensity:cs.getPropertyValue('--border-subtle-intensity').trim(),motion:cs.getPropertyValue('--signature-time').trim(),scroll:cs.scrollBehavior,globalRadius:getComputedStyle(document.documentElement).getPropertyValue('--radius').trim(),linkRGB:root.querySelector('a')?rgb(link.color):null};
            }""")
            assert result["documentWidth"] <= width + 1, result
            assert result["rootScroll"] <= result["rootWidth"] + 1, result
            assert result["modules"] == 9, result
            assert result["rootRGB"] == result["profile"]["background"], result
            assert result["panelRGB"] == result["profile"]["surface"] == [255, 255, 255], result
            assert result["primaryRGB"] == result["profile"]["accent"] and result["primaryInk"] == result["profile"]["ink"], result
            assert result["secondaryRGB"] == result["profile"]["surface"], result
            assert result["primaryContrast"] >= 7, result
            assert result["linkRGB"] == [0, 0, 0], result
            assert result["shadowScale"] == "1" and result["shadow"] != "none", result
            assert result["borderIntensity"] == "28%" and result["subtleIntensity"] == "12%", result
            assert result["radius"] == "0px" and result["buttonRadius"] == "0px" and result["innerRadius"] == "0px", result
            assert result["motion"] == "0ms" and result["scroll"] == "auto", result
            assert result["globalRadius"] == "", result
            assert max(result["inkRGB"]) < 70 and "dark" not in result["scheme"], result
            assert result["summaryHeight"] >= 44, result
            assert result["normalContrast"] >= 7 and result["mutedContrast"] >= 7, result
            assert result["outsideBackground"] == "rgb(29, 35, 39)", result
            assert float(result["frameworkSpace"].removesuffix("rem")) == 0.75, result
            px = lambda key: float(result[key][:-2])
            assert abs(px("innerRadius") - max(0, px("radius") - px("padding") - px("border"))) < 0.1, result
            page.locator("#wpi-dashboard summary").focus()
            page.keyboard.press("Space")
            page.wait_for_function("""()=>{const d=document.querySelector('#wpi-dashboard details'),p=d.closest('.panel');return d.open && [...d.querySelectorAll('dd')].every(e=>e.getBoundingClientRect().bottom<=p.getBoundingClientRect().bottom)}""",timeout=3000)
            assert page.evaluate("document.documentElement.scrollWidth") <= width + 1, result
            page.emulate_media(reduced_motion="no-preference")
            assert page.evaluate("""() => {
                const c=getComputedStyle(document.querySelector('#wpi-dashboard'));
                return c.getPropertyValue('--signature-time').trim()==='100ms' && c.getPropertyValue('--explicit-time').trim()==='100ms' && c.scrollBehavior==='smooth';
            }"""), "Normal motion profile"
            page.emulate_media(reduced_motion="reduce", contrast="more")
            assert page.evaluate("""() => {
                const c=getComputedStyle(document.querySelector('#wpi-dashboard'));
                return c.getPropertyValue('--border-intensity').trim()==='100%' && c.getPropertyValue('--border-subtle-intensity').trim()==='100%';
            }"""), "High contrast overrides"
            page.emulate_media(contrast="no-preference", forced_colors="active")
            assert page.evaluate("""() => {
                const c=getComputedStyle(document.querySelector('#wpi-dashboard'));
                return c.getPropertyValue('--color-border-strong').trim().toLowerCase()==='canvastext' && c.getPropertyValue('--border-intensity').trim()==='100%' && c.getPropertyValue('--border-subtle-intensity').trim()==='100%';
            }"""), "Forced colors overrides"
            print(theme, width, json.dumps(result))
            page.close()
    browser.close()
print("PASS: six Chromium OS preference/viewport combinations, custom light dashboard, exact profile colors, sharp geometry, shadow, contrast, forced colors, reduced motion and keyboard checks.")
