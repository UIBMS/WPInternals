import runpy,unittest
from deploy import Stop
h=runpy.run_path("ci/demo/verify-live-cron.py")
class CronLiveContract(unittest.TestCase):
    def test_exact_native_form(self):
        p=h["CronPage"](b'<form method="post" action="/wp-admin/admin-post.php"><input type="hidden" name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="abc1234567"><button name="wpi_group" value="core_audit_cron_test_start">Schedule</button></form>')
        action,fields=h["form_for"](p,"core_audit_cron_test_start")
        self.assertEqual(action,"https://btcy.eu/wp-admin/admin-post.php")
        self.assertEqual(fields,{"action":"wpi_run_diagnostics","wpi_group":"core_audit_cron_test_start","wpi_nonce":"abc1234567"})
        with self.assertRaises(Stop):h["form_for"](p,"core_audit_cron_test_cancel")
        p=h["CronPage"](b'<form method="post" action="https://evil.invalid/wp-admin/admin-post.php"><input name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="abc1234567"><button name="wpi_group" value="core_audit_cron_test_start">Schedule</button></form>')
        with self.assertRaises(Stop):h["form_for"](p,"core_audit_cron_test_start")
    def test_quick_select(self):
        p=h["CronPage"](b'<form method="post" action="/wp-admin/admin-post.php"><input name="action" value="wpi_run_diagnostics"><input name="wpi_nonce" value="abc1234567"><select id="wpi-core-mode" name="wpi_group"><option value="core_audit_quick">Quick</option></select></form>')
        self.assertEqual(h["form_for"](p,"core_audit_quick")[1]["wpi_group"],"core_audit_quick")
if __name__=="__main__":unittest.main()
