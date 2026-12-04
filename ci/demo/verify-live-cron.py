"""Authorized v0.0.32 demo acceptance: Quick and one isolated test only.
No force-run of wp-cron.php, global jobs, cancellation, credentials or raw data logs.
A missing live callback is explicitly unverified, not a successful execution.
"""
import json,re,time,sys,runpy,urllib.parse
from deploy import Client,Page,endpoint,require,Stop
h=runpy.run_path("ci/demo/verify-scan-controller.py")
CORE=h["TARGET"]
REPORT=CORE+"&wpi_category=core.audit_cron&wpi_detail=cron"
STATES={"not_verified","pending","not_observed","observed","observed_late","cancelled","schedule_failed"}
class CronPage(Page):
    def handle_starttag(self,tag,attrs):
        super().handle_starttag(tag,attrs)
        a=dict(attrs)
        if self.form is not None:
            if tag=="button" and a.get("name")=="wpi_group":
                self.form.setdefault("commands",set()).add(a.get("value"))
            if tag=="select" and a.get("id")=="wpi-core-mode":
                self.form.setdefault("commands",set()).add("core_audit_quick")
def form_for(p,command):
    choices=[f for f in p.forms if command in f.get("commands",set()) and f["fields"].get("action",{}).get("value")=="wpi_run_diagnostics"]
    require(len(choices)==1,"Exact authorized diagnostic command unavailable.")
    f=choices[0];action,q=endpoint(f["attrs"].get("action",""),"/wp-admin/admin-post.php",{})
    require(not q and f["attrs"].get("method","").lower()=="post","Unexpected diagnostic form.")
    nonce=f["fields"].get("wpi_nonce",{}).get("value","")
    require(re.fullmatch(r"[a-zA-Z0-9]{10}",nonce) is not None,"Diagnostic nonce unavailable.")
    return action,{"action":"wpi_run_diagnostics","wpi_group":command,"wpi_nonce":nonce}
def read_report(c):
    raw=c.request(REPORT)
    p=CronPage(raw)
    require("wpi-core-report" in p.ids and "wpi-cron-test" in p.ids,"Cron report unavailable.")
    require(b"Scheduler and execution context" in raw and b"Snapshot only." in raw,"New saved Cron context unavailable.")
    state=p.ids.get("wpi-cron-test-status",{}).get("data-state")
    require(state in STATES,"Unexpected Cron test state.")
    return p,state
def emit(event,data):print("LIVE_CRON "+event+" "+json.dumps(data,sort_keys=True),flush=True)
def main():
    c=Client();c.login();v=c.plugin_state()
    require(v and v["active"] and v["version"]=="0.0.32","Expected active v0.0.32.")
    _,before,_=h["read_session"](c)
    action,fields=form_for(CronPage(c.request(CORE)),"core_audit_quick")
    result=h["submit"](c,action,fields)
    _,after,quick=h["read_session"](c)
    require(result.get("outcome")=="saved" and quick,"Quick 11/11 not confirmed.")
    require(h["fingerprint"](before)==h["fingerprint"](after),"Existing scanner session changed concurrently; stop before scheduling.")
    emit("quick",{"eleven_recorded":True,"scanner_session_preserved":True})
    p,initial=read_report(c);emit("initial",{"state":initial})
    scheduled=False
    if initial=="not_verified":
        action,fields=form_for(p,"core_audit_cron_test_start")
        result=h["submit"](c,action,fields)
        require(result.get("outcome")=="saved","Isolated event scheduling not confirmed.")
        p,state=read_report(c)
        require(state in ("pending","observed","observed_late"),"Scheduled state not confirmed.")
        scheduled=True;emit("scheduled",{"state":state})
    else:
        state=initial
        # A rerun must never replace a user test or schedule a duplicate.
        emit("existing_record_preserved",{"state":state})
    require(state not in ("schedule_failed","cancelled"),"Existing test unavailable; no replacement performed.")
    deadline=time.monotonic()+120
    while state=="pending" and time.monotonic()<deadline:
        time.sleep(min(10,max(0,deadline-time.monotonic())))
        p,state=read_report(c)
    require(state in ("pending","not_observed","observed","observed_late"),"Unexpected terminal test state.")
    _,last,_=h["read_session"](c)
    require(h["fingerprint"](before)==h["fingerprint"](last),"Scanner session changed concurrently; preservation not confirmed.")
    emit("final",{"state":state,"new_event_scheduled":scheduled,"callback_observed":state in ("observed","observed_late"),"scanner_session_preserved":True})
    if state in ("observed","observed_late"):
        print("PASS: native isolated Cron callback persisted; no unrelated jobs forced.",flush=True)
    else:
        print("PASS: isolated scheduling/report verification; live callback remains unverified. No forced Cron execution.",flush=True)
if __name__=="__main__":
    try:main()
    except Stop as e:print("LIVE_CRON STOP: "+str(e),flush=True);sys.exit(1)
    except Exception as e:print("LIVE_CRON STOP: "+type(e).__name__,flush=True);sys.exit(1)
