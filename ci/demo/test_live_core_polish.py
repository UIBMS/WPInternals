import runpy,unittest
from deploy import Stop
h=runpy.run_path("ci/demo/verify-live-core-polish.py")
class CorePolishContract(unittest.TestCase):
    def fixture(self):
        return "".join('<input id="wpi-diagnostic-select-%s" %s><article id="wpi-diagnostic-pane-%s"><span data-status="information">Information</span><p class="wpi-diagnostic-recorded">Recorded 2026-12-04 14:00:00 UTC</p><div data-evidence-key="both_urls_https"></div></article>'%(i,"checked" if i==9 else "",i) for i in range(13)).encode()
    def test_scoped_review(self):
        p,r=h["review"](self.fixture())
        self.assertEqual(len(r),13)
        self.assertTrue(r["urls"]["recorded"])
        self.assertEqual(r["urls"]["status"],"information")
        self.assertIn("both_urls_https",p.panes[9]["keys"])
        self.assertIn("checked",p.ids["wpi-diagnostic-select-9"])
    def test_missing_and_unrecorded(self):
        with self.assertRaises(Stop):h["review"](self.fixture().replace(b'wpi-diagnostic-pane-12',b'other'))
        p,r=h["review"](self.fixture().replace(b'Recorded 2026-12-04 14:00:00 UTC',b'Not run yet'))
        self.assertFalse(r["urls"]["recorded"])
if __name__=="__main__":unittest.main()
