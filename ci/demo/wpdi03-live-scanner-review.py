"""Owner-authorized v0.0.30 demo scan reproduction. No installation or other admin mutation.
Only the existing WordPress scanner controls are exercised. No cancel, restart of
an active session, screenshots, traces, raw HTML, identifiers or credentials logged.
"""
import json,re,time,sys,urllib.parse
from playwright.sync_api import sync_playwright, Error
from deploy import Client, ORIGIN, Stop, require

TARGET = ORIGIN + "/wp-admin/admin.php?page=wp-internals&wpi_view=core"
PHASES = {"quick_a","quick_b","security_audit","updates","manifest","hash","inventory","finalize","file_survey","file_finalize","vulnerabilities","vulnerability_nvd","complete","cancelled","invalidated"}
REASONS = {"session_changed","no_progress","working_state_missing","storage_unavailable","capability"}
def number(v):
    return v if type(v) is int and 0 <= v <= 1000000000 else None
def emit(event, data):
    print("LIVE_BROWSER "+event+" "+json.dumps(data,sort_keys=True),flush=True)
def snap(page):
    return page.evaluate("""() => {
      const p=document.querySelector('#wpi-core-session'),q=document.querySelector('#wpi-core-quick-result'),s=document.querySelector('#wpi-core-auto-status');
      const read=k=>Number(p?.querySelector('[data-core-field="'+k+'"]')?.textContent)||0;
      const t=s?.textContent.trim()||'';
      const flags=['busy','sessionChanged','noProgress','workingStateMissing','storageUnavailable','capability','auth','error','paused','running','waiting','step'];
      return {id:p?.dataset.scanId||'',phase:p?.dataset.phase||'',active:p?.dataset.active==='1',steps:read('saved_steps'),stages:read('completed_stages'),unavailable:read('unavailable_stages'),entries:read('file_entries'),inventory:read('inventory_entries'),nvd:read('nvd_received'),state:p?.querySelector('#wpi-core-state')?.dataset.state||'',status:flags.find(k=>s?.dataset[k]&&t===s.dataset[k])||(t&&s?.dataset.http&&t.startsWith(s.dataset.http)?'http_error':t?'other':'empty'),visible:document.visibilityState==='visible',quick:q?.textContent||'',mode:p?.querySelector('#wpi-core-session-heading')?.textContent.trim()||'',total:Number(p?.querySelector('.wpi-core-session-meta')?.textContent.match(/\\/\\s*(\\d+)\\s*completed stages/)?.[1])||0};
    }""")
def safe(s):
    return {"phase":s["phase"] if s["phase"] in PHASES else "none_or_unknown","active":s["active"],"steps":s["steps"],"stages":s["stages"],"total":s["total"],"unavailable":s["unavailable"],"entries":s["entries"],"inventory":s["inventory"],"nvd":s["nvd"],"state":s["state"] if s["state"] in ("running","paused") else "none","status":s["status"],"visible":s["visible"],"mode":"deep" if s["mode"]=="Deep scan" else "other"}
def fingerprint(s):
    return tuple(s[k] for k in ("id","phase","active","steps","stages"))
def navigate(page):
    page.goto(TARGET,wait_until="domcontentloaded",timeout=60000)
    page.locator("#wpi-core-controls-heading").wait_for(timeout=20000)
def submit_native(page, button):
    with page.expect_navigation(wait_until="domcontentloaded",timeout=65000):
        page.locator(button).click(timeout=15000)
    require(page.locator("#wpi-core-controls-heading").count()==1,"Native redirect did not return scanner workspace.")
    return urllib.parse.parse_qs(urllib.parse.urlsplit(page.url).query).get("wpi_run",[""])[0]
