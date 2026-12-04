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
        phase=s.get("phase");out=d.get("outcome")
        return {"http":status,"kind":"json","success":j.get("success") is True,"outcome":out if out in ("saved","busy","restricted") else None,"phase":phase if phase in PHASES else None,"active":d.get("active") is True,"paths":s.get("file_entries") if isinstance(s.get("file_entries"),int) else None,"bytes":s.get("file_bytes") if isinstance(s.get("file_bytes"),int) else None}
    except (ValueError,TypeError,AttributeError):
        body=raw.lower()
        reason="html"
        if b"critical error" in body:reason="wordpress_critical_error"
        elif b"link you followed has expired" in body:reason="nonce_rejected"
        elif b"modsecurity" in body or b"mod_security" in body:reason="modsecurity"
        elif b"loginform" in body:reason="login_required"
        return {"http":status,"kind":reason,"outcome":redirect_outcome if redirect_outcome in ("saved","busy","restricted") else None}
def findings(c):
    # Extract only allowlisted result-code categories and measurement times, never raw evidence.
    raw=c.request(TARGET).decode("utf-8",errors="replace")
    chunks=re.split(r'<article\b[^>]*\bid="wpi-diagnostic-pane-\d+"[^>]*>',raw)[1:]
    out={}
    for part in chunks[:13]:
        part=part.split("</article>",1)[0]
        idm=re.search(r'<dt>Check</dt>\s*<dd>(core\.audit_[a-z_]+)</dd>',part)
        code=re.search(r'<dt>Result code</dt>\s*<dd>([a-z0-9_]+)</dd>',part)
        stamp=re.search(r'Recorded (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) UTC',part)
        if idm and code:
            out[idm.group(1)]=(stamp.group(1) if stamp else None, code.group(1) if code.group(1) in ("check_failed","budget_exhausted","prerequisite_unavailable","core_audit_network_restricted","core_audit_not_run") else "recorded")
    return out
def main():
    c=Client();c.login();v=state(Page(c.request("/wp-admin/plugins.php")));require(v and v["active"] and v["version"]=="0.0.28","Expected active v0.0.28")
    p,s=snapshot(c);print("LIVE_MODES initial "+json.dumps(report(s)),flush=True)
    if s.get("data-active")=="1":
        # Do not disturb an owner's in-progress session. No new scan is started.
        print("LIVE_MODES existing_scan_blocks_new_modes",flush=True);return
    before=findings(c);old_session=tuple(s.get(k) for k in ("data-scan-id","data-phase","data-saved"))
    require("wpi-core-mode" in p.ids,"Start control unavailable")
    action,data=fields(p,None);data.update(wpi_group="core_audit_quick")
    r=submit(c,action,data);print("LIVE_MODES quick "+json.dumps(r),flush=True)
    p,s=snapshot(c);after=findings(c)
    fresh=[k for k in after if after[k][0] and before.get(k,(None,None))[0]!=after[k][0]]
    exceptions={k:after[k][1] for k in fresh if after[k][1]!="recorded"}
    print("LIVE_MODES quick_results "+json.dumps({"new_record_count":len(fresh),"unavailable_codes":exceptions,"session_unchanged":old_session==tuple(s.get(k) for k in ("data-scan-id","data-phase","data-saved"))}),flush=True)
    if r.get("outcome")!="saved" or s.get("data-active")=="1":return
    action,data=fields(p,None);data.update(wpi_group="core_audit_deep")
    r=submit(c,action,data);print("LIVE_MODES deep_start "+json.dumps(r),flush=True)
    p,s=snapshot(c);print("LIVE_MODES after_deep_start "+json.dumps(report(s)),flush=True)
    if r.get("outcome")!="saved" or s.get("data-active")!="1" or s.get("data-phase")!="quick_b":return
    sid=s.get("data-scan-id");require(re.fullmatch(r"[a-f0-9]{32}",sid or ""),"Invalid scan ID")
    prior_phase=s.get("data-phase")
    for i in range(165):
        p,s=snapshot(c)
        if s.get("data-active")!="1" or s.get("data-scan-id")!=sid:break
        action,data=fields(p,sid);data.update(wpi_group="core_audit_continue",wpi_async="1")
        delay=s.get("data-wait-seconds","0")
        time.sleep(max(.15,min(6,int(delay))) if delay.isdecimal() else .15)
        r=submit(c,action,data,multi=True)
        if i==0 or i%20==0 or not r.get("success") or not r.get("active") or r.get("phase")!=prior_phase:
            print("LIVE_MODES deep_step "+json.dumps(r),flush=True)
        prior_phase=r.get("phase")
        if not r.get("success") or not r.get("active"):break
    p,s=snapshot(c);print("LIVE_MODES final "+json.dumps(report(s)),flush=True)
    final=findings(c)
    print("LIVE_MODES final_records "+json.dumps({"recorded":sum(bool(v[0]) for v in final.values()),"unavailable_engine_codes":{k:v[1] for k,v in final.items() if v[1]!="recorded"}}),flush=True)
try:main()
except Exception as e:
    print("LIVE_MODES probe_error "+type(e).__name__,flush=True);sys.exit(1)
