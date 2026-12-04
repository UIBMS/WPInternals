"""Owner-authorized v0.0.31 demo scan reproduction. No installation or other admin mutation.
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
    require(v and v["active"] and v["version"]=="0.0.31","Expected active v0.0.31.")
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
        events=[];decoded=[];completed=[];errors=[];failed=[];wrong_endpoints=[];last_packet={}
        # Observe parsed JSON before the shipped scanner reloads the document.
        # This test-only observer returns the original parsed value unchanged,
        # without altering requests, responses, authentication or navigation.
        page.add_init_script("""(() => {
            const original=Response.prototype.json;
            Response.prototype.json=function(...args){
                const response=this;
                return original.apply(response,args).then(body=>{
                    try{
                        const u=new URL(response.url,location.href);
                        if(u.origin===location.origin&&u.pathname==='/wp-admin/admin-post.php'){
                            const d=body?.data||{},s=d.session||{};
                            const phases=['quick_a','quick_b','security_audit','updates','manifest','hash','inventory','finalize','file_survey','file_finalize','vulnerabilities','vulnerability_nvd','complete','cancelled','invalidated'];
                            const reasons=['session_changed','no_progress','working_state_missing','storage_unavailable','capability'];
                            const count=v=>Number.isSafeInteger(v)&&v>=0&&v<=1000000000?v:null;
                            console.debug('WPI_SCANNER_DECODED '+JSON.stringify({http:response.status,success:body?.success===true,phase:phases.includes(s.phase)?s.phase:null,steps:count(s.saved_steps),stages:count(s.completed_stages),active:d.active===true,reason:reasons.includes(d.reason)?d.reason:null,outcome:['busy','saved','restricted'].includes(d.outcome)?d.outcome:null}));
                        }
                    }catch(_){}
                    return body;
                });
            };
        })();""")
        def scanner_post(req):
            if req.method!="POST":return False
            # Distinguish the diagnostic form from WordPress Heartbeat and
            # unrelated admin plugins. Never print request bodies or URLs.
            body=req.post_data or ""
            return "wpi_run_diagnostics" in body and "core_audit_" in body
        def received(res):
            req=res.request
            if not scanner_post(req):return
            if urllib.parse.urlsplit(req.url).path!="/wp-admin/admin-post.php":
                wrong_endpoints.append(True);emit("wrong_endpoint",{"unexpected_post":True});return
            events.append({"http":res.status})
            if res.status!=200:emit("post_http",{"http":res.status})
        def console_message(message):
            prefix="WPI_SCANNER_DECODED "
            if not message.text.startswith(prefix):return
            try:
                raw=json.loads(message.text[len(prefix):])
                packet={"http":number(raw.get("http")),"success":raw.get("success") is True,
                        "phase":raw.get("phase") if raw.get("phase") in PHASES else None,
                        "steps":number(raw.get("steps")),"stages":number(raw.get("stages")),
                        "active":raw.get("active") is True,
                        "reason":raw.get("reason") if raw.get("reason") in REASONS else None,
                        "outcome":raw.get("outcome") if raw.get("outcome") in ("busy","saved","restricted") else None}
            except (ValueError,TypeError,AttributeError):return
            decoded.append(packet)
            if packet["phase"]!=last_packet.get("phase") or packet["steps"] is None or packet["steps"]%10==0 or not packet["success"]:
                emit("decoded",packet)
            last_packet.clear();last_packet.update(packet)
        def request_failed(req):
            if scanner_post(req):
                failed.append("scanner_post_failed");emit("network",{"scanner_post_failed":True})
        page.on("response",received);page.on("requestfailed",request_failed);page.on("console",console_message)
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
        bad=("busy","sessionChanged","noProgress","workingStateMissing","storageUnavailable","capability","auth","error","http_error")
        def valid_id(s):
            require(re.fullmatch(r"[a-f0-9]{32}",s["id"] or "") is not None,"Saved session identity missing.")
            return s["id"]
        def manual(s):
            sid=valid_id(s)
            navigate(page);s2=snap(page)
            require(fingerprint(s)==fingerprint(s2),"Session changed before manual continuation.")
            before=s2["steps"];n=len(decoded)
            page.locator('button[value="core_audit_continue"]').click(timeout=45000)
            deadline=time.monotonic()+65
            while time.monotonic()<deadline:
                page.wait_for_timeout(250)
                try:s2=snap(page)
                except Error:continue
                if not s2["id"]:continue  # transient document reload
                if s2["id"]!=sid:raise Stop("Saved session changed concurrently; stopped.")
                if s2["steps"]>before or s2["status"] in bad or not s2["active"]:break
            emit("manual",{"advanced_once":s2["steps"]==before+1,**safe(s2)})
            require(s2["id"]==sid and s2["steps"]==before+1,"Manual browser step did not advance exactly once.")
            page.wait_for_timeout(350)
            require(any(e.get("success") is True for e in decoded[n:]),"Manual JSON response not confirmed.")
            # Allow the in-flight major-stage refresh to settle before navigation.
            if s2["active"]:
                page.wait_for_function("() => !document.querySelector('#wpi-core-auto')?.disabled",timeout=45000)
            navigate(page);s2=snap(page)
            require(s2["id"]==sid and s2["steps"]==before+1,"Durable manual step not confirmed.")
            return s2
        def finish(s,label,expected_total):
            sid=valid_id(s)
            deadline=time.monotonic()+380;last_change=time.monotonic();last=s["steps"]
            while time.monotonic()<deadline:
                page.wait_for_timeout(300)
                try:s=snap(page)
                except Error:continue
                if not s["id"]:continue  # transient document reload
                if s["id"]!=sid:raise Stop("Saved session changed concurrently; stopped.")
                if s["steps"]!=last:last=s["steps"];last_change=time.monotonic()
                if not s["active"]:break
                if s["status"] in bad and s["state"]!="running":break
                if time.monotonic()-last_change>65:break
            emit(label+"_browser_end",safe(s))
            require(s["id"]==sid and s["phase"]=="complete" and not s["active"],"Browser did not reload to a completed scan.")
            require(decoded and decoded[-1]["success"] and decoded[-1]["phase"]=="complete" and not decoded[-1]["active"] and decoded[-1]["steps"]==s["steps"] and decoded[-1]["stages"]==expected_total,"Terminal parsed JSON did not confirm the browser completion.")
            navigate(page);final=snap(page);emit(label+"_final",safe(final))
            require(final["id"]==sid and final["phase"]=="complete" and not final["active"],"Scan did not complete; saved state retained.")
            require(final["stages"]==expected_total and final["steps"]==s["steps"],"Completed stage count or durable step count inconsistent.")
            completed.append((final["steps"],final["stages"]))
            return final
        # Resume the saved session, if present, with one real manual step then
        # the shipped automatic runner. Never replace or cancel an active scan.
        if s["active"]:
            expected=s["total"];require(expected>0,"Unknown existing scan plan.")
            s=manual(s)
            if s["active"]:page.locator("#wpi-core-auto").click(timeout=45000)
            s=finish(s,"preserved",expected)
        # Now explicitly start a new Deep scan from the installed UI. This
        # verifies one-use automatic start and the eight-stage WPDI-03 plan,
        # rather than mistaking a completed legacy seven-stage scan for success.
        require(not s["active"],"Existing session still active.")
        prior_id=s["id"];n=len(decoded)
        page.locator("#wpi-core-mode").select_option("core_audit_deep")
        require(page.locator("#wpi-core-autocontinue").is_visible() and page.locator("#wpi-core-autocontinue").is_checked(),"Automatic option unavailable.")
        require(submit_native(page,"#wpi-core-start")=="saved","Fresh Deep scan start did not save.")
        s=snap(page);emit("fresh_start",safe(s))
        require(valid_id(s)!=prior_id and s["active"] and s["total"]==8,"Fresh eight-stage session not created.")
        fresh_id=s["id"]
        deadline=time.monotonic()+50
        while time.monotonic()<deadline:
            page.wait_for_timeout(250)
            try:s=snap(page)
            except Error:continue
            if not s["id"]:continue
            if s["id"]!=fresh_id:raise Stop("Fresh session changed concurrently.")
            if s["steps"]>1 or s["status"] in bad:break
        emit("fresh_automatic_start",safe(s))
        require(s["steps"]>1 and any(e.get("success") is True for e in decoded[n:]),"Automatic start did not advance from the explicit start.")
        if s["active"] and s["state"]=="running":
            page.locator("#wpi-core-pause").click(timeout=15000)
            page.locator("#wpi-core-auto").wait_for(state="visible",timeout=45000)
            page.wait_for_function("() => !document.querySelector('#wpi-core-auto')?.disabled",timeout=45000)
            s=snap(page);emit("fresh_paused",safe(s))
        require(s["active"],"Fresh scan finished before pause/manual control verification.")
        s=manual(s)
        if s["active"]:page.locator("#wpi-core-auto").click(timeout=45000)
        final=finish(s,"fresh",8)
        emit("browser_summary",{"scanner_posts":len(events),"json_successes":sum(e["success"] for e in decoded),"terminal_json":sum(e["phase"]=="complete" and not e["active"] for e in decoded),"failed_posts":len(failed),"wrong_endpoints":len(wrong_endpoints),"script_errors":len(errors)})
        require(not failed and not wrong_endpoints and not errors,"Browser or request errors detected.")
        require(all(e["http"] in (200,302,303) for e in events) and sum(e["http"]==200 for e in events)==len(decoded) and all(e["http"]==200 and e["success"] for e in decoded),"Unsuccessful or unobserved scanner response detected.")
        require([(e["steps"],e["stages"]) for e in decoded if e["phase"]=="complete" and not e["active"]]==completed,"Terminal response count or durable completion mismatch.")
        print("PASS: live Quick 11/11, preserved session (if present), explicit automatic start, manual continuation and complete fresh eight-stage Deep scan.",flush=True)
        browser.close()
if __name__=="__main__":
    try:main()
    except Stop as e:
        # Stop messages above and from deploy.Client are fixed nonsecret strings.
        print("LIVE_BROWSER STOP: "+str(e),flush=True);sys.exit(1)
    except Exception as e:
        print("LIVE_BROWSER STOP: "+type(e).__name__,flush=True);sys.exit(1)
