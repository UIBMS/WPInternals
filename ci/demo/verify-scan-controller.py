"""Authorized WPDI-02 live reproduction. Never cancel, replace or publish private scan data."""
import json,re,time,urllib.request,urllib.parse,urllib.error,sys
from deploy import Client,Page,endpoint,require,state,ORIGIN,LIMIT,Stop
TARGET="/wp-admin/admin.php?page=wp-internals&wpi_view=core"
PHASES={"quick_a","quick_b","updates","manifest","hash","inventory","finalize","file_survey","file_finalize","vulnerabilities","vulnerability_nvd","complete","cancelled","invalidated"}
def snapshot(c):
    p=Page(c.request(TARGET));require("wpi-core-controls-heading" in p.ids,"Core workspace unavailable")
    return p,p.ids.get("wpi-core-session",{})
def report(s):
    return {"phase":s.get("data-phase") if s.get("data-phase") in PHASES else "none_or_unknown","active":s.get("data-active")=="1"}
def fields(p,session):
    candidates=[f for f in p.forms if f["fields"].get("action",{}).get("value")=="wpi_run_diagnostics" and (f["fields"].get("wpi_scan_id",{}).get("value")==session if session else "wpi_scan_id" not in f["fields"] and "wpi_choice" not in f["fields"])]
    require(candidates,"Scan form unavailable")
    f=candidates[0];action,q=endpoint(f["attrs"]["action"],"/wp-admin/admin-post.php",{})
    require(not q and f["attrs"].get("method")=="post","Unexpected form")
    nonce=f["fields"].get("wpi_nonce",{}).get("value","")
    require(re.fullmatch(r"[a-zA-Z0-9]{10}",nonce),"Missing nonce")
    out={"action":"wpi_run_diagnostics","wpi_nonce":nonce}
    if session:out["wpi_scan_id"]=session
    return action,out
def submit(c,action,data,multi=False):
    headers={"User-Agent":"WPInternals-demo-deployer/1","Origin":ORIGIN,"Referer":ORIGIN+TARGET,"Cache-Control":"no-cache","Accept-Encoding":"identity"}
    if multi:
        boundary="wpi-local-check-8f62b9"
        body="".join("--"+boundary+"\r\nContent-Disposition: form-data; name=\""+k+"\"\r\n\r\n"+v+"\r\n" for k,v in data.items())+"--"+boundary+"--\r\n"
        headers["Content-Type"]="multipart/form-data; boundary="+boundary
        body=body.encode()
    else:
        body=urllib.parse.urlencode(data).encode();headers["Content-Type"]="application/x-www-form-urlencoded"
    try:
        with c.http.open(urllib.request.Request(action,data=body,headers=headers),timeout=30) as resp:
            raw=resp.read(LIMIT+1);status=resp.status
            query=urllib.parse.parse_qs(urllib.parse.urlsplit(resp.geturl()).query)
            redirect_outcome=query.get('wpi_run',[''])[0]
    except urllib.error.HTTPError as e:
        raw=e.read(131072);status=e.code;redirect_outcome=''
    except (OSError,ValueError):
        return {"http":0,"kind":"connection_error"}
    try:
        j=json.loads(raw)
        if not isinstance(j,dict):raise ValueError()
        d=j.get("data") or {};s=d.get("session") or {}
        phase=s.get("phase");out=d.get("outcome");reason=d.get("reason")
        return {"http":status,"kind":"json","steps":s.get("saved_steps"),"stages":s.get("completed_stages"),"same_scan":s.get("scan_id")==data.get("wpi_scan_id"),"success":j.get("success") is True,"outcome":out if out in ("saved","busy","restricted") else None,"reason":reason if reason in ("session_changed","no_progress","working_state_missing","storage_unavailable","capability") else None,"phase":phase if phase in PHASES else None,"active":d.get("active") is True,"paths":s.get("file_entries") if isinstance(s.get("file_entries"),int) else None,"bytes":s.get("file_bytes") if isinstance(s.get("file_bytes"),int) else None}
    except (ValueError,TypeError,AttributeError):
        body=raw.lower()
        reason="html"
        if b"critical error" in body:reason="wordpress_critical_error"
        elif b"link you followed has expired" in body:reason="nonce_rejected"
        elif b"modsecurity" in body or b"mod_security" in body:reason="modsecurity"
        elif b"loginform" in body:reason="login_required"
        return {"http":status,"kind":reason,"outcome":redirect_outcome if redirect_outcome in ("saved","busy","restricted") else None}
def read_session(c):
    raw=c.request(TARGET)
    p=Page(raw);require("wpi-core-controls-heading" in p.ids,"Core workspace unavailable")
    s=p.ids.get("wpi-core-session",{}).copy()
    match=re.search(rb'data-core-field="saved_steps">(\d+)<',raw)
    s["steps"]=int(match[1]) if match else 0
    match=re.search(rb'data-core-field="completed_stages">(\d+)<',raw)
    s["stages"]=int(match[1]) if match else 0
    mode=re.search(rb'id="wpi-core-session-heading">([^<]+)<',raw)
    s["deep"]=bool(mode and mode[1]==b"Deep scan")
    q=re.search(rb'id="wpi-core-quick-result"[^>]*>([^<]+)<',raw)
    return p,s,bool(q and b"11 / 11 recorded" in q[1])
