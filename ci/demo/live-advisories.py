"""Public version probes only, never send a site address or credentials."""
import json, subprocess, time, urllib.request, urllib.error, urllib.parse
from pathlib import Path
root=Path(__file__).resolve().parents[2]
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
opener=urllib.request.build_opener(NoRedirect())
def probe(provider,version,start=0):
    url=('https://www.wpvulnerability.net/core/'+version+'/' if provider=='wpvulnerability' else 'https://services.nvd.nist.gov/rest/json/cves/2.0?'+urllib.parse.urlencode({'cpeName':'cpe:2.3:a:wordpress:wordpress:'+version+':*:*:*:*:*:*:*','resultsPerPage':50,'startIndex':start})+'&isVulnerable&noRejected')
    try:
        with opener.open(urllib.request.Request(url,headers={'User-Agent':'WP Internals CI/0.0.27','Accept':'application/json'}),timeout=8) as response:
            raw=response.read(1048577)
        parsed=subprocess.run(['php',str(root/'tests/live-advisories.php'),provider,version,str(start)],input=raw,capture_output=True,timeout=10,check=True)
        result=json.loads(parsed.stdout)
        print('LIVE',provider,version,start,json.dumps(result,ensure_ascii=True),flush=True)
        return result
    except urllib.error.HTTPError as error:
        print('LIVE',provider,version,start,'HTTP',error.code,flush=True)
    except (OSError,ValueError,subprocess.SubprocessError) as error:
        print('LIVE',provider,version,start,'unavailable_or_parser_error',type(error).__name__,flush=True)
    return {}
for version in ('6.4.3','7.1.5'):
    probe('wpvulnerability',version)
for version in ('6.4.3','7.1.5','4.0'):
    result=probe('nvd',version)
    time.sleep(6)
    if isinstance(result.get('total'),int) and result['total']>50 and result.get('received')==50:
        probe('nvd',version,50)
        time.sleep(6)
