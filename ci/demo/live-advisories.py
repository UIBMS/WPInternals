"""Explicit credential-free probes, fixed public version; provider outage is not a clean result."""
import json, subprocess, urllib.request, urllib.error, urllib.parse
from pathlib import Path
root=Path(__file__).resolve().parents[2]
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
opener=urllib.request.build_opener(NoRedirect())
urls={
    'wpvulnerability':'https://www.wpvulnerability.net/core/6.4.3/',
    'nvd':'https://services.nvd.nist.gov/rest/json/cves/2.0?'+urllib.parse.urlencode({'cpeName':'cpe:2.3:a:wordpress:wordpress:6.4.3:*:*:*:*:*:*:*','resultsPerPage':50,'startIndex':0})+'&isVulnerable&noRejected'
}
for provider,url in urls.items():
    try:
        with opener.open(urllib.request.Request(url,headers={'User-Agent':'WP Internals CI/0.0.26','Accept':'application/json'}),timeout=8) as response:
            raw=response.read(1048577)
        if len(raw)>=1048576:
            print('LIVE',provider,'response_limit');continue
        parsed=subprocess.run(['php',str(root/'tests/live-advisories.php'),provider],input=raw,capture_output=True,timeout=10,check=True)
        result=json.loads(parsed.stdout)
        print('LIVE',provider,json.dumps(result,ensure_ascii=True))
    except urllib.error.HTTPError as error:
        print('LIVE',provider,'HTTP',error.code)
    except (OSError,ValueError,subprocess.SubprocessError) as error:
        print('LIVE',provider,'unavailable_or_parser_error',type(error).__name__)