def fingerprint(s):
    return tuple(s.get(k) for k in ("data-scan-id","data-phase","data-saved","steps"))
def main():
    c=Client();c.login();v=c.plugin_state();require(v and v["active"] and v["version"]=="0.0.29","Expected active corrective release")
    p,s,_=read_session(c);initial=fingerprint(s);had_active=s.get("data-active")=="1"
    print("LIVE_SCANNER initial "+json.dumps({**report(s),"saved_steps":s["steps"],"completed_stages":s["stages"]}),flush=True)
    action,data=fields(p,None);data.update(wpi_group="core_audit_quick")
    r=submit(c,action,data);p,s,quick_ok=read_session(c)
    require(r.get("outcome")=="saved" and quick_ok,"Live quick check did not confirm eleven records.")
    if had_active:require(fingerprint(s)==initial,"Concurrent session change; preservation not confirmed.")
    print("LIVE_SCANNER quick 11/11 recorded; "+("active long session preserved" if had_active else "no active long session"),flush=True)
    if s.get("data-active")!="1":
        action,data=fields(p,None);data.update(wpi_group="core_audit_deep")
        r=submit(c,action,data);p,s,_=read_session(c)
        require(r.get("outcome")=="saved" and s.get("data-active")=="1" and s.get("data-phase")=="quick_b","Deep scan start not confirmed.")
        print("LIVE_SCANNER deep start confirmed",flush=True)
    sid=s.get("data-scan-id")
    require(re.fullmatch(r"[a-f0-9]{32}",sid or ""),"Invalid scan ID")
    # Use actual native POST/303 requests, crossing the fourth request whenever
    # the saved session has at least six steps remaining; no cancellation.
    manual=0
    for _ in range(6):
        if s.get("data-active")!="1":break
        require(s.get("data-scan-id")==sid,"Concurrent session replacement")
        delay=s.get("data-wait-seconds","0")
        if delay.isdecimal() and int(delay)>0:time.sleep(min(6,int(delay))+.2)
        action,data=fields(p,sid);data.update(wpi_group="core_audit_continue")
        previous=s["steps"]
        r=submit(c,action,data);p,s,_=read_session(c)
        require(r.get("outcome")=="saved" and s.get("data-scan-id")==sid,"Native manual continuation not confirmed.")
        require(s["steps"]==previous+1,"Native manual step did not advance exactly once.")
        manual+=1
        print("LIVE_SCANNER manual "+json.dumps({**report(s),"request":manual,"saved_steps":s["steps"],"completed_stages":s["stages"]}),flush=True)
    print("LIVE_SCANNER manual_requests_confirmed "+str(manual),flush=True)
    # Continue the same session through JSON requests, as the browser does.
    # No restart or cancellation on ambiguous failure.
    if s.get("data-active")=="1":
        action,data=fields(p,sid);data.update(wpi_group="core_audit_continue",wpi_async="1")
        prior=s.get("data-phase");previous=s["steps"]
        delay=int(s.get("data-wait-seconds","0")) if s.get("data-wait-seconds","0").isdecimal() else 0
        for i in range(180):
            if delay>0:time.sleep(min(6,delay)+.2)
            r=submit(c,action,data,multi=True)
            if i==0 or i%20==0 or r.get("phase")!=prior or not r.get("success") or not r.get("active"):
                print("LIVE_SCANNER async "+json.dumps(r),flush=True)
            require(r.get("success") and r.get("same_scan"),"Live JSON continuation not confirmed.")
            if r.get("phase")=="invalidated":raise Stop("Core installation changed during verification.")
            require(isinstance(r.get("steps"),int) and r["steps"]==previous+1,"JSON continuation did not advance exactly once.")
            previous=r["steps"];prior=r.get("phase")
            if not r.get("active"):break
            # NVD continuation has a six-second server-side cooldown.
            delay=6 if prior=="vulnerability_nvd" else 0
            time.sleep(.15)
    p,s,_=read_session(c)
    require(s.get("data-scan-id")==sid and s.get("data-phase")=="complete" and s.get("data-active")!="1","Live session completion not confirmed within request limit.")
    print("LIVE_SCANNER complete "+json.dumps({"mode":"deep" if s["deep"] else "existing_custom","saved_steps":s["steps"],"completed_stages":s["stages"],"manual_requests":manual}),flush=True)
if __name__=="__main__":
    try:main()
    except Exception as e:
        print("LIVE_SCANNER verification_not_confirmed "+type(e).__name__,flush=True);sys.exit(1)
