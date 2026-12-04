"""WPDI-02 browser request-flow regression; synthetic server responses, no live website."""
from pathlib import Path
import json, os, re, subprocess, threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[1]
output=Path(os.environ.get("WPI_REVIEW_OUTPUT","/mnt/data"))
output.mkdir(parents=True,exist_ok=True)
script=(root/"wp-internals/assets/js/core-scan.js").read_text()
def fixture(mode):
    html=subprocess.check_output(["php",str(root/"tests/render-dashboard.php"),"core","sample",mode],text=True)
    for asset in ["uibms.scoped.min.css","uibms-custom.css","admin.css"]:
        path="wp-internals/assets/css/"+asset
        html=html.replace('<link rel="stylesheet" href="'+path+'">','<style>'+(root/path).read_text()+'</style>')
    return html.replace("</body>","<script>"+script+"</script></body>")
idle=fixture("ready")
paused=fixture("fourth")
origin="https://example.invalid"
# Fixture's admin_url is intentionally HTTP, so rewrite its same-origin URLs for
# the HTTPS secure-context test (crypto and sessionStorage).
idle=idle.replace("http://example.invalid",origin)
paused=paused.replace("http://example.invalid",origin)
sid="a"*32
base=origin+"/wp-admin/admin.php?page=wp-internals&wpi_view=core"
def response(i):
    # Stage four completes, then multiple filesystem requests keep the same
    # completed-stage count. Every successful POST still advances saved_steps.
    phase="file_survey" if i<6 else "file_finalize"
    s=dict(scan_id=sid,phase=phase,completed_stages=4,saved_steps=40+i,
           expected=3200,processed=3200,inventory_entries=3400,
           file_entries=max(0,(i-1)*100),file_bytes=max(0,(i-1)*2000000),
           file_dirs_done=max(0,i-1),unavailable_stages=0,
           updated_at="2026-12-04 10:00:00")
    return {"success":True,"data":{"session":s,"phase_label":"Core file and permission survey","active":True,"wait_seconds":0}}
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.environ.get("WPI_CHROMIUM"),headless=True,args=["--no-sandbox","--disable-gpu"])
    for width in (320,768,1440):
        page=browser.new_page(viewport={"width":width,"height":1000},reduced_motion="reduce")
        posts=[];reads=[];errors=[]
        page.on("pageerror",lambda e:errors.append(str(e)))
        def route(r):
            if r.request.method=="POST":
                assert urlparse(r.request.url).path=="/wp-admin/admin-post.php", "Scanner must use the exact WordPress endpoint"
                posts.append(r.request.post_data or "")
                assert 'name="wpi_group"' in posts[-1] and "core_audit_continue" in posts[-1]
                if len(posts)==7:
                    r.fulfill(status=409,json={"success":False,"data":{"outcome":"restricted","reason":"no_progress"}})
                else:r.fulfill(status=200,json=response(len(posts)))
            else:
                reads.append(r.request.url)
                r.fulfill(status=200,content_type="text/html",body=paused)
        page.route("**/*",route);page.goto(base)
        panel=page.locator("#wpi-core-session")
        nxt=panel.locator('button[value="core_audit_continue"]')
        expect(nxt).to_be_visible()
        assert nxt.evaluate("""b => {
            const f=b.form;
            return typeof f.action!=='string' && f.action===f.elements.namedItem('action') &&
                new URL(f.getAttribute('action'),location.href).pathname==='/wp-admin/admin-post.php';
        }"""), "Regression fixture must actually contain the WordPress action-name collision"
        expect(page.locator("#wpi-core-quick-result")).to_contain_text("11 / 11 recorded")
        assert not posts
        for i in range(1,7):
            nxt.click()
            expect(panel.locator('[data-core-field="saved_steps"]')).to_have_text(str(40+i))
            expect(panel.locator('[data-progress-phase="file"]')).to_be_visible()
            expect(panel.locator('[data-progress-phase="hash"]')).to_be_hidden()
            expect(panel.locator('[data-progress-phase="file"] [data-core-field="file_entries"]')).to_have_text(str((i-1)*100))
            expect(nxt).to_be_enabled()
            assert len(posts)==i
        page.screenshot(path=str(output/f"wpi-fourth-stage-progress-{width}.png"),full_page=True)
        nxt.click()
        expect(panel.locator("#wpi-core-auto-status")).to_contain_text("made no progress")
        expect(nxt).to_be_enabled()
        assert len(posts)==7 and not errors
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth+1")
        page.close()
    # Use a real loopback HTTP server for the native 303 redirect: Playwright
    # route interception does not reliably intercept a redirected navigation.
    for automatic in (True,False):
        posts=[];errors=[];started=[False]
        class Handler(BaseHTTPRequestHandler):
            def log_message(self,*args): pass
            def do_GET(self):
                if self.path.startswith("/favicon.ico"):
                    self.send_response(204);self.end_headers();return
                html=(paused if started[0] else idle).replace(origin,local_origin).encode()
                self.send_response(200);self.send_header("Content-Type","text/html; charset=utf-8");self.send_header("Content-Length",str(len(html)));self.end_headers();self.wfile.write(html)
            def do_POST(self):
                if self.path!="/wp-admin/admin-post.php":
                    self.send_error(404);return
                size=int(self.headers.get("Content-Length","0"))
                if size>65536:self.send_error(400);return
                body=self.rfile.read(size).decode("utf-8",errors="replace");posts.append(body)
                if not started[0]:
                    parsed=parse_qs(body);token=parsed.get("wpi_auto_token",[""])[0]
                    if parsed.get("wpi_group")!=["core_audit_deep"]:self.send_error(400);return
                    started[0]=True
                    suffix="&wpi_autostart="+token+"&wpi_auto_scan="+sid if re.fullmatch(r"[a-f0-9]{32}",token) else ""
                    self.send_response(303);self.send_header("Location",local_base+"&wpi_run=saved"+suffix);self.send_header("Content-Length","0");self.end_headers()
                else:
                    payload=json.dumps({"success":False,"data":{"outcome":"busy"}}).encode()
                    self.send_response(409);self.send_header("Content-Type","application/json");self.send_header("Content-Length",str(len(payload)));self.end_headers();self.wfile.write(payload)
        server=ThreadingHTTPServer(("127.0.0.1",0),Handler)
        local_origin="http://127.0.0.1:"+str(server.server_port)
        local_base=local_origin+"/wp-admin/admin.php?page=wp-internals&wpi_view=core"
        thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
        page=browser.new_page(viewport={"width":1440,"height":1000})
        try:
            page.on("pageerror",lambda e:errors.append(str(e)))
            page.goto(local_base)
            page.locator("#wpi-core-mode").select_option("core_audit_deep")
            expect(page.locator("#wpi-core-auto-choice")).to_be_visible()
            if not automatic:page.locator("#wpi-core-autocontinue").uncheck()
            page.locator("#wpi-core-start").click()
            expect(page.locator("#wpi-core-session")).to_be_visible()
            assert bool(parse_qs(posts[0]).get("wpi_auto_token"))==automatic
            if automatic:
                expect(page.locator("#wpi-core-auto-status")).to_contain_text("Another request is running")
                assert len(posts)==2 and "core_audit_continue" in posts[1] and 'name="action"' in posts[1] and 'wpi_run_diagnostics' in posts[1]
                page.reload()
                expect(page.locator("#wpi-core-auto")).to_be_visible()
                assert len(posts)==2,"Reload must not rearm the completed start token"
            else:
                expect(page.locator("#wpi-core-auto")).to_be_visible()
                assert len(posts)==1
            assert not errors,errors
        finally:
            page.close();server.shutdown();server.server_close();thread.join(timeout=3)
    browser.close()
print("PASS: 3 fourth-stage manual layouts and 2 explicit automatic/manual start cases; exact WordPress endpoint, action-name collision, no-progress, busy, one-use token and ordinary reload verified.")
