import runpy,unittest
from deploy import Stop
h=runpy.run_path("ci/demo/verify-live-functions.py")
class FunctionLiveContract(unittest.TestCase):
    def fixture(self):
        html='<section id="wpi-core-report"><section id="wpi-function-tests">'
        for slot in h["SLOTS"]:
            if slot=="function_cache":
                html+='<section id="wpi-'+slot+'" data-state="complete"><table><tr><th>Test</th></tr><tr><td>Object cache round-trip</td><td>Observed success</td><td>Owned key cleanup verified.</td><td>0.4</td></tr></table></section>'
            else:html+='<section id="wpi-'+slot+'" data-state="not_tested"></section>'
        html+='<form method="post" action="/wp-admin/admin-post.php"><input name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="abc1234567"><button name="wpi_group" value="core_audit_media_test">Test media</button></form></section></section>'
        return html.encode()
    def test_parse_scoped_rows(self):
        p,r=h["parse_report"](self.fixture())
        self.assertEqual(r["function_cache"],("complete",(("Object cache round-trip","Observed success","Owned key cleanup verified.","0.4"),)))
        self.assertEqual(r["function_media"],("not_tested",()))
        self.assertEqual(h["forms"]["form_for"](p,"core_audit_media_test")[1]["wpi_group"],"core_audit_media_test")
        with self.assertRaises(Stop):h["forms"]["form_for"](p,"core_audit_cache_test")
    def test_invalid_result_rejected(self):
        with self.assertRaises(Stop):h["parse_report"](self.fixture().replace(b"Observed success",b"Not verified"))
        with self.assertRaises(Stop):h["parse_report"](self.fixture().replace(b"Object cache round-trip",b"Unknown operation"))
        with self.assertRaises(Stop):h["parse_report"](self.fixture().replace(b'data-state="complete"',b'data-state="not_tested"'))
if __name__=="__main__":unittest.main()
