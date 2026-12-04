"""Live v0.0.34 installation acceptance; only bounded local Quick/URL checks."""
import json,re,sys,runpy,urllib.request,urllib.parse
from html.parser import HTMLParser
from deploy import Client,Page,require,Stop,url,ORIGIN,LIMIT
h=runpy.run_path("ci/demo/verify-scan-controller.py")
forms=runpy.run_path("ci/demo/verify-live-cron.py")
functions=runpy.run_path("ci/demo/verify-live-functions.py")
CORE=h["TARGET"]
CATEGORIES=("version","integrity","installation","configuration","permissions","security","vulnerabilities","cron","maintenance","urls","functionality","roles","multisite")
STATUSES={"healthy","information","optimization","warning","critical","restricted","not_verified"}
class ReviewPage(Page):
    def __init__(self,raw):
        self.panes={};self.pane=None;self.recorded=False
        super().__init__(raw)
    def handle_starttag(self,tag,attrs):
        super().handle_starttag(tag,attrs)
        a=dict(attrs)
        if tag=="article" and re.fullmatch(r"wpi-diagnostic-pane-\d+",a.get("id","")):
            self.pane=int(a["id"].rsplit("-",1)[1]);self.panes[self.pane]={"status":None,"recorded":[],"keys":set()}
        if self.pane is not None:
            row=self.panes[self.pane]
            if a.get("data-status") in STATUSES and row["status"] is None:row["status"]=a["data-status"]
            if a.get("data-evidence-key"):row["keys"].add(a["data-evidence-key"])
            if tag=="p" and "wpi-diagnostic-recorded" in a.get("class","").split():self.recorded=True
    def handle_data(self,data):
        super().handle_data(data)
        if self.recorded and self.pane is not None:self.panes[self.pane]["recorded"].append(data)
    def handle_endtag(self,tag):
        super().handle_endtag(tag)
        if tag=="p" and self.recorded:self.recorded=False
        if tag=="article" and self.pane is not None:self.pane=None;self.recorded=False
def review(raw):
    p=ReviewPage(raw)
    require(set(p.panes)==set(range(13)),"Thirteen Core result panes unavailable.")
    require(all("wpi-diagnostic-select-"+str(i) in p.ids for i in range(13)),"Core category controls unavailable.")
    result={}
    for i,name in enumerate(CATEGORIES):
        r=p.panes[i];recorded=" ".join(r["recorded"])
        require(r["status"] in STATUSES,"Unknown Core finding state.")
        is_recorded=bool(re.search(r"Recorded \d{4}-\d{2}-\d{2}",recorded))
        require(is_recorded or "Not run yet" in recorded,"Core evidence date not confirmed.")
        result[name]={"status":r["status"],"recorded":is_recorded}
    return p,result
def emit(event,data):print("LIVE_CORE_POLISH "+event+" "+json.dumps(data,sort_keys=True),flush=True)
def main():
    c=Client();c.login();v=c.plugin_state()
    require(v and v["active"] and v["version"]=="0.0.34","Expected active v0.0.34.")
    _,before,_=h["read_session"](c);initial=h["fingerprint"](before)
    _,old=review(c.request(CORE))
    action,fields=forms["form_for"](forms["CronPage"](c.request(CORE)),"core_audit_quick")
    result=h["submit"](c,action,fields)
    _,after,quick=h["read_session"](c)
    require(result.get("outcome")=="saved" and quick,"Local Quick 11/11 not confirmed.")
    require(initial==h["fingerprint"](after),"Concurrent scanner change; no further writes.")
    emit("quick",{"recorded":11,"session_preserved":True})
    if after.get("data-active")!="1":
        p=forms["CronPage"](c.request(CORE))
        require("wpi-core-mode" in p.ids and "wpi-core-choice" in p.ids,"Custom selection unavailable.")
        action,fields=forms["form_for"](p,"core_audit_quick")
        fields.update(wpi_group="core_audit_custom",wpi_choice="core.audit_urls")
        req=urllib.request.Request(url(action),data=urllib.parse.urlencode(fields).encode(),headers={"User-Agent":"WPInternals-demo-deployer/1","Origin":ORIGIN,"Referer":ORIGIN+CORE,"Content-Type":"application/x-www-form-urlencoded","Cache-Control":"no-cache","Accept-Encoding":"identity"})
        with c.http.open(req,timeout=30) as resp:
            raw=resp.read(LIMIT+1);q=urllib.parse.parse_qs(urllib.parse.urlsplit(url(resp.geturl())).query)
            require(resp.status==200 and len(raw)<=LIMIT and q.get("wpi_run")==["saved"] and q.get("wpi_category")==["core.audit_urls"],"Custom URL result redirect not confirmed.")
        p,r=review(raw)
        require("checked" in p.ids.get("wpi-diagnostic-select-9",{}),"Selected URL pane not retained.")
        require(r["urls"]["recorded"] and "Local configuration snapshot" in " ".join(p.panes[9]["recorded"]),"Local URL evidence source not confirmed.")
        require("both_urls_https" in p.panes[9]["keys"],"Local URL scheme evidence unavailable.")
        emit("custom",{"category_retained":True,"local_evidence":True})
    else:
        emit("custom",{"skipped":"existing_active_session_preserved"})
    _,final,_=h["read_session"](c)
    require(initial==h["fingerprint"](final),"Saved scanner session changed during local verification.")
    p,r=review(c.request(CORE))
    require(all(r[n]["recorded"] for n in CATEGORIES if n not in ("integrity","vulnerabilities")),"Local category evidence missing.")
    emit("categories",r)
    raw=c.request(CORE+"&wpi_category=core.audit_integrity&wpi_detail=integrity")
    page=Page(raw);require("wpi-core-report" in page.ids,"Integrity report route unavailable.")
    matches=re.findall(rb'data-integrity-coverage="(complete|partial)"',raw)
    emit("saved_integrity",{"coverage":matches[0].decode() if matches else "unverified_or_no_saved_report","fresh_scan":False})
    _,reports=functions["parse_report"](c.request(functions["REPORT"]))
    emit("saved_function_reports",{k:v[0] for k,v in reports.items()})
    _,cron=forms["read_report"](c);emit("saved_cron",{"state":cron})
    emit("saved_scan",{"active":final.get("data-active")=="1","stage_count":final["stages"],"saved_steps":final["steps"],"fresh_deep":False})
    print("PASS: live v0.0.34 local Quick, category review, selected URL route when eligible, preserved scan and existing detailed reports.",flush=True)
if __name__=="__main__":
    try:main()
    except Stop as e:print("LIVE_CORE_POLISH STOP: "+str(e),flush=True);sys.exit(1)
    except Exception as e:print("LIVE_CORE_POLISH STOP: "+type(e).__name__,flush=True);sys.exit(1)
