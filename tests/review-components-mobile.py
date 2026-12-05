"""UI-021: component table reflow with actual assets, real text ranges and native controls."""
from pathlib import Path
import os, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
modes=["plugins","themes","special","requirements","dependencies","updates","maintenance","maintenance-history","advisory"]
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
    if(getComputedStyle(table.querySelector('thead')).position!=='absolute')errors.push('header not compact');
    for(const row of rows){
        const rr=rect(row);
        if(getComputedStyle(row).display!=='grid'||rr.width>rect(table).width+1)errors.push('row not card');
        for(const cell of row.children){
            if(rect(cell).width<rr.width-50||rect(cell).right>rr.right+1)errors.push('squeezed cell');
        }
        for(const e of row.querySelectorAll('.wpi-component-name,.wpi-component-version,.wpi-component-cell-label,button')){
            if(splitWord(e))errors.push('fragmented word '+splitWord(e));
            if(e.matches('button')&&(rect(e).height<43||rect(e).width<43||rect(e).right>rr.right+1))errors.push('bad button target');
            if(e.matches('.wpi-component-version')&&new Set(lines(e).map(x=>Math.round(x.top))).size!==1)errors.push('fragmented version');
        }
        for(const cell of row.querySelectorAll('td')){
            const label=cell.querySelector(':scope > .wpi-component-cell-label');
            if(!label||getComputedStyle(label).display==='none')errors.push('missing mobile label');
        }
    }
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
            for width,nested in [(320,False),(390,False),(768,False),(1440,True),(1440,False)]:
                page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
                page.set_content(html)
                if nested:page.add_style_tag(content=".wrap{max-width:430px}")
                if mode=="maintenance-history":
                    page.get_by_text("Recent maintenance operations",exact=True).click()
                tables=page.locator(".wpi-component-table table")
                assert tables.count()>0,(engine,mode,width)
                for table in tables.all():
                    if not table.is_visible():continue
                    narrow=table.evaluate("(e)=>e.parentElement.clientWidth<=768")
                    if narrow:
                        assert table.evaluate(geometry)==[],(engine,mode,width,nested,table.evaluate(geometry))
                    else:
                        assert table.locator("thead").evaluate("(e)=>getComputedStyle(e).display==='table-header-group'"),(engine,mode,width)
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
                if width==390 or (width==1440 and nested):
                    page.screenshot(path=str(output/f"wpi-mobile-{engine}-{mode}-{width}-{nested}.png"),full_page=True)
                page.close()
                cases+=1
        browser.close()
print(f"PASS: {cases} UI-021 component layouts across Chromium, Firefox and WebKit; narrow panes, text geometry, native semantics and desktop tables.")
