"""Authorized v0.0.33 demo acceptance. No arbitrary targets, extra probes or private logs."""
import json,re,sys,runpy
from html.parser import HTMLParser
from deploy import Client,require,Stop
h=runpy.run_path("ci/demo/verify-scan-controller.py")
forms=runpy.run_path("ci/demo/verify-live-cron.py")
CORE=h["TARGET"]
REPORT=CORE+"&wpi_category=core.audit_functionality&wpi_detail=functions"
SLOTS=("function_latest","function_usable","function_cache","function_media")
LOCAL=("JSON round-trip","Serialization round-trip","Text, UTF-8 and HTML processing","Block parser and serializer","Shortcode attribute parser","URL and date utilities","Options and content metadata")
LABELS={SLOTS[0]:LOCAL,SLOTS[1]:LOCAL,SLOTS[2]:("Object cache round-trip",),SLOTS[3]:("Media editor resize",)}
STATES={"Not verified","Observed success","Observed information","Observed mismatch or cleanup concern","Prerequisite restricted or unavailable"}
class Results(HTMLParser):
    def __init__(self,raw):
        super().__init__(convert_charrefs=True)
        self.stack=[];self.row=None;self.cell=None;self.rows={s:[] for s in SLOTS}
        self.feed(raw.decode("utf-8",errors="replace"))
    def active(self):
        return next((s for s in reversed(self.stack) if s in SLOTS),None)
    def handle_starttag(self,tag,attrs):
        if tag=="section":
            a=dict(attrs).get("id","")
            self.stack.append(a[4:] if a.startswith("wpi-") else "")
        if self.active() is None:return
        if tag=="tr":self.row=[]
        if tag=="td" and self.row is not None:self.cell=[]
    def handle_data(self,data):
        if self.cell is not None:self.cell.append(data)
    def handle_endtag(self,tag):
        if tag=="td" and self.cell is not None:
            self.row.append(" ".join("".join(self.cell).split()));self.cell=None
        if tag=="tr" and self.row is not None:
            slot=self.active()
            if slot is not None and self.row:self.rows[slot].append(tuple(self.row))
            self.row=None;self.cell=None
        if tag=="section" and self.stack:self.stack.pop()
def parse_report(raw):
    p=forms["CronPage"](raw)
    require("wpi-function-tests" in p.ids and "wpi-core-report" in p.ids,"Function report unavailable.")
    data=Results(raw);out={}
    for slot in SLOTS:
        state=p.ids.get("wpi-"+slot,{}).get("data-state")
        rows=data.rows[slot]
        require(state in ("not_tested","partial","complete"),"Unknown report state.")
        if state=="not_tested":require(not rows,"Unexpected rows for an untested slot.")
        else:
            require(len(rows)==len(LABELS[slot]) and all(len(r)==4 for r in rows) and {r[0] for r in rows}==set(LABELS[slot]),"Fixed test result rows missing or duplicated.")
            require(all(r[1] in STATES for r in rows),"Unknown functional test outcome.")
            require((state=="complete")==all(r[1] not in ("Not verified","Prerequisite restricted or unavailable") for r in rows),"Report state inconsistent with outcomes.")
        out[slot]=(state,tuple(rows))
    return p,out
def emit(event,data):print("LIVE_FUNCTION "+event+" "+json.dumps(data,sort_keys=True),flush=True)
def main():
    c=Client();c.login();v=c.plugin_state()
    require(v and v["active"] and v["version"]=="0.0.33","Expected active v0.0.33.")
    _,before,_=h["read_session"](c)
    action,fields=forms["form_for"](forms["CronPage"](c.request(CORE)),"core_audit_quick")
    result=h["submit"](c,action,fields)
    _,after,quick=h["read_session"](c)
    require(result.get("outcome")=="saved" and quick and h["fingerprint"](before)==h["fingerprint"](after),"Quick or scanner preservation not confirmed.")
    emit("quick",{"eleven_recorded":True,"scanner_session_preserved":True})
    p,saved=parse_report(c.request(REPORT))
    for slot,command in ((SLOTS[0],"core_audit_function_tests"),(SLOTS[2],"core_audit_cache_test"),(SLOTS[3],"core_audit_media_test")):
        prior=saved
        if prior[slot][0]=="not_tested":
            action,fields=forms["form_for"](p,command)
            result=h["submit"](c,action,fields)
            require(result.get("outcome")=="saved","Explicit native test POST not saved.")
            p,saved=parse_report(c.request(REPORT))
            require(saved[slot][0]!="not_tested","Explicit test produced no readable saved result.")
            allowed={slot,SLOTS[1]} if slot==SLOTS[0] else {slot}
            require(all(saved[s]==prior[s] for s in SLOTS if s not in allowed),"Independent report slot changed unexpectedly.")
        else:
            emit("existing_record_preserved",{"slot":slot})
        _,current,_=h["read_session"](c)
        require(h["fingerprint"](before)==h["fingerprint"](current),"Scanner session changed concurrently; stop before further tests.")
        emit("slot",{"slot":slot,"state":saved[slot][0],"outcomes":{k:sum(r[1]==k for r in saved[slot][1]) for k in sorted(STATES)}})
    local=saved[SLOTS[0]]
    require(local[0]=="complete" and all(r[1] in ("Observed success","Observed information") for r in local[1]),"One or more live local operations were not successfully observed.")
    require(saved[SLOTS[1]]==local,"Last usable local result did not match completed suite.")
    cache=saved[SLOTS[2]][1][0]
    require(cache[1]=="Observed success" and "Owned key cleanup verified." in cache[2],"Cache result or cleanup not verified.")
    emit("cache",{"round_trip":True,"cleanup_verified":True,"external_cache_active":"External object cache active." in cache[2]})
    media=saved[SLOTS[3]][1][0]
    observed=media[1]=="Observed success"
    require(observed or (media[1]=="Prerequisite restricted or unavailable" and "Native PNG editor support unavailable" in media[2]),"Unexpected live media result.")
    emit("media",{"resize_observed":observed,"optional_editor_unavailable":not observed})
    print("PASS: authorized native local tests, cache cleanup, separate media outcome and scanner session preservation.",flush=True)
if __name__=="__main__":
    try:main()
    except Stop as e:print("LIVE_FUNCTION STOP: "+str(e),flush=True);sys.exit(1)
    except Exception as e:print("LIVE_FUNCTION STOP: "+type(e).__name__,flush=True);sys.exit(1)
