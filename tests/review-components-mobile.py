"""UI-021: component table reflow with actual assets, real text ranges and native controls."""
from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
modes=["plugins","themes","special","requirements","dependencies","updates","partial","ownership","mismatch","maintenance","maintenance-history","advisory"]
def fixture(mode):
    html=subprocess.check_output(["php",str(root/"tests/render-components.php"),mode],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        name="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+name+'">','<style>'+(root/name).read_text()+'</style>')
    return html
# Test text itself, not just the enclosing page: a wrapped word/button/version has
# multiple Range fragments even when the document fits the viewport.
geometry="""(table) => {
    const rows=[...table.querySelectorAll('tbody > tr')];
    const rect=e=>e.getBoundingClientRect();
    const lines=e=>{const r=document.createRange();r.selectNodeContents(e);return [...r.getClientRects()].filter(x=>x.width>0&&x.height>0)};
    const splitWord=(e)=>{const walker=document.createTreeWalker(e,NodeFilter.SHOW_TEXT);let n;
        while(n=walker.nextNode()){for(const m of n.textContent.matchAll(/\\S+/g)){
            const r=document.createRange();r.setStart(n,m.index);r.setEnd(n,m.index+m[0].length);
            if(new Set([...r.getClientRects()].filter(x=>x.width>0).map(x=>Math.round(x.top))).size>1)return m[0];
        }}return null;};
    const errors=[];
    const narrow=table.parentElement.clientWidth < 48*parseFloat(getComputedStyle(document.documentElement).fontSize);
    if(narrow&&getComputedStyle(table.querySelector('thead')).position!=='absolute')errors.push('header not compact');
    if(!narrow&&getComputedStyle(table.querySelector('thead')).display!=='table-header-group')errors.push('desktop header missing');
    if(table.parentElement.scrollWidth>table.parentElement.clientWidth+1)errors.push('ordinary data requires horizontal scrolling');
    for(const row of rows){
        const rr=rect(row);
        if(narrow&&(getComputedStyle(row).display!=='grid'||rr.width>rect(table).width+1))errors.push('row not card');
        for(const cell of row.children){
            if(narrow&&(rect(cell).width<rr.width-50||rect(cell).right>rr.right+1))errors.push('squeezed cell');
        }
        for(const e of row.querySelectorAll('.wpi-component-name,.wpi-component-version,.wpi-component-cell-label,button')){
            if(!rect(e).width||!rect(e).height)continue;
            if(splitWord(e))errors.push('fragmented word '+splitWord(e));
            if(e.matches('button')&&(rect(e).height<43||rect(e).width<43||rect(e).right>rr.right+1))errors.push('bad button target');
            if(e.matches('.wpi-component-version')&&new Set(lines(e).map(x=>Math.round(x.top))).size!==1)errors.push('fragmented version');
        }
        for(const cell of row.querySelectorAll('td')){
            const label=cell.querySelector(':scope > .wpi-component-cell-label');
            if(!label||(narrow?getComputedStyle(label).display==='none':getComputedStyle(label).display!=='none'))errors.push('incorrect responsive label');
        }
    }
    if(!narrow)for(const e of table.querySelectorAll('thead th'))if(splitWord(e))errors.push('fragmented column header '+e.textContent.trim()+': '+splitWord(e));
    return errors;
}"""
cases=0
with sync_playwright() as p:
    for engine in ["chromium","firefox","webkit"]:
        args={"headless":True}
        if engine=="chromium":args.update(executable_path=os.environ.get("WPI_CHROMIUM"),args=["--no-sandbox","--disable-gpu"])
        browser=getattr(p,engine).launch(**args)
        for mode in modes:
            html=fixture(mode)
            for width,nested in [(320,False),(390,False),(414,False),(768,False),(1195,False),(1440,True),(1440,False)]:
                opts={"viewport":{"width":width,"height":1000},"reduced_motion":"reduce"}
                if engine=="webkit" and width<=414:opts.update(is_mobile=True,has_touch=True,device_scale_factor=1)
                page=browser.new_page(**opts)
                page.set_content(html)
                if nested:page.add_style_tag(content=".wrap{max-width:430px}")
                if mode=="maintenance-history":
                    page.get_by_text("Recent maintenance operations",exact=True).click()
                tables=page.locator(".wpi-component-table table")
                assert tables.count()>0,(engine,mode,width)
                for table in tables.all():
                    if not table.is_visible():continue
                    errors=table.evaluate(geometry)
                    assert not errors,(engine,mode,width,nested,errors)
                    assert table.get_by_role("row").count()==table.locator("tr").count(),(engine,mode,width,"table semantics")
                assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),(engine,mode,width,nested)
                if mode=="advisory" and width==390:
                    row=page.get_by_role("row").filter(has_text="Gutenberg Animation Studio")
                    disclosure=row.get_by_text("Technical details",exact=True)
                    assert not row.locator("details").first.evaluate("(e)=>e.open")
                    disclosure.click()
                    assert row.get_by_text("Gutenberg-Animation-Studio-main/gutenberg-animation-studio.php",exact=True).is_visible()
                    disclosure.click()
                    assert page.locator('input[name="wpi_targets[]"]:disabled').count()==1
                    result=page.get_by_role("row").filter(has_text="Example component")
                    result.get_by_text("Source and timestamps",exact=True).click()
                    assert result.get_by_text("Source updated",exact=False).is_visible()
                    result.get_by_text("Source and timestamps",exact=True).click()
                if width==390 or (width==1440 and nested and mode in ("maintenance","advisory")):
                    page.screenshot(path=str(output/f"wpi-mobile-{engine}-{mode}-{width}-{nested}.png"),full_page=True)
                page.close()
                cases+=1
        browser.close()
print(f"PASS: {cases} UI-021 component layouts across Chromium, Firefox and WebKit; narrow panes, text geometry, native semantics and desktop tables.")