def main():
    c=Client();c.login();v=c.plugin_state()
    require(v and v["active"] and v["version"]=="0.0.30","Expected active v0.0.30.")
    with sync_playwright() as pw:
        browser=pw.chromium.launch(headless=True,args=["--no-sandbox","--disable-gpu"])
        context=browser.new_context(viewport={"width":1440,"height":1000},reduced_motion="reduce")
        # Use the already authenticated same-origin WordPress session in memory only.
        cookies=[]
        for ck in c.jar:
            if ck.domain.lstrip(".")!="btcy.eu":continue
            item={"name":ck.name,"value":ck.value,"domain":ck.domain,"path":ck.path,"secure":bool(ck.secure),"httpOnly":True}
            if ck.expires and ck.expires>time.time():item["expires"]=float(ck.expires)
            cookies.append(item)
        context.add_cookies(cookies)
        # No third-party requests from the test browser; no credential-bearing cross-origin redirects.
        context.route("**/*",lambda route:route.continue_() if urllib.parse.urlsplit(route.request.url).scheme=="https" and urllib.parse.urlsplit(route.request.url).netloc=="btcy.eu" else route.abort())
        page=context.new_page()
        events=[];errors=[];failed=[];last_packet={}
        def finished(req):
            if req.method!="POST" or urllib.parse.urlsplit(req.url).path!="/wp-admin/admin-post.php":return
            res=req.response()
            if res is None:return
            packet={"http":res.status,"kind":"native_redirect" if res.status in (302,303) else "non_json"}
            if "json" in res.headers.get("content-type","").lower():
                try:
                    body=res.json();d=body.get("data") or {};s=d.get("session") or {}
                    packet.update(kind="json",success=body.get("success") is True,phase=s.get("phase") if s.get("phase") in PHASES else None,steps=number(s.get("saved_steps")),stages=number(s.get("completed_stages")),active=d.get("active") is True,reason=d.get("reason") if d.get("reason") in REASONS else None,outcome=d.get("outcome") if d.get("outcome") in ("busy","saved","restricted") else None)
                except (ValueError,TypeError,AttributeError,Error):pass
            events.append(packet)
            if packet.get("phase")!=last_packet.get("phase") or packet.get("steps") is None or packet.get("steps",0)%10==0 or not packet.get("success"):
                emit("post",packet)
            last_packet.clear();last_packet.update(packet)
        def request_failed(req):
            if req.method=="POST" and urllib.parse.urlsplit(req.url).path=="/wp-admin/admin-post.php":
                failed.append("scanner_post_failed");emit("network",{"scanner_post_failed":True})
        page.on("requestfinished",finished);page.on("requestfailed",request_failed)
        page.on("pageerror",lambda e:errors.append("browser_script_error"))
        navigate(page)
        initial=snap(page);emit("initial",safe(initial))
        # Confirm actual scanner script and event-driven mode controls loaded.
        require(page.locator("#wp-internals-core-scan-js").count()==1,"Scanner script tag unavailable.")
        require(initial["visible"],"Browser document is not visible.")
        if initial["active"]:
            outcome=submit_native(page,"#wpi-core-quick-paused")
        else:
            page.locator("#wpi-core-mode").select_option("core_audit_quick")
            outcome=submit_native(page,"#wpi-core-start")
        s=snap(page)
        emit("quick",{"saved_redirect":outcome=="saved","eleven_recorded":"11 / 11 recorded" in s["quick"],"separate_session_preserved":not initial["active"] or fingerprint(initial)==fingerprint(s)})
        require(outcome=="saved" and "11 / 11 recorded" in s["quick"],"Quick check did not confirm eleven records.")
        if initial["active"]:require(fingerprint(initial)==fingerprint(s),"Existing session changed during Quick check; no further writes.")
        # Start automatically only if no active scan. Otherwise resume the saved scan.
        if not s["active"]:
            page.locator("#wpi-core-mode").select_option("core_audit_deep")
            require(page.locator("#wpi-core-autocontinue").is_visible() and page.locator("#wpi-core-autocontinue").is_checked(),"Automatic option did not become visible and checked.")
            start_outcome=submit_native(page,"#wpi-core-start")
            require(start_outcome=="saved","Deep scan start did not save.")
            s=snap(page);require(s["id"] and s["active"],"Deep scan session not created.")
            emit("deep_start",safe(s))
            deadline=time.monotonic()+45;start=s["steps"]
            while time.monotonic()<deadline:
                page.wait_for_timeout(300)
                try:s=snap(page)
                except Error:continue
                if s["steps"]>start or s["state"]=="running":break
                if s["status"] in ("busy","sessionChanged","noProgress","workingStateMissing","storageUnavailable","capability","auth","error","http_error"):break
            emit("automatic_start",safe(s))
            # Pause the browser's automatic runner after observing it, so the real
            # Next step button can be tested without overlapping any request.
            if s["active"] and s["state"]=="running":
                page.locator("#wpi-core-pause").click(timeout=15000)
                page.locator("#wpi-core-auto").wait_for(state="visible",timeout=45000)
                page.wait_for_function("() => !document.querySelector('#wpi-core-auto')?.disabled",timeout=45000)
                s=snap(page);emit("paused_after_auto_start",safe(s))
        sid=s["id"];require(re.fullmatch(r"[a-f0-9]{32}",sid or "") is not None,"Saved session identity missing.")
        if s["active"]:
            # Manual browser step uses the actual shipped JS and FormData.
            # Ordinary GET reloads are intentionally inert.
            navigate(page);s=snap(page)
            require(s["id"]==sid and s["active"],"Session changed before manual step.")
            before=s["steps"];n=len(events);page.locator('button[value="core_audit_continue"]').click(timeout=45000)
            deadline=time.monotonic()+50
            while time.monotonic()<deadline:
                page.wait_for_timeout(250)
                try:s=snap(page)
                except Error:continue
                if s["steps"]>before or s["status"] in ("busy","sessionChanged","noProgress","workingStateMissing","storageUnavailable","capability","auth","error","http_error") or not s["active"]:break
            emit("manual",{"advanced_once":s["steps"]==before+1,"posts":len(events)-n,**safe(s)})
            require(s["id"]==sid and s["steps"]==before+1,"Manual browser step did not advance exactly once.")
        if s["active"]:
            page.locator("#wpi-core-auto").click(timeout=45000)
            emit("resume",safe(s))
            deadline=time.monotonic()+330;last_change=time.monotonic();last=s["steps"]
            while time.monotonic()<deadline:
                page.wait_for_timeout(300)
                try:s=snap(page)
                except Error:continue
                if s["id"]!=sid:raise Stop("Saved session changed concurrently; stopped.")
                if s["steps"]!=last:last=s["steps"];last_change=time.monotonic()
                if not s["active"]:break
                if s["status"] in ("busy","sessionChanged","noProgress","workingStateMissing","storageUnavailable","capability","auth","error","http_error") and s["state"]!="running":break
                if time.monotonic()-last_change>60:break
            emit("automatic_end",safe(s))
        # Verify the durable server state, not just the client display.
        navigate(page);final=snap(page)
        emit("final",safe(final));emit("browser_summary",{"scanner_posts":len(events),"json_successes":sum(e.get("success") is True for e in events),"failed_posts":len(failed),"script_errors":len(errors)})
        require(final["id"]==sid and final["phase"]=="complete" and not final["active"],"Scan did not complete; saved state retained for diagnosis.")
        require(final["mode"]!="Deep scan" or final["stages"] in (7,8),"Deep completion count inconsistent.")
        browser.close()
if __name__=="__main__":
    try:main()
    except Stop as e:
        # Stop messages above and from deploy.Client are fixed nonsecret strings.
        print("LIVE_BROWSER STOP: "+str(e),flush=True);sys.exit(1)
    except Exception as e:
        print("LIVE_BROWSER STOP: "+type(e).__name__,flush=True);sys.exit(1)
